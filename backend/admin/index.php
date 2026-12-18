<?php
declare(strict_types=1);
$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/_header.php';

$pdo = db();
$isSuper = has_permission('booking.view_all', $adminUser);
$orgId = (int) ($adminUser['organization_id'] ?? 1);
$cacheKey = 'admin_dashboard_summary_' . ($isSuper ? 'all' : 'org_' . $orgId);
$dashData = cache_get($cacheKey);
$fromCache = $dashData !== null;

if ($dashData === null) {
    // Query directly from SQL Views (Feature 47)
    $kpi = $pdo->query('SELECT * FROM v_dashboard_kpi LIMIT 1')->fetch();
    $catRev = $pdo->query('SELECT * FROM v_category_revenue ORDER BY paid_revenue DESC')->fetchAll();
    if ($isSuper) {
        $branchPerf = $pdo->query('SELECT * FROM v_branch_performance ORDER BY total_revenue DESC')->fetchAll();
    } else {
        $bpStmt = $pdo->prepare('SELECT * FROM v_branch_performance WHERE organization_id = ? ORDER BY total_revenue DESC');
        $bpStmt->execute([$orgId]);
        $branchPerf = $bpStmt->fetchAll();
    }
    $dashData = ['kpi' => $kpi, 'catRev' => $catRev, 'branchPerf' => $branchPerf];
    cache_set($cacheKey, $dashData, 60, 'dashboard');
} else {
    $kpi = $dashData['kpi'];
    $catRev = $dashData['catRev'];
    $branchPerf = $dashData['branchPerf'];
}

if ($isSuper) {
    $recentBookings = $pdo->query('SELECT * FROM v_customer_bookings ORDER BY id DESC LIMIT 8')->fetchAll();
} else {
    $rbStmt = $pdo->prepare('SELECT * FROM v_customer_bookings WHERE organization_id = ? ORDER BY id DESC LIMIT 8');
    $rbStmt->execute([$orgId]);
    $recentBookings = $rbStmt->fetchAll();
}
?>

<div class="container" style="padding: 28px 0 60px;">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
        <span style="font-size:12.5px; color:var(--text-muted);">
            Sumber: <strong>SQL Views</strong> (<code>v_dashboard_kpi</code>, <code>v_category_revenue</code>) ·
            Cache: <span class="badge <?= $fromCache ? 'badge-success' : 'badge-info' ?>"><?= $fromCache ? 'HIT (Cepat)' : 'MISS (Segar)' ?></span>
        </span>
        <a href="<?= e(base_url('admin/reports.php')) ?>" class="btn btn-outline btn-sm">Buka Analitik Lengkap &rarr;</a>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <small>Total Pendapatan Terbayar</small>
            <strong style="color: #D99B0C;"><?= e(format_rupiah($kpi['total_paid_revenue'] ?? 0)) ?></strong>
        </div>
        <div class="kpi-card">
            <small>Booking Berjalan / Pending</small>
            <strong><?= (int) ($kpi['active_bookings'] ?? 0) ?> <small style="font-size:12px; color:#DC2626;">(<?= (int) ($kpi['overdue_bookings'] ?? 0) ?> terlambat)</small></strong>
        </div>
        <div class="kpi-card">
            <small>Total Unit Aktif</small>
            <strong><?= (int) ($kpi['total_units'] ?? 0) ?> Unit</strong>
        </div>
        <div class="kpi-card">
            <small>Pelanggan Terdaftar</small>
            <strong><?= (int) ($kpi['total_customers'] ?? 0) ?> Orang</strong>
        </div>
    </div>

    <div style="display:grid; grid-template-columns: 1fr 1.6fr; gap: 22px; margin-bottom:22px;">
        <div class="panel">
            <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 14px;">Pendapatan per Kategori (View)</h3>
            <canvas id="catChart" height="220"></canvas>
            <table class="spec-table" style="margin-top:12px;">
                <?php foreach ($catRev as $cr): ?>
                    <tr>
                        <td><?= e($cr['category_name']) ?> <small>(<?= e(strtoupper((string) $cr['item_type'])) ?>)</small></td>
                        <td><strong><?= e(format_rupiah($cr['paid_revenue'])) ?></strong> (<?= (int) $cr['total_bookings'] ?>x)</td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div class="panel data-table-wrap">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
                <h3 style="font-size: 16px; font-weight: 800;">Booking Terbaru (<code>v_customer_bookings</code>)</h3>
                <a href="<?= e(base_url('admin/bookings.php')) ?>" class="btn btn-outline btn-sm">Kelola Semua</a>
            </div>
            <table class="data-table">
                <thead>
                    <tr><th>Kode</th><th>Pelanggan</th><th>Unit</th><th>Jadwal</th><th>Bayar</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recentBookings as $bk): ?>
                        <tr>
                            <td><strong><?= e($bk['booking_code']) ?></strong></td>
                            <td><?= e($bk['customer_name']) ?></td>
                            <td><?= e($bk['item_name']) ?> <small>(<?= e(strtoupper($bk['item_type'])) ?>)</small></td>
                            <td><?= e($bk['pickup_date']) ?> (<?= (int) $bk['total_days'] ?>h)</td>
                            <td><span class="badge <?= status_badge_class($bk['payment_status']) ?>"><?= e(strtoupper($bk['payment_status'])) ?></span></td>
                            <td><span class="badge <?= status_badge_class($bk['status']) ?>"><?= e(strtoupper($bk['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
// Lightweight built-in SVG/Canvas Bar Chart (no CDN failure risk, CSP safe)
(function(){
    const canvas = document.getElementById('catChart');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    const data = <?= json_encode(array_map(fn($r) => ['label' => $r['category_name'], 'val' => (float) $r['paid_revenue']], $catRev)) ?>;
    const w = canvas.width = canvas.parentElement.clientWidth - 32;
    const h = canvas.height = 200;
    const maxV = Math.max(1, ...data.map(d => d.val));
    const barW = Math.max(20, (w - 40) / Math.max(1, data.length) - 10);
    ctx.clearRect(0, 0, w, h);
    ctx.font = '10px sans-serif';
    data.forEach((d, i) => {
        const bh = Math.round((d.val / maxV) * (h - 45));
        const x = 20 + i * (barW + 10);
        const y = h - 25 - bh;
        ctx.fillStyle = '#F5B700';
        ctx.fillRect(x, y, barW, bh);
        ctx.fillStyle = '#0F172A';
        ctx.fillText(d.label.slice(0, 10), x, h - 8);
    });
})();
</script>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
