<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$adminUser = require_permission('rbac.manage');
$pdo = db();
$uid = (int) $adminUser['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $act = $_POST['action'] ?? '';
    if ($act === 'toggle_account') {
        $tid = (int) ($_POST['target_user_id'] ?? 0);
        $newState = (int) ($_POST['new_active'] ?? 1);
        $reason = trim((string) ($_POST['reason'] ?? 'Keputusan admin'));
        $uStmt = $pdo->prepare('SELECT account_status FROM users WHERE id = ?');
        $uStmt->execute([$tid]);
        $oldStatus = (string) $uStmt->fetchColumn();
        $newStatus = $newState ? 'active' : 'disabled';

        $pdo->prepare('UPDATE users SET is_active = ?, account_status = ?, failed_login_attempts = 0, locked_until = NULL WHERE id = ?')
            ->execute([$newState, $newStatus, $tid]);
        $pdo->prepare('INSERT INTO account_status_logs (target_user_id, actor_user_id, old_status, new_status, reason) VALUES (?, ?, ?, ?, ?)')
            ->execute([$tid, $uid, $oldStatus, $newStatus, $reason]);
        set_flash('success', "Status akun #{$tid} diubah ke {$newStatus} dengan alasan tercatat.");
    } elseif ($act === 'request_role_change') {
        $tid = (int) ($_POST['target_user_id'] ?? 0);
        $rid = (int) ($_POST['role_id'] ?? 1);
        $atype = in_array($_POST['action_type'] ?? '', ['grant', 'revoke', 'grant_temp'], true) ? $_POST['action_type'] : 'grant';
        $exp = !empty($_POST['expires_days']) ? date('Y-m-d H:i:s', strtotime('+' . (int) $_POST['expires_days'] . ' days')) : null;
        $reason = trim((string) ($_POST['reason'] ?? 'Penugasan peran'));
        $pdo->prepare('INSERT INTO role_change_requests (target_user_id, role_id, action_type, expires_at, reason, requested_by) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$tid, $rid, $atype, $exp, $reason, $uid]);
        set_flash('info', 'Permintaan perubahan peran diajukan (memerlukan persetujuan admin lain / Dual Control).');
    } elseif ($act === 'decide_role_request') {
        $reqId = (int) ($_POST['request_id'] ?? 0);
        $dec = ($_POST['decision'] ?? 'approved') === 'rejected' ? 'rejected' : 'approved';
        try {
            $pdo->prepare('UPDATE role_change_requests SET status = ?, approved_by = ?, decided_at = NOW() WHERE id = ? AND status = "pending"')
                ->execute([$dec, $uid, $reqId]);
            if ($dec === 'approved') {
                $rStmt = $pdo->prepare('SELECT * FROM role_change_requests WHERE id = ?');
                $rStmt->execute([$reqId]);
                $rq = $rStmt->fetch();
                if ($rq) {
                    if ($rq['action_type'] === 'revoke') {
                        $pdo->prepare('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?')->execute([$rq['target_user_id'], $rq['role_id']]);
                    } else {
                        $pdo->prepare('INSERT INTO user_roles (user_id, role_id, assigned_by, expires_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE expires_at = VALUES(expires_at)')
                            ->execute([$rq['target_user_id'], $rq['role_id'], $uid, $rq['expires_at']]);
                    }
                    create_notification((int) $rq['target_user_id'], 'security', 'Perubahan Hak Akses', 'Hak akses peran Anda baru saja diperbarui oleh pengelola.', 'profile.php');
                }
            }
            set_flash('success', "Permintaan perubahan hak akses {$dec}.");
        } catch (PDOException $e) {
            set_flash('error', 'Pemisahan Tugas: ' . $e->getMessage());
        }
    } elseif ($act === 'access_review') {
        $tid = (int) ($_POST['target_user_id'] ?? 0);
        $rid = (int) ($_POST['role_id'] ?? 1);
        $dec = ($_POST['decision'] ?? 'retain') === 'revoke' ? 'revoke' : 'retain';
        $notes = trim((string) ($_POST['notes'] ?? 'Tinjauan berkala'));
        $pdo->prepare('INSERT INTO access_reviews (target_user_id, role_id, reviewer_id, decision, notes) VALUES (?, ?, ?, ?, ?)')
            ->execute([$tid, $rid, $uid, $dec, $notes]);
        if ($dec === 'revoke') {
            $pdo->prepare('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?')->execute([$tid, $rid]);
        }
        set_flash('success', "Tinjauan akses ({$dec}) dicatat.");
    } elseif ($act === 'anonymize_user') {
        $tid = (int) ($_POST['target_user_id'] ?? 0);
        if ($tid === $uid) {
            set_flash('error', 'Tidak dapat menganonimkan akun Anda sendiri saat sedang masuk.');
        } else {
            $call = $pdo->prepare('CALL sp_anonymize_user(?, ?, @sc, @msg)');
            $call->execute([$tid, $uid]);
            $call->closeCursor();
            $res = $pdo->query('SELECT @msg AS msg')->fetch();
            set_flash('info', (string) $res['msg']);
        }
    }
    header('Location: ' . base_url('admin/rbac.php'));
    exit;
}

$pageTitle = 'RBAC, Hak Akses & Pengguna';
require_once __DIR__ . '/_header.php';

$users = $pdo->query('SELECT u.*, o.name AS org_name FROM users u LEFT JOIN organizations o ON o.id = u.organization_id ORDER BY u.id ASC')->fetchAll();
$roles = $pdo->query('SELECT r.*, p.name AS parent_name FROM roles r LEFT JOIN roles p ON p.id = r.parent_role_id ORDER BY r.id ASC')->fetchAll();
$userRoles = $pdo->query('SELECT ur.*, u.name AS user_name, u.last_login_at, r.name AS role_name FROM user_roles ur JOIN users u ON u.id = ur.user_id JOIN roles r ON r.id = ur.role_id ORDER BY ur.id DESC')->fetchAll();
$roleRequests = $pdo->query('SELECT rcr.*, tu.name AS target_name, req.name AS req_name, r.name AS role_name FROM role_change_requests rcr JOIN users tu ON tu.id = rcr.target_user_id JOIN users req ON req.id = rcr.requested_by JOIN roles r ON r.id = rcr.role_id ORDER BY rcr.id DESC LIMIT 15')->fetchAll();
$delReqs = $pdo->query('SELECT pdr.*, u.name, u.email FROM privacy_deletion_requests pdr JOIN users u ON u.id = pdr.user_id ORDER BY pdr.id DESC')->fetchAll();
?>

<div class="container" style="padding: 28px 0 60px; display:grid; gap:22px;">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Hierarki Peran &amp; Pewarisan Hak (Features 13, 17)</h3>
            <table class="data-table">
                <thead><tr><th>Peran</th><th>Mewarisi Dari</th><th>Deskripsi</th></tr></thead>
                <tbody>
                    <?php foreach ($roles as $rl): ?>
                        <tr>
                            <td><strong><?= e($rl['name']) ?></strong> (<code><?= e($rl['code']) ?></code>)</td>
                            <td><?= e($rl['parent_name'] ?? '-') ?></td>
                            <td><small><?= e($rl['description']) ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Ajukan Perubahan Hak / Hak Sementara (Features 21, 22)</h3>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="request_role_change">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <div class="filter-group"><label>Pengguna</label><select name="target_user_id" class="form-control"><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="filter-group"><label>Peran</label><select name="role_id" class="form-control"><?php foreach ($roles as $rl): ?><option value="<?= (int) $rl['id'] ?>"><?= e($rl['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="filter-group"><label>Aksi</label><select name="action_type" class="form-control"><option value="grant">Berikan Permanen</option><option value="grant_temp">Berikan Sementara</option><option value="revoke">Cabut Peran</option></select></div>
                    <div class="filter-group"><label>Durasi Sementara (Hari)</label><input type="number" name="expires_days" class="form-control" placeholder="Kosongkan jika permanen" min="1"></div>
                </div>
                <div class="filter-group"><label>Alasan Perubahan</label><input type="text" name="reason" class="form-control" required placeholder="Misal: penugasan operator akhir pekan"></div>
                <button class="btn btn-gold btn-sm">Ajukan (Menunggu Persetujuan Kedua)</button>
            </form>
        </div>
    </div>

    <div class="panel data-table-wrap">
        <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Persetujuan Perubahan Hak Akses (Dual Control / Pemisahan Tugas)</h3>
        <table class="data-table">
            <thead><tr><th>Pengguna</th><th>Peran</th><th>Tipe</th><th>Pengaju</th><th>Alasan</th><th>Status / Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($roleRequests as $rq): ?>
                    <tr>
                        <td><?= e($rq['target_name']) ?></td>
                        <td><?= e($rq['role_name']) ?></td>
                        <td><?= e($rq['action_type']) ?> <?= $rq['expires_at'] ? '<small>(' . e($rq['expires_at']) . ')</small>' : '' ?></td>
                        <td><?= e($rq['req_name']) ?></td>
                        <td><?= e($rq['reason']) ?></td>
                        <td>
                            <?php if ($rq['status'] === 'pending'): ?>
                                <form method="post" style="display:inline-flex; gap:4px;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="decide_role_request"><input type="hidden" name="request_id" value="<?= (int) $rq['id'] ?>">
                                    <button name="decision" value="approved" class="btn btn-gold btn-sm">Setujui</button>
                                    <button name="decision" value="rejected" class="btn btn-danger btn-sm">Tolak</button>
                                </form>
                            <?php else: ?>
                                <span class="badge <?= status_badge_class($rq['status']) ?>"><?= e(strtoupper($rq['status'])) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="panel data-table-wrap">
        <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Tinjauan Hak Akses Berkala (Feature 91)</h3>
        <table class="data-table">
            <thead><tr><th>Pengguna</th><th>Peran</th><th>Masuk Terakhir</th><th>Kedaluwarsa</th><th>Keputusan Tinjauan</th></tr></thead>
            <tbody>
                <?php foreach ($userRoles as $ur): ?>
                    <tr>
                        <td><strong><?= e($ur['user_name']) ?></strong></td>
                        <td><span class="badge badge-info"><?= e($ur['role_name']) ?></span></td>
                        <td><?= e($ur['last_login_at'] ?? 'Belum pernah') ?></td>
                        <td><?= e($ur['expires_at'] ?? 'Permanen') ?></td>
                        <td>
                            <form method="post" style="display:flex; gap:6px;">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="access_review"><input type="hidden" name="target_user_id" value="<?= (int) $ur['user_id'] ?>"><input type="hidden" name="role_id" value="<?= (int) $ur['role_id'] ?>">
                                <input type="text" name="notes" class="form-control" value="Tinjauan Q4" style="width:130px; font-size:12px;">
                                <button name="decision" value="retain" class="btn btn-outline btn-sm">Pertahankan</button>
                                <button name="decision" value="revoke" class="btn btn-danger btn-sm">Cabut</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="panel data-table-wrap">
        <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Daftar Pengguna, Status Akun &amp; Anonimisasi Data Pribadi (Features 11, 113)</h3>
        <table class="data-table">
            <thead><tr><th>Pengguna</th><th>Organisasi</th><th>Status</th><th>Nonaktifkan / Aktifkan (Alasan)</th><th>Anonimisasi</th></tr></thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><strong><?= e($u['name']) ?></strong> (<code><?= e($u['username'] ?? '-') ?></code>)<br><small><?= e($u['email']) ?></small></td>
                        <td><?= e($u['org_name'] ?? '-') ?></td>
                        <td><span class="badge <?= status_badge_class($u['account_status']) ?>"><?= e(strtoupper($u['account_status'])) ?></span></td>
                        <td>
                            <form method="post" style="display:flex; gap:4px;">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="toggle_account"><input type="hidden" name="target_user_id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="new_active" value="<?= (int) $u['is_active'] ? '0' : '1' ?>">
                                <input type="text" name="reason" class="form-control" placeholder="Alasan wajib" style="width:140px; font-size:12px;" required>
                                <button class="btn btn-sm <?= (int) $u['is_active'] ? 'btn-outline' : 'btn-gold' ?>"><?= (int) $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                            </form>
                        </td>
                        <td>
                            <?php if ($u['account_status'] !== 'anonymized' && (int) $u['id'] !== $uid): ?>
                                <form method="post" onsubmit="return confirm('Anonimkan seluruh data pribadi pengguna ini?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="anonymize_user"><input type="hidden" name="target_user_id" value="<?= (int) $u['id'] ?>">
                                    <button class="btn btn-danger btn-sm">Anonimkan</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
