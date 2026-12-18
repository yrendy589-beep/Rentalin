<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';
$user = require_login('profile.php');
$pdo = db();
$uid = (int) $user['id'];
$newApiKeyOnce = null;

// Export Personal Data JSON (Feature 156)
if (isset($_GET['export']) && $_GET['export'] === 'my_data') {
    log_activity($uid, 'profile.php', 'export_personal_data', 'Mengunduh data pribadi JSON');
    $uData = $pdo->prepare('SELECT id, username, name, email, phone, address, ktp_number, sim_number, preferred_lang, created_at FROM users WHERE id = ?');
    $uData->execute([$uid]);
    $bkData = $pdo->prepare('SELECT booking_code, pickup_date, dropoff_date, total_price, status, created_at FROM bookings WHERE user_id = ?');
    $bkData->execute([$uid]);
    $actData = $pdo->prepare('SELECT page, action, details, created_at FROM activity_logs WHERE user_id = ? ORDER BY id DESC LIMIT 50');
    $actData->execute([$uid]);

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="drivex_personal_data_' . $uid . '.json"');
    echo json_encode([
        'exported_at' => gmdate('c'),
        'profile' => $uData->fetch(),
        'bookings' => $bkData->fetchAll(),
        'recent_activities' => $actData->fetchAll(),
    ], JSON_PRETTY_PRINT);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name = trim((string) ($_POST['name'] ?? $user['name']));
        $phone = trim((string) ($_POST['phone'] ?? $user['phone']));
        $address = trim((string) ($_POST['address'] ?? ''));
        $ktp = trim((string) ($_POST['ktp_number'] ?? ''));
        $sim = trim((string) ($_POST['sim_number'] ?? ''));
        if ($ktp !== '' && !preg_match('/^\d{16}$/', $ktp)) {
            set_flash('error', 'NIK KTP harus tepat 16 digit angka.');
        } else {
            $encKtp = $ktp !== '' ? encrypt_pii($ktp) : $user['ktp_encrypted'];
            $encSim = $sim !== '' ? encrypt_pii($sim) : $user['sim_encrypted'];
            $ver = (int) env_val('APP_ENC_ACTIVE_VERSION', '1');
            $pdo->prepare('UPDATE users SET name = ?, phone = ?, address = ?, ktp_number = ?, sim_number = ?, ktp_encrypted = ?, sim_encrypted = ?, encryption_key_version = ? WHERE id = ?')
                ->execute([$name, $phone, $address, $ktp ?: null, $sim ?: null, $encKtp, $encSim, $ver, $uid]);
            log_activity($uid, 'profile.php', 'update_profile', 'Memperbarui profil & data terenkripsi');
            set_flash('success', 'Profil berhasil diperbarui.');
        }
    } elseif ($action === 'change_password') {
        $old = (string) ($_POST['old_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $uRow = $pdo->prepare('SELECT password_hash, has_password FROM users WHERE id = ?');
        $uRow->execute([$uid]);
        $uPass = $uRow->fetch();
        $hash = (string) ($uPass['password_hash'] ?? '');
        $hasPass = (int) ($uPass['has_password'] ?? 1) === 1;
        $pwErr = validate_password_policy($new);
        if ($hasPass && !password_verify($old, $hash)) {
            set_flash('error', 'Kata sandi lama salah.');
        } elseif ($pwErr !== null) {
            set_flash('error', $pwErr);
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, has_password = 1 WHERE id = ?')->execute([password_hash($new, PASSWORD_BCRYPT), $uid]);
            create_notification($uid, 'security', 'Kata Sandi Diubah', 'Kata sandi akun Anda berhasil diubah.', 'profile.php');
            log_activity($uid, 'profile.php', 'change_password', 'Mengubah kata sandi');
            set_flash('success', 'Kata sandi berhasil diperbarui.');
        }
    } elseif ($action === 'toggle_2fa') {
        $enable = isset($_POST['two_factor_enabled']) ? 1 : 0;
        $pdo->prepare('UPDATE users SET two_factor_enabled = ? WHERE id = ?')->execute([$enable, $uid]);
        set_flash('success', $enable ? 'Verifikasi Dua Langkah (2FA) diaktifkan.' : 'Verifikasi Dua Langkah (2FA) dinonaktifkan.');
    } elseif ($action === 'trust_session') {
        $sid = (int) ($_POST['session_id'] ?? 0);
        $pdo->prepare('UPDATE user_sessions SET is_trusted = 1 WHERE id = ? AND user_id = ?')->execute([$sid, $uid]);
        set_flash('success', 'Perangkat ditandai sebagai tepercaya.');
    } elseif ($action === 'revoke_session') {
        $sid = (int) ($_POST['session_id'] ?? 0);
        $pdo->prepare('UPDATE user_sessions SET revoked_at = NOW() WHERE id = ? AND user_id = ?')->execute([$sid, $uid]);
        set_flash('info', 'Sesi perangkat tersebut dicabut.');
    } elseif ($action === 'logout_all_devices') {
        revoke_all_user_sessions($uid);
        session_destroy();
        header('Location: ' . base_url('login.php'));
        exit;
    } elseif ($action === 'unlink_oauth') {
        $extId = (int) ($_POST['ext_id'] ?? 0);
        $cntExt = $pdo->prepare('SELECT COUNT(*) FROM user_external_identities WHERE user_id = ?');
        $cntExt->execute([$uid]);
        $extCount = (int) $cntExt->fetchColumn();
        $hasPassword = (int) ($user['has_password'] ?? 1) === 1;
        if ($extCount <= 1 && !$hasPassword) {
            set_flash('error', 'Pelepasan ditolak: Anda belum memiliki kata sandi lokal, sehingga akun sosial ini satu-satunya cara masuk Anda. Atur kata sandi terlebih dahulu.');
        } else {
            $pdo->prepare('DELETE FROM user_external_identities WHERE id = ? AND user_id = ?')->execute([$extId, $uid]);
            log_activity($uid, 'profile.php', 'unlink_oauth', "Melepas identitas sosial #{$extId}");
            set_flash('info', 'Akun sosial berhasil dilepas.');
        }
    } elseif ($action === 'link_oauth_demo') {
        $prov = in_array($_POST['provider'] ?? '', ['google', 'facebook', 'x'], true) ? $_POST['provider'] : 'google';
        $pUid = hash('sha256', $prov . ':' . $user['email']);
        $pdo->prepare('INSERT IGNORE INTO user_external_identities (user_id, provider, provider_user_id, provider_email, display_name) VALUES (?, ?, ?, ?, ?)')
            ->execute([$uid, $prov, $pUid, $user['email'], $user['name']]);
        log_activity($uid, 'profile.php', 'link_oauth', "Menautkan akun {$prov}");
        set_flash('success', 'Akun ' . strtoupper($prov) . ' berhasil ditautkan.');
    } elseif ($action === 'create_api_key') {
        $kName = trim((string) ($_POST['key_name'] ?? 'API Client'));
        $rawKey = 'drx_' . bin2hex(random_bytes(20));
        $prefix = substr($rawKey, 0, 10);
        $pdo->prepare('INSERT INTO api_keys (user_id, name, key_prefix, key_hash) VALUES (?, ?, ?, ?)')
            ->execute([$uid, $kName, $prefix, hash('sha256', $rawKey)]);
        $newApiKeyOnce = $rawKey;
        log_activity($uid, 'profile.php', 'create_api_key', "Membuat API Key {$prefix}...");
    } elseif ($action === 'revoke_api_key') {
        $kid = (int) ($_POST['key_id'] ?? 0);
        $pdo->prepare('UPDATE api_keys SET revoked_at = NOW() WHERE id = ? AND user_id = ?')->execute([$kid, $uid]);
        set_flash('info', 'Kunci API dicabut dan langsung tidak berlaku.');
    } elseif ($action === 'save_notif_prefs') {
        foreach (['security', 'booking', 'promo', 'system', 'mention'] as $nt) {
            $en = isset($_POST['pref_' . $nt]) ? 1 : 0;
            $pdo->prepare('INSERT INTO notification_preferences (user_id, notif_type, is_enabled) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled)')
                ->execute([$uid, $nt, $en]);
        }
        set_flash('success', 'Preferensi notifikasi disimpan.');
    } elseif ($action === 'request_deletion') {
        $reason = trim((string) ($_POST['delete_reason'] ?? 'Permintaan privasi pengguna'));
        $pdo->prepare('INSERT INTO privacy_deletion_requests (user_id, reason, due_date) VALUES (?, ?, DATE_ADD(CURDATE(), INTERVAL 14 DAY))')
            ->execute([$uid, $reason]);
        log_activity($uid, 'profile.php', 'request_deletion', $reason);
        set_flash('info', 'Permintaan penghapusan/anonimisasi data dicatat dengan tenggat 14 hari.');
    }
    if ($newApiKeyOnce === null) {
        header('Location: ' . base_url('profile.php'));
        exit;
    }
}

$sessions = $pdo->prepare('SELECT * FROM user_sessions WHERE user_id = ? AND revoked_at IS NULL ORDER BY last_activity_at DESC');
$sessions->execute([$uid]);
$sessions = $sessions->fetchAll();

$logins = $pdo->prepare('SELECT * FROM login_history WHERE user_id = ? ORDER BY id DESC LIMIT 10');
$logins->execute([$uid]);
$logins = $logins->fetchAll();

$extIds = $pdo->prepare('SELECT * FROM user_external_identities WHERE user_id = ?');
$extIds->execute([$uid]);
$extIds = $extIds->fetchAll();

$apiKeys = $pdo->prepare('SELECT * FROM api_keys WHERE user_id = ? ORDER BY id DESC');
$apiKeys->execute([$uid]);
$apiKeys = $apiKeys->fetchAll();

$activities = $pdo->prepare('SELECT * FROM activity_logs WHERE user_id = ? ORDER BY id DESC LIMIT 12');
$activities->execute([$uid]);
$activities = $activities->fetchAll();

$roles = get_user_roles($uid);
$perms = get_user_permissions($uid);

$prefsRaw = $pdo->prepare('SELECT notif_type, is_enabled FROM notification_preferences WHERE user_id = ?');
$prefsRaw->execute([$uid]);
$prefs = [];
foreach ($prefsRaw->fetchAll() as $pr) {
    $prefs[$pr['notif_type']] = (int) $pr['is_enabled'];
}

$pageTitle = 'Profil & Keamanan Akun';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-banner">
    <div class="container" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <div>
            <h1>Profil &amp; Keamanan Akun</h1>
            <p>Kelola identitas terenkripsi, 2FA, perangkat tepercaya, akun sosial, API key &amp; privasi.</p>
        </div>
        <div style="display:flex; gap:8px;">
            <a href="<?= e(base_url('profile.php?export=my_data')) ?>" class="btn btn-outline btn-sm">📥 Unduh Data Saya (JSON)</a>
        </div>
    </div>
</div>

<div class="container" style="padding:28px 0 60px; display:grid; gap:22px;">
    <?php if ($newApiKeyOnce !== null): ?>
        <div class="alert alert-success">
            <strong>Kunci API Baru Dibuat (tampil sekali saja):</strong><br>
            <code style="font-size:14px; font-weight:800;"><?= e($newApiKeyOnce) ?></code>
        </div>
    <?php endif; ?>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:12px;">Data Diri &amp; Identitas Terenkripsi</h3>
            <p style="font-size:12.5px; color:var(--text-muted); margin-bottom:12px;">
                Peran Aktif:
                <?php foreach ($roles as $r): ?>
                    <span class="badge badge-info"><?= e($r['name']) ?></span>
                <?php endforeach; ?>
                <br>NIK Tersamarkan: <strong><?= e(mask_ktp($user['ktp_number'])) ?></strong> (AES-256 Key v<?= (int) ($user['encryption_key_version'] ?? 1) ?>)
            </p>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_profile">
                <div class="filter-group"><label>Nama Lengkap</label><input type="text" name="name" class="form-control" value="<?= e($user['name']) ?>" required></div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <div class="filter-group"><label>No. HP</label><input type="text" name="phone" class="form-control" value="<?= e($user['phone']) ?>"></div>
                    <div class="filter-group"><label>NIK KTP (16 digit)</label><input type="text" name="ktp_number" class="form-control" maxlength="16" value="<?= e($user['ktp_number'] ?? '') ?>"></div>
                </div>
                <div class="filter-group"><label>No. SIM</label><input type="text" name="sim_number" class="form-control" value="<?= e($user['sim_number'] ?? '') ?>"></div>
                <div class="filter-group"><label>Alamat</label><input type="text" name="address" class="form-control" value="<?= e($user['address'] ?? '') ?>"></div>
                <button type="submit" class="btn btn-gold btn-sm">Simpan Profil</button>
            </form>
        </div>

        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:12px;">Kata Sandi &amp; Verifikasi 2 Langkah (2FA)</h3>
            <form method="post" style="margin-bottom:18px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="change_password">
                <?php if ((int) ($user['has_password'] ?? 1) === 1): ?>
                    <div class="filter-group"><label>Kata Sandi Lama</label><input type="password" name="old_password" class="form-control" required></div>
                <?php else: ?>
                    <div class="alert alert-info" style="font-size:12px;">Anda masuk via akun sosial. Atur kata sandi lokal agar tetap bisa masuk jika akun sosial dilepas.</div>
                <?php endif; ?>
                <div class="filter-group"><label>Kata Sandi Baru (min. 8 char, huruf besar/kecil &amp; angka)</label><input type="password" name="new_password" class="form-control" minlength="8" required></div>
                <button type="submit" class="btn btn-dark btn-sm"><?= (int) ($user['has_password'] ?? 1) === 1 ? 'Ganti Kata Sandi' : 'Atur Kata Sandi' ?></button>
            </form>

            <form method="post" style="padding-top:14px; border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="toggle_2fa">
                <label style="display:flex; gap:8px; align-items:center; margin:0; font-weight:700;">
                    <input type="checkbox" name="two_factor_enabled" value="1" <?= (int) $user['two_factor_enabled'] === 1 ? 'checked' : '' ?>>
                    Aktifkan 2FA OTP saat masuk
                </label>
                <button type="submit" class="btn btn-outline btn-sm">Simpan 2FA</button>
            </form>

            <div style="margin-top:18px; padding-top:14px; border-top:1px solid var(--border);">
                <h4 style="font-size:14px; font-weight:800; margin-bottom:8px;">Akun Sosial Tertaut (Google / Facebook / X)</h4>
                <?php foreach ($extIds as $ex): ?>
                    <div style="display:flex; justify-content:space-between; align-items:center; padding:6px 0; font-size:13px;">
                        <span><strong><?= e(strtoupper($ex['provider'])) ?></strong> · <?= e($ex['provider_email']) ?></span>
                        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="unlink_oauth"><input type="hidden" name="ext_id" value="<?= (int) $ex['id'] ?>"><button type="submit" class="btn btn-outline btn-sm">Lepas</button></form>
                    </div>
                <?php endforeach; ?>
                <form method="post" style="display:flex; gap:6px; margin-top:8px;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="link_oauth_demo">
                    <select name="provider" class="form-control" style="max-width:160px;">
                        <option value="google">Google</option><option value="facebook">Facebook</option><option value="x">X (Twitter)</option>
                    </select>
                    <button type="submit" class="btn btn-outline btn-sm">+ Tautkan Akun</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Active Sessions & Trusted Devices -->
    <div class="panel data-table-wrap" id="sesi">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; flex-wrap:wrap; gap:8px;">
            <h3 style="font-size:16px; font-weight:800;">Sesi Aktif &amp; Perangkat Tepercaya (<?= count($sessions) ?>)</h3>
            <form method="post" onsubmit="return confirm('Akhiri semua sesi di seluruh perangkat?');">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="logout_all_devices">
                <button type="submit" class="btn btn-danger btn-sm">Keluar dari Semua Perangkat</button>
            </form>
        </div>
        <table class="data-table">
            <thead><tr><th>Perangkat</th><th>IP</th><th>Status</th><th>Aktivitas Terakhir</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($sessions as $s): ?>
                    <tr>
                        <td><strong><?= e($s['device_name']) ?></strong></td>
                        <td><?= e($s['ip_address']) ?></td>
                        <td><?= (int) $s['is_trusted'] ? '<span class="badge badge-success">Tepercaya</span>' : '<span class="badge badge-warning">Baru</span>' ?></td>
                        <td><?= e($s['last_activity_at']) ?></td>
                        <td style="display:flex; gap:6px;">
                            <?php if (!(int) $s['is_trusted']): ?>
                                <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="trust_session"><input type="hidden" name="session_id" value="<?= (int) $s['id'] ?>"><button class="btn btn-outline btn-sm">Tandai Tepercaya</button></form>
                            <?php endif; ?>
                            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="revoke_session"><input type="hidden" name="session_id" value="<?= (int) $s['id'] ?>"><button class="btn btn-outline btn-sm">Cabut</button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <!-- API Keys (Feature 130) -->
        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Kunci API Pribadi (REST API v1/v2)</h3>
            <form method="post" style="display:flex; gap:8px; margin-bottom:12px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create_api_key">
                <input type="text" name="key_name" class="form-control" placeholder="Nama aplikasi klien" required>
                <button type="submit" class="btn btn-gold btn-sm">Buat Kunci</button>
            </form>
            <table class="data-table">
                <thead><tr><th>Nama</th><th>Prefix</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($apiKeys as $ak): ?>
                        <tr>
                            <td><?= e($ak['name']) ?></td>
                            <td><code><?= e($ak['key_prefix']) ?>...</code></td>
                            <td><?= $ak['revoked_at'] ? '<span class="badge badge-danger">Dicabut</span>' : '<span class="badge badge-success">Aktif</span>' ?></td>
                            <td>
                                <?php if (!$ak['revoked_at']): ?>
                                    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="revoke_api_key"><input type="hidden" name="key_id" value="<?= (int) $ak['id'] ?>"><button class="btn btn-outline btn-sm">Cabut</button></form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Notification Preferences & Privacy Deletion -->
        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Preferensi Notifikasi &amp; Hak Privasi</h3>
            <form method="post" style="margin-bottom:16px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_notif_prefs">
                <div style="display:flex; flex-wrap:wrap; gap:12px; margin-bottom:10px;">
                    <?php foreach (['security' => 'Keamanan', 'booking' => 'Booking', 'promo' => 'Promo', 'mention' => 'Penyebutan (@)', 'system' => 'Sistem'] as $nt => $lbl): ?>
                        <label style="display:flex; gap:6px; align-items:center; font-size:13px;">
                            <input type="checkbox" name="pref_<?= $nt ?>" value="1" <?= ($prefs[$nt] ?? 1) === 1 ? 'checked' : '' ?>> <?= $lbl ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-dark btn-sm">Simpan Preferensi</button>
            </form>
            <form method="post" style="padding-top:12px; border-top:1px solid var(--border);" onsubmit="return confirm('Ajukan penghapusan/anonimisasi data pribadi?');">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="request_deletion">
                <label style="font-size:13px; font-weight:700;">Hak Hapus Data Pribadi (GDPR/UU PDP)</label>
                <div style="display:flex; gap:8px; margin-top:6px;">
                    <input type="text" name="delete_reason" class="form-control" placeholder="Alasan permintaan penghapusan data" required>
                    <button type="submit" class="btn btn-danger btn-sm">Ajukan Hapus</button>
                </div>
            </form>
        </div>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel data-table-wrap">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Riwayat Masuk Terakhir</h3>
            <table class="data-table">
                <thead><tr><th>Waktu</th><th>Perangkat / IP</th><th>Metode</th><th>Hasil</th></tr></thead>
                <tbody>
                    <?php foreach ($logins as $lg): ?>
                        <tr>
                            <td><?= e($lg['created_at']) ?></td>
                            <td><?= e($lg['device_label']) ?> · <?= e($lg['ip_address']) ?></td>
                            <td><?= e($lg['login_method']) ?></td>
                            <td><?= (int) $lg['success'] ? '<span class="badge badge-success">Berhasil</span>' : '<span class="badge badge-danger">' . e($lg['failure_reason'] ?? 'Gagal') . '</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="panel data-table-wrap">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Aktivitas Terbaru Saya</h3>
            <table class="data-table">
                <thead><tr><th>Waktu</th><th>Halaman</th><th>Aksi</th><th>Rincian</th></tr></thead>
                <tbody>
                    <?php foreach ($activities as $ac): ?>
                        <tr>
                            <td><?= e($ac['created_at']) ?></td>
                            <td><?= e($ac['page']) ?></td>
                            <td><code><?= e($ac['action']) ?></code></td>
                            <td><?= e($ac['details']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
