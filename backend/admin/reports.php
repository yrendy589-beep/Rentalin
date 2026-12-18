<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$adminUser = require_permission('report.view');
$pdo = db();
$uid = (int) $adminUser['id'];

$dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01', strtotime('-60 days'));
$dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
$itemType = in_array($_GET['type'] ?? '', ['mobil', 'motor', 'hp'], true) ? $_GET['type'] : '';
$sortCol = match ($_GET['sort'] ?? 'date_desc') {
    'amount_desc' => 'b.total_price DESC',
    'amount_asc' => 'b.total_price ASC',
    default => 'b.pickup_date DESC',
};

// Role-based scoping (Feature 53): non-superadmin restricted to own organization_id
$isSuper = has_permission('booking.view_all', $adminUser);
$orgFilter = $isSuper ? '' : ' AND b.organization_id = ' . (int) $adminUser['organization_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $act = $_POST['action'] ?? '';
    if ($act === 'refresh_summary') {
        $pdo->query('CALL sp_refresh_daily_summary()');
        set_flash('success', 'Tabel ringkasan terjadwal (daily_revenue_summary) diperbarui.');
    } elseif ($act === 'save_favorite') {
        $fname = trim((string) ($_POST['filter_name'] ?? 'Laporan Saya'));
        $fjson = json_encode(['from' => $dateFrom, 'to' => $dateTo, 'type' => $itemType]);
        $pdo->prepare('INSERT INTO saved_report_filters (user_id, name, filter_json) VALUES (?, ?, ?)')->execute([$uid, $fname, $fjson]);
        set_flash('success', "Filter favorit '{$fname}' disimpan.");
    } elseif ($act === 'schedule_report') {
        $email = trim((string) ($_POST['recipient_email'] ?? $adminUser['email']));
        $freq = in_array($_POST['frequency'] ?? '', ['daily', 'weekly', 'monthly'], true) ? $_POST['frequency'] : 'weekly';
        $pdo->prepare('INSERT INTO scheduled_reports (user_id, report_type, recipient_email, frequency) VALUES (?, "revenue_summary", ?, ?)')
            ->execute([$uid, $email, $freq]);
        $pdo->prepare('INSERT INTO email_outbox (recipient_email, subject, body_text) VALUES (?, ?, ?)')
            ->execute([$email, 'Jadwal Laporan Pendapatan DriveX', "Laporan pendapatan ({$freq}) telah dijadwalkan untuk dikirim otomatis."]);
        set_flash('success', "Laporan terjadwal ({$freq}) ditambahkan ke antrean email.");
    }
    header('Location: ' . base_url('admin/reports.php?' . http_build_query($_GET)));
    exit;
}

// Multi-table joined query (Features 45, 51, 53)
$where = ['b.pickup_date BETWEEN ? AND ?', "b.status <> 'cancelled'"];
$params = [$dateFrom, $dateTo];
if ($itemType !== '') {
    $where[] = 'r.item_type = ?';
    $params[] = $itemType;
}
$whereSql = implode(' AND ', $where) . $orgFilter;

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = $pdo->prepare("
        SELECT b.booking_code, u.name AS customer, r.name AS unit, r.item_type, l.city, b.pickup_date, b.total_days, b.total_price, COALESCE(p.payment_status,'unpaid') AS payment_status
        FROM bookings b
        JOIN users u ON u.id = b.user_id
        JOIN rental_items r ON r.id = b.item_id
        JOIN locations l ON l.id = b.pickup_location_id
        LEFT JOIN payments p ON p.booking_id = b.id
        WHERE {$whereSql}
        ORDER BY {$sortCol}
    ");
    $rows->execute($params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_rental.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $data = $rows->fetchAll();
    if ($data) {
        fputcsv($out, array_keys($data[0]));
        foreach ($data as $r) fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Laporan & Analitik Enterprise';
require_once __DIR__ . '/_header.php';

$stmt = $pdo->prepare("
    SELECT b.booking_code, u.name AS customer, r.name AS unit, r.item_type, c.name AS category_name, l.city,
           b.pickup_date, b.total_days, b.total_price, COALESCE(p.payment_status,'unpaid') AS payment_status
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    JOIN rental_items r ON r.id = b.item_id
    JOIN categories c ON c.id = r.category_id
    JOIN locations l ON l.id = b.pickup_location_id
    LEFT JOIN payments p ON p.booking_id = b.id
    WHERE {$whereSql}
    ORDER BY {$sortCol}
");
$stmt->execute($params);
$joinedRows = $stmt->fetchAll();

// Period Comparison (Feature 48)
$curSumStmt = $pdo->prepare("SELECT COALESCE(SUM(total_price),0) FROM bookings b JOIN rental_items r ON r.id=b.item_id WHERE {$whereSql}");
$curSumStmt->execute($params);
$curTotal = (float) $curSumStmt->fetchColumn();

$daysSpan = max(1, (int) ((strtotime($dateTo) - strtotime($dateFrom)) / 86400) + 1);
$prevFrom = date('Y-m-d', strtotime($dateFrom . " -{$daysSpan} days"));
$prevTo = date('Y-m-d', strtotime($dateFrom . ' -1 day'));
$prevStmt = $pdo->prepare("SELECT COALESCE(SUM(total_price),0) FROM bookings WHERE pickup_date BETWEEN ? AND ? AND status <> 'cancelled'");
$prevStmt->execute([$prevFrom, $prevTo]);
$prevTotal = (float) $prevStmt->fetchColumn();
$diff = $curTotal - $prevTotal;
$pctChange = $prevTotal > 0 ? round(($diff / $prevTotal) * 100, 1) : ($curTotal > 0 ? 100.0 : 0.0);

// Crosstab Monthly x Type (Feature 49)
$crosstab = $pdo->query("
    SELECT DATE_FORMAT(b.pickup_date, '%Y-%m') AS bulan,
           SUM(CASE WHEN r.item_type = 'mobil' THEN b.total_price ELSE 0 END) AS rev_mobil,
           SUM(CASE WHEN r.item_type = 'motor' THEN b.total_price ELSE 0 END) AS rev_motor,
           SUM(CASE WHEN r.item_type = 'hp' THEN b.total_price ELSE 0 END) AS rev_hp,
           SUM(b.total_price) AS rev_total
    FROM bookings b
    JOIN rental_items r ON r.id = b.item_id
    WHERE b.status <> 'cancelled'
    GROUP BY DATE_FORMAT(b.pickup_date, '%Y-%m')
    ORDER BY bulan ASC
")->fetchAll();

// Window Functions Trend & Moving Average Forecast (Features 106, 107)
$windowRows = $pdo->query("
    WITH monthly AS (
        SELECT DATE_FORMAT(pickup_date, '%Y-%m') AS bulan, SUM(total_price) AS rev
        FROM bookings WHERE status <> 'cancelled'
        GROUP BY DATE_FORMAT(pickup_date, '%Y-%m')
    )
    SELECT bulan, rev,
           SUM(rev) OVER (ORDER BY bulan) AS running_total,
           AVG(rev) OVER (ORDER BY bulan ROWS BETWEEN 2 PRECEDING AND CURRENT ROW) AS moving_avg_3,
           RANK() OVER (ORDER BY rev DESC) AS rev_rank
    FROM monthly
    ORDER BY bulan ASC
")->fetchAll();

$fastSummary = $pdo->query('SELECT * FROM daily_revenue_summary ORDER BY summary_date DESC LIMIT 10')->fetchAll();
$savedFilters = $pdo->prepare('SELECT * FROM saved_report_filters WHERE user_id = ? ORDER BY id DESC');
$savedFilters->execute([$uid]);
$savedFilters = $savedFilters->fetchAll();
?>

<style>@media print { .no-print, .navbar, .topbar, .admin-nav { display:none !important; } }</style>

<div class="container" style="padding: 28px 0 60px; display:grid; gap:22px;">
    <div class="panel no-print">
        <h3 style="font-size:16px; font-weight:800; margin-bottom:12px;">Penyaring Laporan Dinamis &amp; Favorit</h3>
        <form method="get" style="display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end;">
            <div><label style="font-size:12px;">Dari Tanggal</label><input type="date" name="from" class="form-control" value="<?= e($dateFrom) ?>"></div>
            <div><label style="font-size:12px;">Sampai Tanggal</label><input type="date" name="to" class="form-control" value="<?= e($dateTo) ?>"></div>
            <div><label style="font-size:12px;">Kategori</label><select name="type" class="form-control"><option value="">Semua</option><option value="mobil" <?= $itemType === 'mobil' ? 'selected' : '' ?>>Mobil</option><option value="motor" <?= $itemType === 'motor' ? 'selected' : '' ?>>Motor</option><option value="hp" <?= $itemType === 'hp' ? 'selected' : '' ?>>HP</option></select></div>
            <div><label style="font-size:12px;">Urutan Aman</label><select name="sort" class="form-control"><option value="date_desc">Terbaru</option><option value="amount_desc" <?= ($_GET['sort'] ?? '') === 'amount_desc' ? 'selected' : '' ?>>Nilai Tertinggi</option><option value="amount_asc" <?= ($_GET['sort'] ?? '') === 'amount_asc' ? 'selected' : '' ?>>Nilai Terendah</option></select></div>
            <button type="submit" class="btn btn-gold btn-sm">Terapkan</button>
            <a href="<?= e(base_url('admin/reports.php?' . http_build_query(array_merge($_GET, ['export' => 'csv'])))) ?>" class="btn btn-outline btn-sm">📥 Ekspor CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-dark btn-sm">🖨️ Cetak</button>
        </form>

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-top:12px; padding-top:12px; border-top:1px solid var(--border); align-items:center;">
            <form method="post" style="display:flex; gap:6px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_favorite">
                <input type="text" name="filter_name" class="form-control" placeholder="Nama filter favorit..." required style="width:180px;">
                <button class="btn btn-outline btn-sm">⭐ Simpan Favorit</button>
            </form>
            <?php foreach ($savedFilters as $sf): $fj = json_decode($sf['filter_json'], true) ?: []; ?>
                <a href="<?= e(base_url('admin/reports.php?' . http_build_query($fj))) ?>" class="badge badge-info" style="padding:6px 10px;">⭐ <?= e($sf['name']) ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Period Comparison + Interactive Filtered Chart -->
    <?php
    $chartGrouped = ['mobil' => 0.0, 'motor' => 0.0, 'hp' => 0.0];
    foreach ($joinedRows as $jr) {
        $t = $jr['item_type'] ?? 'mobil';
        $chartGrouped[$t] = ($chartGrouped[$t] ?? 0.0) + (float) $jr['total_price'];
    }
    ?>
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Grafik Interaktif Sesuai Penyaring (Feature 103)</h3>
            <p style="font-size:12px; color:var(--text-muted); margin-bottom:8px;">Mengikuti rentang <strong><?= e($dateFrom) ?></strong> s.d. <strong><?= e($dateTo) ?></strong><?= $itemType !== '' ? ' · Kategori ' . strtoupper($itemType) : '' ?> (Total: <strong><?= e(format_rupiah($curTotal)) ?></strong>)</p>
            <canvas id="filteredRevChart" height="150" style="width:100%;"></canvas>
            <script>
            (function(){
                const cv = document.getElementById('filteredRevChart');
                if (!cv) return;
                const ctx = cv.getContext('2d');
                const items = [
                    {label:'Mobil', val:<?= (float) $chartGrouped['mobil'] ?>, color:'#F5B700'},
                    {label:'Motor', val:<?= (float) $chartGrouped['motor'] ?>, color:'#0F172A'},
                    {label:'HP', val:<?= (float) $chartGrouped['hp'] ?>, color:'#0369A1'}
                ];
                const w = cv.width = Math.max(260, cv.parentElement.clientWidth - 36);
                const h = cv.height = 150;
                const maxV = Math.max(1, ...items.map(i => i.val));
                const bw = Math.max(36, (w - 60) / items.length - 20);
                ctx.font = '11px sans-serif';
                items.forEach((it, i) => {
                    const bh = Math.round((it.val / maxV) * (h - 48));
                    const x = 30 + i * (bw + 24);
                    const y = h - 24 - bh;
                    ctx.fillStyle = it.color;
                    ctx.fillRect(x, y, bw, bh);
                    ctx.fillStyle = '#0F172A';
                    ctx.fillText(it.label, x, h - 8);
                    ctx.fillText('Rp ' + Math.round(it.val).toLocaleString('id-ID'), x, Math.max(12, y - 4));
                });
            })();
            </script>
        </div>
        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Perbandingan Antarperiode (Feature 48)</h3>
            <p style="font-size:13px;">Periode Saat Ini (<?= e($dateFrom) ?> s.d. <?= e($dateTo) ?>): <strong><?= e(format_rupiah($curTotal)) ?></strong></p>
            <p style="font-size:13px;">Periode Sebelumnya (<?= e($prevFrom) ?> s.d. <?= e($prevTo) ?>): <strong><?= e(format_rupiah($prevTotal)) ?></strong></p>
            <p style="font-size:14px; margin-top:6px;">Selisih: <strong style="color:<?= $diff >= 0 ? '#166534' : '#DC2626' ?>;"><?= ($diff >= 0 ? '+' : '') . e(format_rupiah($diff)) ?> (<?= $pctChange ?>%)</strong></p>
            <div class="no-print" style="margin-top:14px; padding-top:12px; border-top:1px solid var(--border);">
                <h4 style="font-size:14px; font-weight:800; margin-bottom:8px;">Jadwal Laporan Email &amp; Ringkasan</h4>
                <form method="post" style="display:flex; gap:8px; margin-bottom:8px;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="schedule_report">
                    <input type="email" name="recipient_email" class="form-control" value="<?= e($adminUser['email']) ?>" required>
                    <select name="frequency" class="form-control" style="max-width:110px;"><option value="weekly">Mingguan</option><option value="daily">Harian</option><option value="monthly">Bulanan</option></select>
                    <button class="btn btn-dark btn-sm">Jadwalkan</button>
                </form>
                <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="refresh_summary"><button class="btn btn-outline btn-sm">🔄 Perbarui Tabel Ringkasan Cepat</button></form>
            </div>
        </div>
    </div>

    <!-- Crosstab & Window Function Analytics -->
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel data-table-wrap">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Tabel Silang Bulanan × Kategori (Feature 49)</h3>
            <table class="data-table">
                <thead><tr><th>Bulan</th><th>Mobil</th><th>Motor</th><th>HP</th><th>Total</th></tr></thead>
                <tbody>
                    <?php foreach ($crosstab as $ct): ?>
                        <tr>
                            <td><strong><?= e($ct['bulan']) ?></strong></td>
                            <td><?= e(format_rupiah($ct['rev_mobil'])) ?></td>
                            <td><?= e(format_rupiah($ct['rev_motor'])) ?></td>
                            <td><?= e(format_rupiah($ct['rev_hp'])) ?></td>
                            <td><strong><?= e(format_rupiah($ct['rev_total'])) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="panel data-table-wrap">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:6px;">Analitik Tren (Window Functions) &amp; Perkiraan (Features 106-107)</h3>
            <p style="font-size:11.5px; color:var(--text-muted); margin-bottom:10px;">Catatan asumsi: perkiraan memakai rata-rata bergerak 3 periode terakhir; tidak memperhitungkan faktor musiman mendadak.</p>
            <table class="data-table">
                <thead><tr><th>Bulan</th><th>Pendapatan</th><th>Total Berjalan</th><th>Rata2 Bergerak (Forecast)</th><th>Rank</th></tr></thead>
                <tbody>
                    <?php foreach ($windowRows as $wr): ?>
                        <tr>
                            <td><strong><?= e($wr['bulan']) ?></strong></td>
                            <td><?= e(format_rupiah($wr['rev'])) ?></td>
                            <td><?= e(format_rupiah($wr['running_total'])) ?></td>
                            <td><?= e(format_rupiah($wr['moving_avg_3'])) ?></td>
                            <td>#<?= (int) $wr['rev_rank'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Joined Detail Table -->
    <div class="panel data-table-wrap">
        <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Rincian Laporan Gabungan (<?= count($joinedRows) ?> Transaksi)</h3>
        <table class="data-table">
            <thead><tr><th>Kode</th><th>Pelanggan</th><th>Unit &amp; Kategori</th><th>Cabang</th><th>Tanggal</th><th>Total</th><th>Bayar</th></tr></thead>
            <tbody>
                <?php foreach ($joinedRows as $jr): ?>
                    <tr>
                        <td><strong><?= e($jr['booking_code']) ?></strong></td>
                        <td><?= e($jr['customer']) ?></td>
                        <td><?= e($jr['unit']) ?> <small>(<?= e($jr['category_name']) ?>)</small></td>
                        <td><?= e($jr['city']) ?></td>
                        <td><?= e($jr['pickup_date']) ?> (<?= (int) $jr['total_days'] ?>h)</td>
                        <td><strong><?= e(format_rupiah($jr['total_price'])) ?></strong></td>
                        <td><span class="badge <?= status_badge_class($jr['payment_status']) ?>"><?= e(strtoupper($jr['payment_status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
