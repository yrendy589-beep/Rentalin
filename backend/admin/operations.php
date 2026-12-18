<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$adminUser = require_permission('ops.manage');
$pdo = db();
$uid = (int) $adminUser['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $act = $_POST['action'] ?? '';
    if ($act === 'process_outbox') {
        $cnt = process_email_outbox(30);
        set_flash('success', "Antrean email diproses: {$cnt} email terkirim (tersimpan ke log & outbox).");
    } elseif ($act === 'process_webhooks') {
        $res = process_pending_webhooks(20);
        set_flash('info', "Webhook diproses: {$res['delivered']} terkirim, {$res['retrying']} dijadwalkan ulang, {$res['failed']} gagal.");
    } elseif ($act === 'enqueue_job') {
        $jtype = in_array($_POST['job_type'] ?? '', ['refresh_summary', 'rebuild_embeddings'], true) ? $_POST['job_type'] : 'refresh_summary';
        $pdo->prepare('INSERT INTO background_jobs (job_type, status, created_by) VALUES (?, "pending", ?)')->execute([$jtype, $uid]);
        set_flash('success', "Pekerjaan latar '{$jtype}' ditambahkan ke antrean.");
    } elseif ($act === 'run_jobs') {
        $jobs = $pdo->query("SELECT * FROM background_jobs WHERE status = 'pending' ORDER BY id ASC LIMIT 10")->fetchAll();
        $done = 0;
        foreach ($jobs as $jb) {
            $pdo->prepare("UPDATE background_jobs SET status = 'running', started_at = NOW(), attempts = attempts + 1 WHERE id = ?")->execute([$jb['id']]);
            if ($jb['job_type'] === 'refresh_summary') {
                $pdo->query('CALL sp_refresh_daily_summary()');
            }
            $pdo->prepare("UPDATE background_jobs SET status = 'completed', finished_at = NOW(), result_text = 'Sukses dijalankan oleh worker' WHERE id = ?")->execute([$jb['id']]);
            $done++;
        }
        set_flash('success', "{$done} pekerjaan latar selesai dijalankan.");
    } elseif ($act === 'clear_cache') {
        $pdo->exec('DELETE FROM query_cache_store');
        set_flash('info', 'Cache kueri dibersihkan.');
    } elseif ($act === 'add_webhook_sub') {
        $url = trim((string) ($_POST['target_url'] ?? ''));
        $sec = trim((string) ($_POST['secret_key'] ?? 'secret123'));
        if ($url !== '') {
            $pdo->prepare('INSERT INTO webhook_subscriptions (user_id, target_url, secret_key, event_types) VALUES (?, ?, ?, "booking.created,payment.paid")')
                ->execute([$uid, $url, $sec]);
            set_flash('success', 'Langganan webhook ditambahkan.');
        }
    } elseif ($act === 'resolve_slow_query') {
        $sqId = (int) ($_POST['slow_id'] ?? 0);
        $st = in_array($_POST['status'] ?? '', ['open', 'indexed', 'ignored'], true) ? $_POST['status'] : 'indexed';
        $notes = trim((string) ($_POST['resolution_notes'] ?? 'Ditambahkan indeks'));
        $pdo->prepare('UPDATE slow_query_logs SET status = ?, resolution_notes = ? WHERE id = ?')->execute([$st, $notes, $sqId]);
        set_flash('success', "Tindak lanjut query lambat #{$sqId} diperbarui ({$st}).");
    }
    header('Location: ' . base_url('admin/operations.php'));
    exit;
}

$pageTitle = 'Operasional, Antrean & Kesehatan Sistem';
require_once __DIR__ . '/_header.php';

// Health checks (Feature 117)
$dbOk = true;
try {
    $pdo->query('SELECT 1');
} catch (Throwable) {
    $dbOk = false;
}
$freeMb = round((disk_free_space(__DIR__) ?: 0) / 1048576, 1);
$outbox = $pdo->query('SELECT * FROM email_outbox ORDER BY id DESC LIMIT 15')->fetchAll();
$jobs = $pdo->query('SELECT * FROM background_jobs ORDER BY id DESC LIMIT 10')->fetchAll();
$webhooks = $pdo->query('SELECT * FROM webhook_deliveries ORDER BY id DESC LIMIT 10')->fetchAll();
$slows = $pdo->query('SELECT * FROM slow_query_logs ORDER BY id DESC LIMIT 10')->fetchAll();
$cacheCount = (int) $pdo->query('SELECT COUNT(*) FROM query_cache_store WHERE expires_at > NOW()')->fetchColumn();
$repLag = check_replication_lag();
?>

<div class="container" style="padding: 28px 0 60px; display:grid; gap:22px;">
    <div class="kpi-grid">
        <div class="kpi-card"><small>Koneksi Basis Data</small><strong style="color:<?= $dbOk ? '#166534' : '#DC2626' ?>;"><?= $dbOk ? 'SEHAT (OK)' : 'TERPUTUS' ?></strong></div>
        <div class="kpi-card"><small>Ruang Disk Tersedia</small><strong><?= number_format($freeMb, 0, ',', '.') ?> MB</strong></div>
        <div class="kpi-card"><small>Cache Kueri Aktif</small><strong><?= $cacheCount ?> Entri</strong></div>
        <div class="kpi-card"><small>Salinan Baca (Jeda <?= (int) ($repLag['seconds_behind_master'] ?? 0) ?>s / <?= e((string) ($repLag['probe_ms'] ?? 0)) ?>ms)</small><strong><?= $repLag['configured'] ? 'REPLIKA AKTIF' : 'READONLY VIEW' ?></strong></div>
    </div>

    <div class="panel" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="process_outbox"><button class="btn btn-gold btn-sm">✉️ Kirim Antrean Email</button></form>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="process_webhooks"><button class="btn btn-dark btn-sm">🔗 Proses Antrean Webhook</button></form>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="enqueue_job"><input type="hidden" name="job_type" value="refresh_summary"><button class="btn btn-outline btn-sm">+ Antre Job Rekap</button></form>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="run_jobs"><button class="btn btn-outline btn-sm">⚙️ Jalankan Job Latar</button></form>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="clear_cache"><button class="btn btn-outline btn-sm">🗑️ Kosongkan Cache</button></form>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel data-table-wrap">
            <h3 style="font-size:15px; font-weight:800; margin-bottom:10px;">Antrean Email Keluar (Outbox Pattern - Feature 133)</h3>
            <table class="data-table">
                <thead><tr><th>Penerima</th><th>Subjek</th><th>Status</th><th>Waktu</th></tr></thead>
                <tbody>
                    <?php foreach ($outbox as $eo): ?>
                        <tr>
                            <td><?= e($eo['recipient_email']) ?></td>
                            <td><small><?= e($eo['subject']) ?></small></td>
                            <td><span class="badge <?= status_badge_class($eo['status'] === 'sent' ? 'active' : $eo['status']) ?>"><?= e(strtoupper($eo['status'])) ?></span></td>
                            <td><?= e($eo['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="panel data-table-wrap">
            <h3 style="font-size:15px; font-weight:800; margin-bottom:10px;">Pekerjaan Latar &amp; Log Query Lambat</h3>
            <table class="data-table" style="margin-bottom:14px;">
                <thead><tr><th>Tipe Job</th><th>Status</th><th>Percobaan</th><th>Hasil</th></tr></thead>
                <tbody>
                    <?php foreach ($jobs as $jb): ?>
                        <tr><td><code><?= e($jb['job_type']) ?></code></td><td><span class="badge <?= status_badge_class($jb['status']) ?>"><?= e(strtoupper($jb['status'])) ?></span></td><td><?= (int) $jb['attempts'] ?></td><td><small><?= e($jb['result_text'] ?? '-') ?></small></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <h4 style="font-size:14px; font-weight:800; margin-bottom:8px;">Pemantauan Query Lambat &amp; Tindak Lanjut (Feature 74)</h4>
            <table class="data-table">
                <thead><tr><th>Durasi</th><th>Query / Halaman</th><th>Tindak Lanjut</th></tr></thead>
                <tbody>
                    <?php foreach ($slows as $sl): ?>
                        <tr>
                            <td><strong><?= e((string) $sl['duration_ms']) ?> ms</strong></td>
                            <td><small><?= e((string) $sl['page']) ?><br><code><?= e(substr((string) $sl['sql_text'], 0, 55)) ?>...</code></small></td>
                            <td>
                                <form method="post" style="display:flex; gap:4px; align-items:center;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="resolve_slow_query"><input type="hidden" name="slow_id" value="<?= (int) $sl['id'] ?>">
                                    <select name="status" class="form-control" style="font-size:11px; padding:2px 4px; width:80px;">
                                        <?php foreach (['open', 'indexed', 'ignored'] as $sqSt): ?>
                                            <option value="<?= $sqSt ?>" <?= $sl['status'] === $sqSt ? 'selected' : '' ?>><?= strtoupper($sqSt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="resolution_notes" class="form-control" value="<?= e((string) ($sl['resolution_notes'] ?? '')) ?>" placeholder="Catatan" style="font-size:11px; padding:2px 6px; width:95px;">
                                    <button class="btn btn-outline btn-sm" style="padding:2px 6px; font-size:11px;">OK</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel data-table-wrap">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
            <h3 style="font-size:15px; font-weight:800;">Webhook Keluar Bertanda Tangan HMAC (Feature 132)</h3>
            <form method="post" style="display:flex; gap:6px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_webhook_sub">
                <input type="url" name="target_url" class="form-control" placeholder="https://example.com/webhook" required style="width:220px;">
                <input type="text" name="secret_key" class="form-control" value="whsec_demo" required style="width:110px;">
                <button class="btn btn-outline btn-sm">+ Langganan Webhook</button>
            </form>
        </div>
        <table class="data-table">
            <thead><tr><th>Event</th><th>Status</th><th>Percobaan</th><th>HTTP</th><th>Error Terakhir</th></tr></thead>
            <tbody>
                <?php foreach ($webhooks as $wh): ?>
                    <tr><td><code><?= e($wh['event_name']) ?></code></td><td><span class="badge <?= status_badge_class($wh['status']) ?>"><?= e(strtoupper($wh['status'])) ?></span></td><td><?= (int) $wh['attempt_count'] ?>/<?= (int) $wh['max_attempts'] ?></td><td><?= e((string) ($wh['http_status'] ?? '-')) ?></td><td><?= e($wh['last_error'] ?? '-') ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
