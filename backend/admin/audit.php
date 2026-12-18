<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$adminUser = require_permission('audit.view');
$pdo = db();
$uid = (int) $adminUser['id'];
$chainReport = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $act = $_POST['action'] ?? '';
    if ($act === 'verify_hash_chain') {
        $rows = $pdo->query('SELECT * FROM audit_logs ORDER BY id ASC')->fetchAll();
        $lastArchHash = $pdo->query('SELECT row_hash FROM audit_logs_archive ORDER BY id DESC LIMIT 1')->fetchColumn();
        $expectedPrev = $lastArchHash !== false ? (string) $lastArchHash : str_repeat('0', 64);
        $broken = [];
        foreach ($rows as $r) {
            if ($r['prev_hash'] !== $expectedPrev) {
                $broken[] = "Baris ID #{$r['id']}: prev_hash tidak cocok.";
            }
            $payload = $r['action'] === 'INSERT'
                ? "{$r['prev_hash']}|{$r['table_name']}|{$r['record_id']}|INSERT|{$r['new_values']}"
                : ($r['action'] === 'DELETE'
                    ? "{$r['prev_hash']}|{$r['table_name']}|{$r['record_id']}|DELETE|{$r['old_values']}"
                    : "{$r['prev_hash']}|{$r['table_name']}|{$r['record_id']}|UPDATE|{$r['old_values']}|{$r['new_values']}");
            if (hash('sha256', $payload) !== $r['row_hash']) {
                $broken[] = "Baris ID #{$r['id']}: row_hash rusak / termodifikasi.";
            }
            $expectedPrev = $r['row_hash'];
        }
        $chainReport = ['total' => count($rows), 'valid' => empty($broken), 'broken' => $broken];
    } elseif ($act === 'archive_logs') {
        $days = max(1, (int) ($_POST['retention_days'] ?? 90));
        $call = $pdo->prepare('CALL sp_archive_old_logs(?, @arch_cnt)');
        $call->execute([$days]);
        $call->closeCursor();
        $cnt = (int) $pdo->query('SELECT @arch_cnt')->fetchColumn();
        set_flash('info', "Pengarsipan log selesai: {$cnt} baris lebih lama dari {$days} hari dipindahkan ke arsip.");
        header('Location: ' . base_url('admin/audit.php'));
        exit;
    } elseif ($act === 'resolve_alert') {
        $aid = (int) ($_POST['alert_id'] ?? 0);
        $pdo->prepare('UPDATE security_alerts SET is_resolved = 1, resolved_by = ? WHERE id = ?')->execute([$uid, $aid]);
        set_flash('success', 'Peringatan keamanan ditandai selesai.');
        header('Location: ' . base_url('admin/audit.php'));
        exit;
    }
}

$pageTitle = 'Audit, Log & Keutuhan Hash';
require_once __DIR__ . '/_header.php';

$fTable = trim((string) ($_GET['table'] ?? ''));
$fUser = (int) ($_GET['user_id'] ?? 0);
$fFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : '';
$fTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : '';
$where = ['1=1'];
$params = [];
if ($fTable !== '') {
    $where[] = 'a.table_name = ?';
    $params[] = $fTable;
}
if ($fUser > 0) {
    $where[] = 'a.user_id = ?';
    $params[] = $fUser;
}
if ($fFrom !== '') {
    $where[] = 'DATE(a.created_at) >= ?';
    $params[] = $fFrom;
}
if ($fTo !== '') {
    $where[] = 'DATE(a.created_at) <= ?';
    $params[] = $fTo;
}

$aStmt = $pdo->prepare('SELECT a.*, u.name AS actor_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY a.id DESC LIMIT 40');
$aStmt->execute($params);
$audits = $aStmt->fetchAll();
$allUsers = $pdo->query('SELECT id, name FROM users ORDER BY name ASC')->fetchAll();

$activities = $pdo->query('SELECT a.*, u.name AS user_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 20')->fetchAll();
$errors = $pdo->query('SELECT * FROM error_logs ORDER BY id DESC LIMIT 15')->fetchAll();
$alerts = $pdo->query('SELECT * FROM security_alerts ORDER BY is_resolved ASC, id DESC LIMIT 15')->fetchAll();
$archiveCount = (int) $pdo->query('SELECT COUNT(*) FROM audit_logs_archive')->fetchColumn();
?>

<div class="container" style="padding: 28px 0 60px; display:grid; gap:22px;">
    <?php if ($chainReport !== null): ?>
        <div class="alert <?= $chainReport['valid'] ? 'alert-success' : 'alert-error' ?>">
            <?php if ($chainReport['valid']): ?>
                ✅ <strong>Keutuhan Rantai Hash Valid (100%)</strong>: Seluruh <?= $chainReport['total'] ?> baris audit terverifikasi SHA-256 tanpa perubahan atau penghapusan.
            <?php else: ?>
                ⚠️ <strong>Rantai Hash Rusak!</strong> <?= implode(' | ', $chainReport['broken']) ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="panel" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h3 style="font-size:16px; font-weight:800;">Kendali Audit Immutable &amp; Retensi Log</h3>
            <p style="font-size:12.5px; color:var(--text-muted);">Akun aplikasi <code>rentall_app</code> hanya memiliki hak <code>SELECT, INSERT</code>. Arsip tersimpan: <strong><?= $archiveCount ?></strong> baris.</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="verify_hash_chain"><button class="btn btn-gold btn-sm">🔐 Verifikasi Rantai Hash</button></form>
            <form method="post" style="display:flex; gap:6px;"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="archive_logs"><input type="number" name="retention_days" value="90" min="1" class="form-control" style="width:75px;"><button class="btn btn-dark btn-sm">Arsipkan Log (&gt;hari)</button></form>
        </div>
    </div>

    <div class="panel data-table-wrap">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; flex-wrap:wrap; gap:8px;">
            <h3 style="font-size:16px; font-weight:800;">Audit Perubahan Tabel (Trigger Otomatis + Hash Chain)</h3>
            <form method="get" style="display:flex; gap:6px; flex-wrap:wrap;">
                <input type="text" name="table" class="form-control" placeholder="Tabel (mis. bookings)" value="<?= e($fTable) ?>" style="width:150px;">
                <select name="user_id" class="form-control" style="width:160px;">
                    <option value="0">Semua Pelaku</option>
                    <?php foreach ($allUsers as $auUser): ?>
                        <option value="<?= (int) $auUser['id'] ?>" <?= $fUser === (int) $auUser['id'] ? 'selected' : '' ?>><?= e($auUser['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="from" class="form-control" value="<?= e($fFrom) ?>" title="Dari tanggal" style="width:140px;">
                <input type="date" name="to" class="form-control" value="<?= e($fTo) ?>" title="Sampai tanggal" style="width:140px;">
                <button class="btn btn-outline btn-sm">Filter</button>
                <a href="<?= e(base_url('admin/audit.php')) ?>" class="btn btn-outline btn-sm">Reset</a>
            </form>
        </div>
        <table class="data-table">
            <thead><tr><th>ID</th><th>Waktu</th><th>Pelaku</th><th>Tabel / Record</th><th>Aksi</th><th>Nilai Lama &rarr; Baru</th><th>Row Hash</th></tr></thead>
            <tbody>
                <?php foreach ($audits as $au): ?>
                    <tr>
                        <td>#<?= (int) $au['id'] ?></td>
                        <td><?= e($au['created_at']) ?></td>
                        <td><?= e($au['actor_name'] ?? ('ID ' . ($au['user_id'] ?? 'SYSTEM'))) ?></td>
                        <td><code><?= e($au['table_name']) ?></code> #<?= e($au['record_id']) ?></td>
                        <td><span class="badge badge-info"><?= e($au['action']) ?></span></td>
                        <td style="font-size:11.5px;"><code><?= e((string) ($au['old_values'] ?? '-')) ?></code> &rarr; <code><?= e((string) ($au['new_values'] ?? '-')) ?></code></td>
                        <td><code><?= e(substr($au['row_hash'], 0, 12)) ?>...</code></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel data-table-wrap">
            <h3 style="font-size:15px; font-weight:800; margin-bottom:10px;">Deteksi Aktivitas Mencurigakan (Feature 60)</h3>
            <table class="data-table">
                <thead><tr><th>Tipe</th><th>IP</th><th>Deskripsi</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($alerts as $al): ?>
                        <tr>
                            <td><span class="badge badge-danger"><?= e($al['alert_type']) ?></span></td>
                            <td><?= e((string) $al['ip_address']) ?></td>
                            <td><?= e($al['description']) ?></td>
                            <td>
                                <?php if (!(int) $al['is_resolved']): ?>
                                    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="resolve_alert"><input type="hidden" name="alert_id" value="<?= (int) $al['id'] ?>"><button class="btn btn-outline btn-sm">Selesai</button></form>
                                <?php else: ?>
                                    <span class="badge badge-success">Tuntas</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="panel data-table-wrap">
            <h3 style="font-size:15px; font-weight:800; margin-bottom:10px;">Log Kesalahan Aplikasi Terstruktur (Feature 57)</h3>
            <table class="data-table">
                <thead><tr><th>Level</th><th>Pesan</th><th>Lokasi</th><th>Waktu</th></tr></thead>
                <tbody>
                    <?php foreach ($errors as $er): ?>
                        <tr>
                            <td><span class="badge badge-danger"><?= e($er['severity']) ?></span></td>
                            <td><?= e(substr($er['message'], 0, 80)) ?></td>
                            <td><small><?= e(basename((string) $er['file_path'])) ?>:<?= (int) $er['line_no'] ?></small></td>
                            <td><?= e($er['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel data-table-wrap">
        <h3 style="font-size:15px; font-weight:800; margin-bottom:10px;">Log Aktivitas Pengguna Terbaru</h3>
        <table class="data-table">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Halaman</th><th>Aksi</th><th>Rincian</th><th>IP</th></tr></thead>
            <tbody>
                <?php foreach ($activities as $ac): ?>
                    <tr>
                        <td><?= e($ac['created_at']) ?></td>
                        <td><?= e($ac['user_name'] ?? 'Guest') ?></td>
                        <td><?= e($ac['page']) ?></td>
                        <td><code><?= e($ac['action']) ?></code></td>
                        <td><?= e($ac['details']) ?></td>
                        <td><?= e($ac['ip_address']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
