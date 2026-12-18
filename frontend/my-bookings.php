<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';
$user = require_login('my-bookings.php');
$pdo = db();
$uid = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';
    $bookingId = (int) ($_POST['booking_id'] ?? 0);

    $ownStmt = $pdo->prepare('SELECT * FROM bookings WHERE id = ? AND user_id = ? LIMIT 1');
    $ownStmt->execute([$bookingId, $uid]);
    $booking = $ownStmt->fetch();

    if ($booking) {
        if ($action === 'pay_now' || $action === 'pay_webhook_sim') {
            $eventId = 'EVT-' . $booking['booking_code'] . '-' . bin2hex(random_bytes(4));
            $payload = json_encode([
                'event_id' => $eventId,
                'booking_code' => $booking['booking_code'],
                'payment_status' => 'paid',
                'provider' => 'midtrans_sim',
            ]);
            $sig = hash_hmac('sha256', $payload, env_val('WEBHOOK_HMAC_SECRET', 'drivex-hmac-secret-2026-lampung'));

            $pdo->beginTransaction();
            $pdo->prepare('INSERT IGNORE INTO webhook_events (event_id, provider, booking_code, status, payload_json, signature) VALUES (?, "midtrans_sim", ?, "paid", ?, ?)')
                ->execute([$eventId, $booking['booking_code'], $payload, $sig]);
            $pdo->prepare('UPDATE payments SET payment_status = "paid", paid_at = NOW() WHERE booking_id = ? AND payment_status <> "paid"')->execute([$bookingId]);
            $pdo->prepare('UPDATE bookings SET status = "confirmed" WHERE id = ? AND status = "pending"')->execute([$bookingId]);
            $pdo->prepare('INSERT INTO booking_status_history (booking_id, old_status, new_status, changed_by, reason) VALUES (?, ?, "confirmed", ?, "Pembayaran terverifikasi via webhook")')
                ->execute([$bookingId, $booking['status'], $uid]);
            $pdo->commit();

            dispatch_webhook_event('payment.paid', ['booking_code' => $booking['booking_code']]);
            log_activity($uid, 'my-bookings.php', 'pay_booking', "Membayar {$booking['booking_code']}");
            set_flash('success', "Pembayaran {$booking['booking_code']} berhasil diverifikasi (HMAC Webhook)!");
        } elseif ($action === 'cancel_booking') {
            $call = $pdo->prepare('CALL sp_cancel_booking(?, ?, ?, @sc, @msg)');
            $call->execute([$bookingId, $uid, 'Dibatalkan oleh pelanggan']);
            $call->closeCursor();
            $res = $pdo->query('SELECT @sc AS sc, @msg AS msg')->fetch();
            set_flash(((int) $res['sc']) === 200 ? 'info' : 'error', (string) $res['msg']);
        } elseif ($action === 'upload_attachment' && isset($_FILES['attachment'])) {
            $up = handle_secure_upload($_FILES['attachment'], $uid);
            if (!$up['ok']) {
                set_flash('error', $up['error']);
            } else {
                // Versioned attachment support (Feature 155)
                $existingAtt = $pdo->prepare('SELECT id, current_version FROM booking_attachments WHERE booking_id = ? AND original_name = ? LIMIT 1');
                $existingAtt->execute([$bookingId, $up['original_name']]);
                $ex = $existingAtt->fetch();
                if ($ex) {
                    $newVer = (int) $ex['current_version'] + 1;
                    $pdo->prepare('UPDATE booking_attachments SET stored_name = ?, mime_type = ?, file_size = ?, current_version = ? WHERE id = ?')
                        ->execute([$up['stored_name'], $up['mime_type'], $up['file_size'], $newVer, $ex['id']]);
                    $pdo->prepare('INSERT INTO file_versions (attachment_id, version_no, stored_name, file_size, uploaded_by) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$ex['id'], $newVer, $up['stored_name'], $up['file_size'], $uid]);
                } else {
                    $pdo->prepare('INSERT INTO booking_attachments (booking_id, uploaded_by, original_name, stored_name, mime_type, file_size, current_version) VALUES (?, ?, ?, ?, ?, ?, 1)')
                        ->execute([$bookingId, $uid, $up['original_name'], $up['stored_name'], $up['mime_type'], $up['file_size']]);
                    $attId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO file_versions (attachment_id, version_no, stored_name, file_size, uploaded_by) VALUES (?, 1, ?, ?, ?)')
                        ->execute([$attId, $up['stored_name'], $up['file_size'], $uid]);
                }
                log_activity($uid, 'my-bookings.php', 'upload_attachment', "Mengunggah lampiran {$up['original_name']}");
                set_flash('success', "Lampiran {$up['original_name']} berhasil diunggah ke penyimpanan aman.");
            }
        } elseif ($action === 'restore_file_version') {
            $attId = (int) ($_POST['attachment_id'] ?? 0);
            $verNo = (int) ($_POST['version_no'] ?? 0);
            $vStmt = $pdo->prepare('
                SELECT fv.*, a.current_version, a.original_name
                FROM file_versions fv
                JOIN booking_attachments a ON a.id = fv.attachment_id
                WHERE fv.attachment_id = ? AND fv.version_no = ? AND a.booking_id = ?
                LIMIT 1
            ');
            $vStmt->execute([$attId, $verNo, $bookingId]);
            $fv = $vStmt->fetch();
            if ($fv) {
                $newVer = (int) $fv['current_version'] + 1;
                $pdo->prepare('UPDATE booking_attachments SET stored_name = ?, file_size = ?, current_version = ? WHERE id = ?')
                    ->execute([$fv['stored_name'], $fv['file_size'], $newVer, $attId]);
                $pdo->prepare('INSERT INTO file_versions (attachment_id, version_no, stored_name, file_size, uploaded_by) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$attId, $newVer, $fv['stored_name'], $fv['file_size'], $uid]);
                log_activity($uid, 'my-bookings.php', 'restore_file_version', "Memulihkan {$fv['original_name']} v{$verNo} menjadi v{$newVer}");
                set_flash('success', "Versi v{$verNo} dari {$fv['original_name']} berhasil dipulihkan sebagai v{$newVer}.");
            }
        } elseif ($action === 'add_comment') {
            $txt = trim((string) ($_POST['comment_text'] ?? ''));
            if ($txt !== '') {
                // Detect @username mentions only for users authorized on this booking (owner or admin/staff) (Feature 159)
                preg_match_all('/@([a-zA-Z0-9_]+)/', $txt, $m);
                $mentionedIds = [];
                foreach ($m[1] ?? [] as $uname) {
                    $uStmt = $pdo->prepare("SELECT id, role FROM users WHERE username = ? AND deleted_at IS NULL LIMIT 1");
                    $uStmt->execute([$uname]);
                    $target = $uStmt->fetch();
                    if ($target && ((int) $target['id'] === (int) $booking['user_id'] || $target['role'] === 'admin')) {
                        $mentionedIds[] = (int) $target['id'];
                        create_notification((int) $target['id'], 'mention', "Anda disebut di {$booking['booking_code']}", "{$user['name']} menyebut Anda: " . substr($txt, 0, 100), 'my-bookings.php');
                    }
                }
                $pdo->prepare('INSERT INTO booking_comments (booking_id, user_id, comment_text, mentioned_user_ids) VALUES (?, ?, ?, ?)')
                    ->execute([$bookingId, $uid, $txt, implode(',', $mentionedIds)]);
                set_flash('success', 'Komentar ditambahkan.');
            }
        } elseif ($action === 'delete_comment') {
            $cmtId = (int) ($_POST['comment_id'] ?? 0);
            $pdo->prepare('UPDATE booking_comments SET deleted_at = NOW(), deleted_by = ? WHERE id = ? AND booking_id = ? AND user_id = ? AND deleted_at IS NULL')
                ->execute([$uid, $cmtId, $bookingId, $uid]);
            log_activity($uid, 'my-bookings.php', 'delete_comment', "Menghapus komentar #{$cmtId} pada {$booking['booking_code']}");
            set_flash('info', 'Komentar dihapus dengan jejak waktu tersimpan.');
        } elseif ($action === 'submit_review' && $booking['status'] === 'completed') {
            $rating = max(1, min(5, (int) ($_POST['rating'] ?? 5)));
            $comment = trim((string) ($_POST['comment'] ?? ''));
            if ($comment !== '') {
                $exists = $pdo->prepare('SELECT id FROM reviews WHERE booking_id = ? LIMIT 1');
                $exists->execute([$bookingId]);
                if (!$exists->fetch()) {
                    $cls = ai_classify_review($comment);
                    $pdo->prepare('INSERT INTO reviews (booking_id, user_id, item_id, rating, comment, ai_sentiment, ai_topic, is_featured) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
                        ->execute([$bookingId, $uid, (int) $booking['item_id'], $rating, $comment, $cls['sentiment'], $cls['topic']]);
                    set_flash('success', "Terima kasih! Ulasan terkirim (Label AI: {$cls['sentiment']} · {$cls['topic']}).");
                }
            }
        }
    }
    header('Location: ' . base_url('my-bookings.php'));
    exit;
}

$stmt = $pdo->prepare('
    SELECT b.*, r.name AS item_name, r.item_type, r.image, r.slug,
           pl.name AS pickup_loc, dl.name AS dropoff_loc,
           p.payment_method, p.payment_status, p.amount AS pay_amount, p.transaction_ref,
           ret.condition_status, ret.deposit_refunded,
           (SELECT COUNT(*) FROM reviews rv WHERE rv.booking_id = b.id) AS has_review
    FROM bookings b
    JOIN rental_items r ON b.item_id = r.id
    JOIN locations pl ON b.pickup_location_id = pl.id
    JOIN locations dl ON b.dropoff_location_id = dl.id
    LEFT JOIN payments p ON p.booking_id = b.id
    LEFT JOIN rental_returns ret ON ret.booking_id = b.id
    WHERE b.user_id = ?
    ORDER BY b.id DESC
');
$stmt->execute([$uid]);
$bookings = $stmt->fetchAll();

// Preload attachments, file versions & comments (including deleted trail)
$attMap = [];
$verMap = [];
$cmtMap = [];
if (!empty($bookings)) {
    $ids = array_column($bookings, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $aStmt = $pdo->prepare("SELECT * FROM booking_attachments WHERE booking_id IN ({$in}) ORDER BY id DESC");
    $aStmt->execute($ids);
    $attIds = [];
    foreach ($aStmt->fetchAll() as $a) {
        $attMap[$a['booking_id']][] = $a;
        $attIds[] = (int) $a['id'];
    }
    if (!empty($attIds)) {
        $aIn = implode(',', array_fill(0, count($attIds), '?'));
        $vStmt = $pdo->prepare("SELECT * FROM file_versions WHERE attachment_id IN ({$aIn}) ORDER BY version_no DESC");
        $vStmt->execute($attIds);
        foreach ($vStmt->fetchAll() as $fv) {
            $verMap[$fv['attachment_id']][] = $fv;
        }
    }
    $cStmt = $pdo->prepare("SELECT c.*, u.name AS author_name, u.username, du.name AS deleter_name FROM booking_comments c JOIN users u ON u.id = c.user_id LEFT JOIN users du ON du.id = c.deleted_by WHERE c.booking_id IN ({$in}) ORDER BY c.id ASC");
    $cStmt->execute($ids);
    foreach ($cStmt->fetchAll() as $c) {
        $cmtMap[$c['booking_id']][] = $c;
    }
}

$pageTitle = 'Booking Saya';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-banner">
    <div class="container">
        <h1>Daftar Booking Saya</h1>
        <p>Pantau pesanan, cetak faktur, unggah dokumen pendukung, diskusi dengan @admin, &amp; beri ulasan.</p>
    </div>
</div>

<div class="container" style="padding: 32px 0 60px;">
    <?php if (empty($bookings)): ?>
        <div class="panel" style="text-align: center; padding: 48px 20px;">
            <h3>Belum ada riwayat booking</h3>
            <p style="color: var(--text-muted); margin: 8px 0 20px;">Yuk temukan mobil, motor, atau smartphone flagship untuk kebutuhan Anda.</p>
            <a href="<?= e(base_url('catalog.php')) ?>" class="btn btn-gold">Jelajahi Katalog</a>
        </div>
    <?php else: ?>
        <?php foreach ($bookings as $bk):
            $atts = $attMap[$bk['id']] ?? [];
            $cmts = $cmtMap[$bk['id']] ?? [];
        ?>
            <div class="panel" style="margin-bottom:20px;">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; padding-bottom:14px; border-bottom:1px solid var(--border);">
                    <div style="display:flex; gap:12px; align-items:center;">
                        <img src="<?= e(base_url($bk['image'])) ?>" alt="" style="width:64px; height:48px; object-fit:contain; border-radius:8px; border:1px solid #E2E8F0;">
                        <div>
                            <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                                <strong style="font-size:16px;"><?= e($bk['booking_code']) ?></strong>
                                <span class="badge <?= status_badge_class($bk['status']) ?>"><?= e(strtoupper($bk['status'])) ?></span>
                                <span class="badge <?= status_badge_class($bk['payment_status'] ?? 'unpaid') ?>"><?= e(strtoupper($bk['payment_status'] ?? 'unpaid')) ?></span>
                                <?php if (($bk['approval_status'] ?? 'not_required') !== 'not_required'): ?>
                                    <span class="badge badge-warning">Approval: <?= e(strtoupper($bk['approval_status'])) ?></span>
                                <?php endif; ?>
                            </div>
                            <a href="<?= e(base_url('detail.php?slug=' . urlencode($bk['slug']))) ?>" style="font-weight:700;"><?= e($bk['item_name']) ?></a>
                            <small style="color:var(--text-muted); display:block;">
                                <?= e($bk['pickup_date']) ?> &rarr; <?= e($bk['dropoff_date']) ?> (<?= (int) $bk['total_days'] ?> hari) · <?= e($bk['pickup_loc']) ?> · Total: <strong><?= e(format_rupiah($bk['pay_amount'] ?? ($bk['total_price'] + $bk['deposit_amount']))) ?></strong>
                            </small>
                        </div>
                    </div>

                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        <a href="<?= e(base_url('invoice.php?code=' . urlencode($bk['booking_code']))) ?>" class="btn btn-outline btn-sm" target="_blank">🖨️ Cetak Faktur</a>
                        <?php if (($bk['payment_status'] ?? 'unpaid') === 'unpaid' && $bk['status'] !== 'cancelled'): ?>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="pay_webhook_sim">
                                <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                <button type="submit" class="btn btn-gold btn-sm">Bayar (Simulasi Webhook)</button>
                            </form>
                        <?php endif; ?>
                        <?php if (in_array($bk['status'], ['pending', 'confirmed'], true)): ?>
                            <form method="post" onsubmit="return confirm('Batalkan booking ini?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="cancel_booking">
                                <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                                <button type="submit" class="btn btn-outline btn-sm">Batalkan</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($bk['status'] === 'completed' && !(int) $bk['has_review']): ?>
                            <button type="button" class="btn btn-dark btn-sm" onclick="openReviewModal(<?= (int) $bk['id'] ?>, '<?= e($bk['item_name']) ?>')">Beri Ulasan</button>
                        <?php endif; ?>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:18px; margin-top:14px;">
                    <div>
                        <strong style="font-size:13px;">Lampiran Dokumen (KTP/SIM/Bukti Bayar)</strong>
                        <form method="post" enctype="multipart/form-data" style="display:flex; gap:6px; margin:8px 0;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="upload_attachment">
                            <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                            <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf" class="form-control" required style="font-size:12px;">
                            <button type="submit" class="btn btn-outline btn-sm">Unggah</button>
                        </form>
                        <?php foreach ($atts as $att): $vers = $verMap[$att['id']] ?? []; ?>
                            <div style="font-size:12px; margin-top:6px; padding:6px; background:#F8FAFC; border-radius:6px;">
                                📎 <a href="<?= e(base_url('api/download.php?id=' . (int) $att['id'])) ?>" style="text-decoration:underline; font-weight:700;"><?= e($att['original_name']) ?></a>
                                (v<?= (int) $att['current_version'] ?>, <?= round((int) $att['file_size'] / 1024, 1) ?> KB)
                                <?php if (count($vers) > 1): ?>
                                    <div style="margin-top:4px; display:flex; gap:6px; flex-wrap:wrap;">
                                        <?php foreach ($vers as $vr): if ((int) $vr['version_no'] === (int) $att['current_version']) continue; ?>
                                            <form method="post" style="display:inline-flex; gap:4px; align-items:center;">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="restore_file_version"><input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>"><input type="hidden" name="attachment_id" value="<?= (int) $att['id'] ?>"><input type="hidden" name="version_no" value="<?= (int) $vr['version_no'] ?>">
                                                <a href="<?= e(base_url('api/download.php?id=' . (int) $att['id'] . '&ver=' . (int) $vr['version_no'])) ?>" style="font-size:11px; color:#475569;">v<?= (int) $vr['version_no'] ?></a>
                                                <button type="submit" class="btn btn-outline btn-sm" style="padding:1px 6px; font-size:10.5px;">Pulihkan v<?= (int) $vr['version_no'] ?></button>
                                            </form>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div>
                        <strong style="font-size:13px;">Diskusi Dokumen (ketik <code>@user_1</code> untuk sebut admin)</strong>
                        <?php foreach ($cmts as $cm): ?>
                            <div style="font-size:12.5px; padding:4px 0; border-bottom:1px dashed #E2E8F0; display:flex; justify-content:space-between; gap:8px;">
                                <?php if (!empty($cm['deleted_at'])): ?>
                                    <span style="color:var(--text-muted); font-style:italic;">[Komentar oleh <?= e($cm['author_name']) ?> dihapus pada <?= e($cm['deleted_at']) ?>]</span>
                                <?php else: ?>
                                    <span><strong><?= e($cm['author_name']) ?></strong>: <?= e($cm['comment_text']) ?></span>
                                    <?php if ((int) $cm['user_id'] === $uid): ?>
                                        <form method="post" style="display:inline;"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_comment"><input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>"><input type="hidden" name="comment_id" value="<?= (int) $cm['id'] ?>"><button type="submit" style="background:none;border:none;color:#DC2626;font-size:11px;cursor:pointer;">Hapus</button></form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <form method="post" style="display:flex; gap:6px; margin-top:8px;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="add_comment">
                            <input type="hidden" name="booking_id" value="<?= (int) $bk['id'] ?>">
                            <input type="text" name="comment_text" class="form-control" placeholder="Tulis pesan atau @user_1..." required style="font-size:12px;">
                            <button type="submit" class="btn btn-dark btn-sm">Kirim</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Review Modal -->
<div class="modal-backdrop" id="reviewModal">
    <div class="modal-box">
        <h3 style="font-size: 18px; font-weight: 800; margin-bottom: 6px;">Tulis Ulasan Unit</h3>
        <p id="reviewItemName" style="color: var(--text-muted); margin-bottom: 14px;"></p>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="submit_review">
            <input type="hidden" name="booking_id" id="reviewBookingId">
            <div class="filter-group">
                <label for="rating">Rating Bintang</label>
                <select name="rating" id="rating" class="form-control">
                    <option value="5">★★★★★ (5/5 — Luar Biasa)</option>
                    <option value="4">★★★★☆ (4/5 — Sangat Baik)</option>
                    <option value="3">★★★☆☆ (3/5 — Cukup)</option>
                    <option value="2">★★☆☆☆ (2/5 — Kurang)</option>
                    <option value="1">★☆☆☆☆ (1/5 — Buruk)</option>
                </select>
            </div>
            <div class="filter-group">
                <label for="comment">Komentar Anda</label>
                <textarea name="comment" id="comment" rows="3" class="form-control" required placeholder="Ceritakan pengalaman sewa Anda..."></textarea>
            </div>
            <div style="display:flex; gap:10px; justify-content:flex-end;">
                <button type="button" class="btn btn-outline" onclick="closeReviewModal()">Batal</button>
                <button type="submit" class="btn btn-gold">Kirim Ulasan</button>
            </div>
        </form>
    </div>
</div>

<script>
function openReviewModal(bookingId, itemName) {
    document.getElementById('reviewBookingId').value = bookingId;
    document.getElementById('reviewItemName').textContent = itemName;
    document.getElementById('reviewModal').classList.add('open');
}
function closeReviewModal() {
    document.getElementById('reviewModal').classList.remove('open');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
