<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$adminUser = require_admin();
if (!has_permission('booking.view_branch', $adminUser) && !has_permission('booking.view_all', $adminUser)) {
    require_permission('booking.view_branch');
}
$pdo = db();
$uid = (int) $adminUser['id'];
$isSuper = has_permission('booking.view_all', $adminUser);
$orgId = (int) ($adminUser['organization_id'] ?? 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';
    $bookingId = (int) ($_POST['booking_id'] ?? 0);

    // Multi-org isolation guard on booking mutations (Feature 90)
    if ($bookingId > 0 && !$isSuper) {
        $chkOrg = $pdo->prepare('SELECT organization_id FROM bookings WHERE id = ? LIMIT 1');
        $chkOrg->execute([$bookingId]);
        if ((int) $chkOrg->fetchColumn() !== $orgId) {
            set_flash('error', 'Akses ditolak: transaksi milik organisasi/cabang lain.');
            header('Location: ' . base_url('admin/bookings.php'));
            exit;
        }
    }

    if ($action === 'update_booking_status') {
        require_permission('booking.view_branch');
        $newStatus = $_POST['status'] ?? '';
        $bStmt = $pdo->prepare('SELECT status, item_id FROM bookings WHERE id = ? LIMIT 1');
        $bStmt->execute([$bookingId]);
        $cur = $bStmt->fetch();

        // State machine transition rules (Feature 37)
        $allowedTransitions = [
            'draft' => ['pending', 'cancelled'],
            'pending' => ['confirmed', 'cancelled'],
            'confirmed' => ['active', 'cancelled'],
            'active' => ['completed'],
            'completed' => [],
            'cancelled' => [],
        ];

        if ($cur && in_array($newStatus, $allowedTransitions[$cur['status']] ?? [], true)) {
            if ($newStatus === 'cancelled') {
                $call = $pdo->prepare('CALL sp_cancel_booking(?, ?, ?, @sc, @msg)');
                $call->execute([$bookingId, $uid, 'Dibatalkan oleh admin']);
                $call->closeCursor();
                $res = $pdo->query('SELECT @msg AS msg')->fetch();
                set_flash('info', (string) $res['msg']);
            } else {
                try {
                    $pdo->prepare('UPDATE bookings SET status = ? WHERE id = ?')->execute([$newStatus, $bookingId]);
                    $pdo->prepare('INSERT INTO booking_status_history (booking_id, old_status, new_status, changed_by, reason) VALUES (?, ?, ?, ?, "Pembaruan status admin")')
                        ->execute([$bookingId, $cur['status'], $newStatus, $uid]);
                    if ($newStatus === 'active') {
                        $pdo->prepare('UPDATE rental_items SET status = "rented" WHERE id = ?')->execute([$cur['item_id']]);
                    } elseif ($newStatus === 'completed') {
                        $pdo->prepare('UPDATE rental_items SET status = "available" WHERE id = ?')->execute([$cur['item_id']]);
                    }
                    set_flash('success', "Status booking diubah: {$cur['status']} -> {$newStatus}.");
                } catch (PDOException $e) {
                    set_flash('error', 'Ditolak basis data: ' . $e->getMessage());
                }
            }
        } else {
            set_flash('error', "Transisi status terlarang ({$cur['status']} -> {$newStatus}). Dokumen selesai/batal bersifat final.");
        }
    } elseif ($action === 'approve_level') {
        $level = (int) ($_POST['level_no'] ?? 1);
        require_permission($level >= 2 ? 'booking.approve_l2' : 'booking.approve_l1');
        $decision = ($_POST['decision'] ?? 'approved') === 'rejected' ? 'rejected' : 'approved';
        $reason = trim((string) ($_POST['reason'] ?? 'Disetujui sesuai prosedur'));

        try {
            $pdo->prepare('UPDATE booking_approvals SET approver_id = ?, decision = ?, reason = ?, decided_at = NOW() WHERE booking_id = ? AND level_no = ?')
                ->execute([$uid, $decision, $reason, $bookingId, $level]);
            // Update parent booking approval status
            $pend = $pdo->prepare("SELECT COUNT(*) FROM booking_approvals WHERE booking_id = ? AND decision = 'pending'");
            $pend->execute([$bookingId]);
            $left = (int) $pend->fetchColumn();
            $newApp = $decision === 'rejected' ? 'rejected' : ($left === 0 ? 'approved' : 'pending_l2');
            $pdo->prepare('UPDATE bookings SET approval_status = ? WHERE id = ?')->execute([$newApp, $bookingId]);
            set_flash('success', "Keputusan persetujuan Level {$level} ({$decision}) tercatat.");
        } catch (PDOException $e) {
            // Trigger SoD will catch self-approval!
            set_flash('error', 'Pemisahan Tugas: ' . $e->getMessage());
        }
    } elseif ($action === 'mark_paid') {
        require_permission('payment.mark_paid');
        $pdo->prepare('UPDATE payments SET payment_status = "paid", paid_at = NOW() WHERE booking_id = ?')->execute([$bookingId]);
        $pdo->prepare('UPDATE bookings SET status = "confirmed" WHERE id = ? AND status = "pending"')->execute([$bookingId]);
        set_flash('success', 'Pembayaran ditandai LUNAS.');
    } elseif ($action === 'process_return') {
        require_permission('booking.process_return');
        $condition = in_array($_POST['condition_status'] ?? '', ['good', 'minor_damage', 'major_damage'], true) ? $_POST['condition_status'] : 'good';
        $lateHours = max(0, (int) ($_POST['late_hours'] ?? 0));
        $lateFee = max(0, (float) ($_POST['late_fee'] ?? 0));
        $damageFee = max(0, (float) ($_POST['damage_fee'] ?? 0));
        $partialRefund = max(0, (float) ($_POST['partial_refund_amount'] ?? 0));
        $notes = trim((string) ($_POST['inspector_notes'] ?? ''));

        $bStmt = $pdo->prepare('SELECT deposit_amount, item_id, total_price FROM bookings WHERE id = ? LIMIT 1');
        $bStmt->execute([$bookingId]);
        $bk = $bStmt->fetch();
        if ($bk) {
            $refund = max(0, (float) $bk['deposit_amount'] - $lateFee - $damageFee) + $partialRefund;
            $pdo->beginTransaction();
            $pdo->prepare('
                INSERT INTO rental_returns (booking_id, returned_at, condition_status, late_hours, late_fee, damage_fee, deposit_refunded, inspector_notes)
                VALUES (?, NOW(), ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    condition_status = VALUES(condition_status), late_hours = VALUES(late_hours),
                    late_fee = VALUES(late_fee), damage_fee = VALUES(damage_fee),
                    deposit_refunded = VALUES(deposit_refunded), inspector_notes = VALUES(inspector_notes)
            ')->execute([$bookingId, $condition, $lateHours, $lateFee, $damageFee, $refund, $notes]);

            if ($partialRefund > 0) {
                $bi = $pdo->prepare('SELECT id FROM booking_items WHERE booking_id = ? LIMIT 1');
                $bi->execute([$bookingId]);
                $biId = $bi->fetchColumn();
                if ($biId) {
                    $pdo->prepare('INSERT INTO booking_refund_items (booking_id, booking_item_id, refund_qty, refund_amount, reason, processed_by) VALUES (?, ?, 1, ?, ?, ?)')
                        ->execute([$bookingId, $biId, $partialRefund, 'Retur/pengembalian sebagian', $uid]);
                    $pdo->prepare("UPDATE payments SET payment_status = 'partial_refund' WHERE booking_id = ? AND payment_status = 'paid'")->execute([$bookingId]);
                }
            }

            $pdo->prepare('UPDATE bookings SET status = "completed" WHERE id = ?')->execute([$bookingId]);
            $pdo->prepare('UPDATE rental_items SET status = "available" WHERE id = ?')->execute([(int) $bk['item_id']]);
            $pdo->prepare('INSERT INTO booking_status_history (booking_id, old_status, new_status, changed_by, reason) VALUES (?, "active", "completed", ?, "Inspeksi pengembalian selesai")')
                ->execute([$bookingId, $uid]);
            $pdo->commit();
            set_flash('success', 'Pengembalian unit, inspeksi & refund berhasil dicatat.');
        }
    } elseif ($action === 'run_overdue_cursor') {
        $pdo->query('CALL sp_batch_flag_overdue_bookings(@proc)');
        $cnt = (int) $pdo->query('SELECT @proc')->fetchColumn();
        set_flash('info', "Prosedur batch kursor selesai dijalankan: {$cnt} pengingat keterlambatan baru dikirim.");
    } elseif ($action === 'close_period') {
        require_permission('period.close');
        $ym = trim((string) ($_POST['period_ym'] ?? date('Y-m')));
        $pdo->prepare('INSERT INTO accounting_periods (period_ym, is_closed, closed_by, closed_at) VALUES (?, 1, ?, NOW()) ON DUPLICATE KEY UPDATE is_closed = 1, closed_by = VALUES(closed_by), closed_at = NOW()')
            ->execute([$ym, $uid]);
        set_flash('warning', "Periode {$ym} resmi DITUTUP. Dokumen pada periode ini dikunci oleh trigger basis data.");
    } elseif ($action === 'reopen_period') {
        require_permission('period.close');
        $ym = trim((string) ($_POST['period_ym'] ?? ''));
        $reason = trim((string) ($_POST['reopen_reason'] ?? 'Koreksi resmi'));
        $pdo->prepare('UPDATE accounting_periods SET is_closed = 0, reopen_reason = ?, reopened_by = ?, reopened_at = NOW() WHERE period_ym = ?')
            ->execute([$reason, $uid, $ym]);
        set_flash('info', "Periode {$ym} dibuka kembali dengan alasan tercatat.");
    } elseif ($action === 'run_recurring') {
        // Recurring bookings idempotent worker (Feature 100)
        $recs = $pdo->query("SELECT * FROM recurring_bookings WHERE is_active = 1 AND next_run_date <= CURDATE()")->fetchAll();
        $created = 0;
        $period = date('Y-m');
        foreach ($recs as $rc) {
            if ($rc['last_run_period'] === $period) continue;
            $idem = 'REC-' . $rc['id'] . '-' . $period;
            $pDate = date('Y-m-d');
            $dDate = date('Y-m-d', strtotime('+' . (int) $rc['duration_days'] . ' days'));
            $call = $pdo->prepare('CALL sp_create_booking(?, ?, ?, ?, "", "jangka_panjang", ?, "09:00:00", ?, "09:00:00", "bca_va", "Langganan berulang otomatis", ?, "", 0, @sc, @msg, @bid, @bcode)');
            $call->execute([$rc['user_id'], $rc['item_id'], $rc['location_id'], $rc['location_id'], $pDate, $dDate, $idem]);
            $call->closeCursor();
            $pdo->prepare('UPDATE recurring_bookings SET last_run_period = ?, next_run_date = DATE_ADD(next_run_date, INTERVAL interval_days DAY) WHERE id = ?')
                ->execute([$period, $rc['id']]);
            $created++;
        }
        set_flash('success', "Pekerjaan langganan berulang selesai: {$created} dokumen dibuat.");
    }

    header('Location: ' . base_url('admin/bookings.php'));
    exit;
}

$pageTitle = 'Booking, Persetujuan & Penutupan Periode';
require_once __DIR__ . '/_header.php';

// Timeline inspection for a single booking (Feature 110)
$timelineId = (int) ($_GET['timeline_id'] ?? 0);
$timelineEvents = [];
$timelineBooking = null;
if ($timelineId > 0) {
    $tb = $pdo->prepare('SELECT * FROM bookings WHERE id = ? LIMIT 1');
    $tb->execute([$timelineId]);
    $timelineBooking = $tb->fetch();
    if ($timelineBooking) {
        $hStmt = $pdo->prepare('SELECT "STATUS" AS kind, CONCAT(COALESCE(old_status,"-"), " -> ", new_status) AS detail, reason AS note, created_at FROM booking_status_history WHERE booking_id = ?');
        $hStmt->execute([$timelineId]);
        $aStmt = $pdo->prepare('SELECT "APPROVAL" AS kind, CONCAT("Level ", level_no, ": ", decision) AS detail, COALESCE(reason,"-") AS note, COALESCE(decided_at, created_at) AS created_at FROM booking_approvals WHERE booking_id = ?');
        $aStmt->execute([$timelineId]);
        $auStmt = $pdo->prepare("SELECT 'AUDIT' AS kind, action AS detail, COALESCE(new_values, old_values) AS note, created_at FROM audit_logs WHERE table_name = 'bookings' AND record_id = ?");
        $auStmt->execute([(string) $timelineId]);
        $timelineEvents = array_merge($hStmt->fetchAll(), $aStmt->fetchAll(), $auStmt->fetchAll());
        usort($timelineEvents, fn($x, $y) => strcmp($x['created_at'], $y['created_at']));
    }
}

$orgWhere = $isSuper ? '' : ' AND b.organization_id = ' . $orgId;
$orgWhereSimple = $isSuper ? '' : ' AND organization_id = ' . $orgId;

$bookings = $pdo->query("
    SELECT b.*, u.name AS customer_name, u.phone AS customer_phone, r.name AS item_name, r.item_type,
           p.payment_method, p.payment_status, p.amount AS pay_amount,
           ret.condition_status, ret.deposit_refunded
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rental_items r ON b.item_id = r.id
    LEFT JOIN payments p ON p.booking_id = b.id
    LEFT JOIN rental_returns ret ON ret.booking_id = b.id
    WHERE 1=1 {$orgWhere}
    ORDER BY b.id DESC LIMIT 30
")->fetchAll();

$pendingApprovals = $pdo->query("
    SELECT ba.*, b.booking_code, b.total_price, u.name AS customer_name
    FROM booking_approvals ba
    JOIN bookings b ON b.id = ba.booking_id
    JOIN users u ON u.id = b.user_id
    WHERE ba.decision = 'pending' {$orgWhere}
    ORDER BY ba.id DESC
")->fetchAll();

$periods = $pdo->query('SELECT * FROM accounting_periods ORDER BY period_ym DESC')->fetchAll();
$overdue = $pdo->query("SELECT booking_code, dropoff_date, status FROM bookings WHERE status IN ('confirmed','active') AND dropoff_date < CURDATE() {$orgWhereSimple}")->fetchAll();
?>

<div class="container" style="padding: 28px 0 60px; display:grid; gap:22px;">
    <?php if ($timelineBooking): ?>
        <div class="panel" style="border-left:4px solid #F5B700;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <h3 style="font-size:16px; font-weight:800;">Linimasa Dokumen: <?= e($timelineBooking['booking_code']) ?> (Feature 110)</h3>
                <a href="<?= e(base_url('admin/bookings.php')) ?>" class="btn btn-outline btn-sm">Tutup</a>
            </div>
            <?php if (empty($timelineEvents)): ?>
                <p style="color:var(--text-muted);">Belum ada riwayat kejadian untuk dokumen ini.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead><tr><th>Waktu</th><th>Jenis</th><th>Kejadian</th><th>Catatan / Data</th></tr></thead>
                    <tbody>
                        <?php foreach ($timelineEvents as $ev): ?>
                            <tr>
                                <td><?= e($ev['created_at']) ?></td>
                                <td><span class="badge badge-info"><?= e($ev['kind']) ?></span></td>
                                <td><strong><?= e($ev['detail']) ?></strong></td>
                                <td><code><?= e((string) $ev['note']) ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Overdue + Period Lock + Approvals Bar -->
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel">
            <h3 style="font-size:15px; font-weight:800; margin-bottom:10px;">Tenggat Terlambat (<?= count($overdue) ?>) &amp; Transaksi Berulang</h3>
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="run_overdue_cursor"><button class="btn btn-dark btn-sm">Jalankan Batch Kursor Terlambat</button></form>
                <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="run_recurring"><button class="btn btn-outline btn-sm">Jalankan Langganan Berulang</button></form>
            </div>
            <?php foreach ($overdue as $ov): ?>
                <div style="font-size:12.5px; color:#DC2626;">⚠️ <strong><?= e($ov['booking_code']) ?></strong> melewati batas <?= e($ov['dropoff_date']) ?> (<?= e($ov['status']) ?>)</div>
            <?php endforeach; ?>
        </div>

        <div class="panel">
            <h3 style="font-size:15px; font-weight:800; margin-bottom:10px;">Penutupan Periode Akuntansi (Feature 44)</h3>
            <?php if (has_permission('period.close', $adminUser)): ?>
            <form method="post" style="display:flex; gap:8px; margin-bottom:10px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="close_period">
                <input type="month" name="period_ym" class="form-control" value="<?= e(date('Y-m', strtotime('-1 month'))) ?>" required>
                <button type="submit" class="btn btn-danger btn-sm">Tutup &amp; Kunci Periode</button>
            </form>
            <?php endif; ?>
            <?php foreach ($periods as $pr): ?>
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:12.5px; padding:4px 0;">
                    <span>Periode <strong><?= e($pr['period_ym']) ?></strong>: <?= (int) $pr['is_closed'] ? '<span class="badge badge-danger">TERKUNCI</span>' : '<span class="badge badge-success">TERBUKA</span>' ?></span>
                    <?php if ((int) $pr['is_closed'] && has_permission('period.close', $adminUser)): ?>
                        <form method="post" style="display:flex; gap:4px;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="reopen_period"><input type="hidden" name="period_ym" value="<?= e($pr['period_ym']) ?>">
                            <input type="text" name="reopen_reason" placeholder="Alasan buka" class="form-control" style="padding:2px 6px; font-size:11px; width:120px;" required>
                            <button class="btn btn-outline btn-sm" style="padding:2px 8px;">Buka</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!empty($pendingApprovals)): ?>
        <div class="panel data-table-wrap">
            <h3 style="font-size:15px; font-weight:800; margin-bottom:10px;">Persetujuan Bertingkat Menunggu Keputusan (SoD Terjaga DB)</h3>
            <table class="data-table">
                <thead><tr><th>Booking</th><th>Pelanggan</th><th>Nilai</th><th>Level</th><th>Keputusan</th></tr></thead>
                <tbody>
                    <?php foreach ($pendingApprovals as $pa): ?>
                        <tr>
                            <td><strong><?= e($pa['booking_code']) ?></strong></td>
                            <td><?= e($pa['customer_name']) ?></td>
                            <td><?= e(format_rupiah($pa['total_price'])) ?></td>
                            <td>Level <?= (int) $pa['level_no'] ?></td>
                            <td style="display:flex; gap:6px;">
                                <?php $canApp = (int) $pa['level_no'] >= 2 ? has_permission('booking.approve_l2', $adminUser) : has_permission('booking.approve_l1', $adminUser); ?>
                                <?php if ($canApp): ?>
                                    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="approve_level"><input type="hidden" name="booking_id" value="<?= (int) $pa['booking_id'] ?>"><input type="hidden" name="level_no" value="<?= (int) $pa['level_no'] ?>"><input type="hidden" name="decision" value="approved"><button class="btn btn-gold btn-sm">Setujui</button></form>
                                    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="approve_level"><input type="hidden" name="booking_id" value="<?= (int) $pa['booking_id'] ?>"><input type="hidden" name="level_no" value="<?= (int) $pa['level_no'] ?>"><input type="hidden" name="decision" value="rejected"><button class="btn btn-danger btn-sm">Tolak</button></form>
                                <?php else: ?>
                                    <small style="color:var(--text-muted);">Perlu izin Level <?= (int) $pa['level_no'] ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="panel data-table-wrap">
        <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 14px;">Manajemen Booking, Pembayaran &amp; Pengembalian (<?= count($bookings) ?>)</h3>
        <table class="data-table">
            <thead>
                <tr><th>Kode &amp; Linimasa</th><th>Pelanggan</th><th>Unit</th><th>Jadwal</th><th>Pembayaran</th><th>Status</th><th>Inspeksi / Retur</th></tr>
            </thead>
            <tbody>
                <?php foreach ($bookings as $bk): ?>
                    <tr>
                        <td>
                            <strong><?= e($bk['booking_code']) ?></strong><br>
                            <a href="<?= e(base_url('admin/bookings.php?timeline_id=' . (int) $bk['id'])) ?>" style="font-size:11.5px; text-decoration:underline;">🕒 Lihat Linimasa</a>
                        </td>
                        <td><?= e($bk['customer_name']) ?><br><small><?= e(mask_phone($bk['customer_phone'])) ?></small></td>
                        <td><?= e($bk['item_name']) ?></td>
                        <td><?= e($bk['pickup_date']) ?> &rarr; <?= e($bk['dropoff_date']) ?></td>
                        <td>
                            <span class="badge <?= status_badge_class($bk['payment_status'] ?? 'unpaid') ?>"><?= e(strtoupper($bk['payment_status'] ?? 'unpaid')) ?></span><br>
                            <small><?= e(format_rupiah($bk['pay_amount'] ?? $bk['total_price'])) ?></small>
                            <?php if (($bk['payment_status'] ?? 'unpaid') === 'unpaid' && has_permission('payment.mark_paid', $adminUser)): ?>
                                <form method="post" style="margin-top:4px;"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="mark_paid"><input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>"><button class="btn btn-gold btn-sm" style="padding:3px 6px;font-size:11px;">Lunas</button></form>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_booking_status"><input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                <select name="status" class="form-control" style="padding:4px; font-size:12px;" onchange="this.form.submit()">
                                    <?php foreach (['pending', 'confirmed', 'active', 'completed', 'cancelled'] as $st): ?>
                                        <option value="<?= $st ?>" <?= $bk['status'] === $st ? 'selected' : '' ?>><?= strtoupper($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </td>
                        <td>
                            <?php if ($bk['condition_status']): ?>
                                <span class="badge <?= status_badge_class($bk['condition_status']) ?>"><?= e(strtoupper($bk['condition_status'])) ?></span><br>
                                <small>Refund: <?= e(format_rupiah($bk['deposit_refunded'])) ?></small>
                            <?php elseif (has_permission('booking.process_return', $adminUser)): ?>
                                <button type="button" class="btn btn-dark btn-sm" onclick="openReturnModal(<?= (int) $bk['id'] ?>, '<?= e($bk['booking_code']) ?>', <?= (float) $bk['deposit_amount'] ?>)">Proses Kembali</button>
                            <?php else: ?>
                                <small style="color:var(--text-muted);">-</small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="returnModal">
    <div class="modal-box">
        <h3 style="font-size: 18px; font-weight: 800; margin-bottom: 6px;">Inspeksi Pengembalian &amp; Retur Sebagian</h3>
        <p id="retCodeLabel" style="color: var(--text-muted); margin-bottom: 14px;"></p>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="process_return">
            <input type="hidden" name="booking_id" id="retBookingId">
            <div class="filter-group">
                <label>Kondisi Unit</label>
                <select name="condition_status" class="form-control">
                    <option value="good">Baik / Mulus</option>
                    <option value="minor_damage">Kerusakan Ringan</option>
                    <option value="major_damage">Kerusakan Berat</option>
                </select>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                <div class="filter-group"><label>Telat (Jam)</label><input type="number" name="late_hours" class="form-control" value="0" min="0"></div>
                <div class="filter-group"><label>Denda Telat</label><input type="number" name="late_fee" class="form-control" value="0" min="0"></div>
                <div class="filter-group"><label>Denda Rusak</label><input type="number" name="damage_fee" class="form-control" value="0" min="0"></div>
                <div class="filter-group"><label>Retur Sebagian (Rp)</label><input type="number" name="partial_refund_amount" class="form-control" value="0" min="0"></div>
            </div>
            <div class="filter-group"><label>Catatan Inspektor</label><textarea name="inspector_notes" rows="2" class="form-control"></textarea></div>
            <div style="display:flex; gap:10px; justify-content:flex-end;">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('returnModal').classList.remove('open')">Batal</button>
                <button type="submit" class="btn btn-gold">Selesaikan &amp; Refund</button>
            </div>
        </form>
    </div>
</div>
<script>
function openReturnModal(id, code, deposit) {
    document.getElementById('retBookingId').value = id;
    document.getElementById('retCodeLabel').textContent = `Kode: ${code} · Deposit: Rp ${Number(deposit).toLocaleString('id-ID')}`;
    document.getElementById('returnModal').classList.add('open');
}
</script>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
