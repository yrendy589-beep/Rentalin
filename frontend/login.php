<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';

if (current_user()) {
    header('Location: ' . base_url('index.php'));
    exit;
}

$pdo = db();
$error = '';
$infoMsg = '';
$redirect = trim((string) ($_GET['redirect'] ?? $_POST['redirect'] ?? ''));

function complete_user_login(array $user, string $method, string $redirect): never
{
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    csrf_token();
    create_user_session((int) $user['id']);
    $_SESSION['lang'] = $user['preferred_lang'] ?? 'id';
    record_login_attempt((int) $user['id'], $user['email'], true, $method);
    log_activity((int) $user['id'], 'login.php', 'login_success', "Masuk via {$method}");

    set_flash('success', 'Selamat datang kembali, ' . $user['name'] . '!');
    if ($redirect !== '' && !str_contains($redirect, '://')) {
        header('Location: ' . $redirect);
    } elseif ($user['role'] === 'admin' || has_permission('booking.view_branch', $user)) {
        header('Location: ' . base_url('admin/index.php'));
    } else {
        header('Location: ' . base_url('index.php'));
    }
    exit;
}

// 1. Magic Link Redemption (Feature 87)
if (isset($_GET['magic'])) {
    $rawTok = trim((string) $_GET['magic']);
    $hash = hash('sha256', $rawTok);
    $stmt = $pdo->prepare('
        SELECT m.id AS tok_id, u.*
        FROM magic_login_tokens m
        JOIN users u ON u.id = m.user_id
        WHERE m.token_hash = ? AND m.used_at IS NULL AND m.expires_at > NOW() AND u.is_active = 1 AND u.deleted_at IS NULL
        LIMIT 1
    ');
    $stmt->execute([$hash]);
    $row = $stmt->fetch();
    if ($row) {
        $pdo->prepare('UPDATE magic_login_tokens SET used_at = NOW() WHERE id = ?')->execute([$row['tok_id']]);
        complete_user_login($row, 'magic_link', $redirect);
    } else {
        $error = 'Tautan masuk sekali pakai tidak valid atau sudah kedaluwarsa.';
    }
}

// 2. Email Verification Link (Feature 89)
if (isset($_GET['verify_token'])) {
    $hash = hash('sha256', trim((string) $_GET['verify_token']));
    $stmt = $pdo->prepare('
        SELECT v.id, v.user_id FROM email_verification_tokens v
        WHERE v.token_hash = ? AND v.verified_at IS NULL AND v.expires_at > NOW()
        LIMIT 1
    ');
    $stmt->execute([$hash]);
    $ver = $stmt->fetch();
    if ($ver) {
        $pdo->prepare('UPDATE email_verification_tokens SET verified_at = NOW() WHERE id = ?')->execute([$ver['id']]);
        $pdo->prepare("UPDATE users SET account_status = 'active', is_active = 1, email_verified_at = NOW() WHERE id = ?")->execute([$ver['user_id']]);
        $infoMsg = 'Email berhasil diverifikasi! Silakan masuk ke akun Anda.';
    } else {
        $error = 'Token verifikasi email tidak valid atau sudah kedaluwarsa.';
    }
}

// 3. OAuth Provider Entry (Google, Facebook, X - Features 82-86)
$oauthProvider = $_GET['oauth'] ?? '';
$providers = oauth_providers();
$showOauthSim = isset($providers[$oauthProvider]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? 'password_login';

    if ($action === 'password_login') {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM users WHERE (email = ? OR username = ?) AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if ($user) {
            if ($user['account_status'] === 'pending_verification') {
                record_login_attempt((int) $user['id'], $identifier, false, 'password', 'email_unverified');
                $error = 'Akun belum diverifikasi. Silakan cek tautan verifikasi email Anda.';
            } elseif ((int) $user['is_active'] === 0 || $user['account_status'] === 'disabled') {
                record_login_attempt((int) $user['id'], $identifier, false, 'password', 'account_disabled');
                $error = 'Akun Anda dinonaktifkan oleh administrator.';
            } elseif ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
                $mins = max(1, (int) ceil((strtotime($user['locked_until']) - time()) / 60));
                record_login_attempt((int) $user['id'], $identifier, false, 'password', 'account_locked');
                $error = "Akun terkunci sementara karena percobaan gagal berulang. Coba lagi dalam {$mins} menit.";
            } elseif (password_verify($password, $user['password_hash'])) {
                if ((int) $user['two_factor_enabled'] === 1) {
                    $otp = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
                    $pdo->prepare('INSERT INTO two_factor_codes (user_id, code_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))')
                        ->execute([$user['id'], hash('sha256', $otp)]);
                    $pdo->prepare('INSERT INTO email_outbox (recipient_email, subject, body_text) VALUES (?, ?, ?)')
                        ->execute([$user['email'], 'Kode OTP Verifikasi Dua Langkah', "Kode OTP Anda: {$otp} (berlaku 5 menit)."]);
                    $_SESSION['pending_2fa_user_id'] = (int) $user['id'];
                    $_SESSION['pending_2fa_dev_hint'] = env_val('APP_ENV', 'dev') !== 'prod' ? $otp : '';
                } else {
                    complete_user_login($user, 'password', $redirect);
                }
            } else {
                $fails = (int) $user['failed_login_attempts'] + 1;
                if ($fails >= 5) {
                    $pdo->prepare("UPDATE users SET failed_login_attempts = ?, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE), account_status = 'locked' WHERE id = ?")
                        ->execute([$fails, $user['id']]);
                    create_notification((int) $user['id'], 'security', 'Akun Dikunci Sementara', 'Terjadi 5 kali percobaan masuk gagal. Akun dikunci selama 15 menit.', 'login.php');
                    record_login_attempt((int) $user['id'], $identifier, false, 'password', 'locked_5_fails');
                    $error = 'Terlalu banyak percobaan gagal (5x). Akun dikunci sementara selama 15 menit.';
                } else {
                    $pdo->prepare('UPDATE users SET failed_login_attempts = ? WHERE id = ?')->execute([$fails, $user['id']]);
                    record_login_attempt((int) $user['id'], $identifier, false, 'password', 'wrong_password');
                    $error = 'Email/nama pengguna atau kata sandi salah.';
                }
            }
        } else {
            record_login_attempt(null, $identifier, false, 'password', 'unknown_identifier');
            $error = 'Email/nama pengguna atau kata sandi salah.';
        }
    } elseif ($action === 'verify_2fa') {
        $uid = (int) ($_SESSION['pending_2fa_user_id'] ?? 0);
        $otp = trim((string) ($_POST['otp_code'] ?? ''));
        $stmt = $pdo->prepare('
            SELECT id FROM two_factor_codes
            WHERE user_id = ? AND code_hash = ? AND used_at IS NULL AND expires_at > NOW()
            ORDER BY id DESC LIMIT 1
        ');
        $stmt->execute([$uid, hash('sha256', $otp)]);
        $codeId = $stmt->fetchColumn();
        if ($codeId) {
            $pdo->prepare('UPDATE two_factor_codes SET used_at = NOW() WHERE id = ?')->execute([$codeId]);
            unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_dev_hint']);
            $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$uid]);
            $u = $uStmt->fetch();
            if ($u) {
                complete_user_login($u, 'password_2fa', $redirect);
            }
        } else {
            $error = 'Kode OTP salah atau sudah kedaluwarsa.';
        }
    } elseif ($action === 'send_magic_link') {
        $email = trim((string) ($_POST['magic_email'] ?? ''));
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$email]);
        $u = $stmt->fetch();
        if ($u) {
            $tok = bin2hex(random_bytes(24));
            $pdo->prepare('INSERT INTO magic_login_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))')
                ->execute([$u['id'], hash('sha256', $tok)]);
            $link = base_url('login.php?magic=' . $tok);
            $pdo->prepare('INSERT INTO email_outbox (recipient_email, subject, body_text) VALUES (?, ?, ?)')
                ->execute([$u['email'], 'Tautan Masuk Tanpa Kata Sandi', "Klik tautan sekali pakai ini (15 menit): {$link}"]);
            $infoMsg = env_val('APP_ENV', 'dev') !== 'prod'
                ? "Tautan masuk sekali pakai dikirim ke outbox: <a href='{$link}' style='font-weight:700;text-decoration:underline;'>Klik untuk Masuk</a>"
                : 'Jika email terdaftar, tautan masuk sekali pakai telah dikirim ke kotak masuk Anda.';
        } else {
            $infoMsg = 'Jika email terdaftar, tautan masuk sekali pakai telah dikirim ke kotak masuk Anda.';
        }
    } elseif ($action === 'oauth_callback') {
        $prov = $_POST['provider'] ?? '';
        $provEmail = trim((string) ($_POST['oauth_email'] ?? ''));
        $provName = trim((string) ($_POST['oauth_name'] ?? 'Pengguna OAuth'));
        $provUid = hash('sha256', $prov . ':' . strtolower($provEmail));

        if (!isset($providers[$prov]) || !filter_var($provEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Otentikasi penyedia eksternal dibatalkan atau email tidak valid.';
        } else {
            // Check existing external identity
            $extStmt = $pdo->prepare('
                SELECT u.* FROM user_external_identities e
                JOIN users u ON u.id = e.user_id
                WHERE e.provider = ? AND e.provider_user_id = ? AND u.deleted_at IS NULL
                LIMIT 1
            ');
            $extStmt->execute([$prov, $provUid]);
            $linkedUser = $extStmt->fetch();
            if ($linkedUser) {
                complete_user_login($linkedUser, 'oauth_' . $prov, $redirect);
            }

            // Check if local email already registered -> Require ownership verification before merge (Feature 86)!
            $existingStmt = $pdo->prepare('SELECT * FROM users WHERE email = ? AND deleted_at IS NULL LIMIT 1');
            $existingStmt->execute([$provEmail]);
            $existing = $existingStmt->fetch();
            if ($existing) {
                $_SESSION['oauth_merge_pending'] = [
                    'provider' => $prov,
                    'provider_user_id' => $provUid,
                    'provider_email' => $provEmail,
                    'display_name' => $provName,
                    'user_id' => (int) $existing['id'],
                ];
            } else {
                // Create new local account + link external identity
                $uname = strtolower(preg_replace('/[^a-z0-9]/i', '', explode('@', $provEmail)[0])) . random_int(10, 99);
                $randPass = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO users (username, name, email, phone, password_hash, has_password, role, account_status, email_verified_at, is_active, avatar) VALUES (?, ?, ?, '-', ?, 0, 'customer', 'active', NOW(), 1, 'assets/images/avatars/avatar-1.png')")
                    ->execute([$uname, $provName, $provEmail, $randPass]);
                $newUid = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, 1)')->execute([$newUid]);
                $pdo->prepare('INSERT INTO user_external_identities (user_id, provider, provider_user_id, provider_email, display_name) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$newUid, $prov, $provUid, $provEmail, $provName]);
                $pdo->commit();
                $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
                $uStmt->execute([$newUid]);
                complete_user_login($uStmt->fetch(), 'oauth_' . $prov, $redirect);
            }
        }
    } elseif ($action === 'confirm_oauth_merge') {
        $merge = $_SESSION['oauth_merge_pending'] ?? null;
        $verifyPass = (string) ($_POST['merge_password'] ?? '');
        if ($merge) {
            $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$merge['user_id']]);
            $u = $uStmt->fetch();
            if ($u && password_verify($verifyPass, $u['password_hash'])) {
                $pdo->prepare('INSERT IGNORE INTO user_external_identities (user_id, provider, provider_user_id, provider_email, display_name) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$u['id'], $merge['provider'], $merge['provider_user_id'], $merge['provider_email'], $merge['display_name']]);
                unset($_SESSION['oauth_merge_pending']);
                complete_user_login($u, 'oauth_merge_' . $merge['provider'], $redirect);
            } else {
                $error = 'Kata sandi akun lama salah. Penggabungan akun ditolak untuk mencegah pengambilalihan akun.';
            }
        }
    } elseif ($action === 'cancel_special_flow') {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_dev_hint'], $_SESSION['oauth_merge_pending']);
    }
}

$pageTitle = 'Masuk Akun';
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-wrap">
    <div class="auth-card" style="max-width:460px;">
        <h1 style="font-size: 24px; font-weight: 800; margin-bottom: 6px;">Masuk ke DriveX RentAll</h1>
        <p style="color: var(--text-muted); margin-bottom: 18px;">Gunakan email/username, tautan sekali pakai, atau akun sosial.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($infoMsg !== ''): ?>
            <div class="alert alert-info"><?= $infoMsg ?></div>
        <?php endif; ?>

        <?php if (!empty($_SESSION['pending_2fa_user_id'])): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="verify_2fa">
                <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
                <div class="alert alert-info">
                    Verifikasi Dua Langkah aktif. Masukkan 6 digit kode OTP.
                    <?php if (!empty($_SESSION['pending_2fa_dev_hint'])): ?>
                        <br><strong>Kode OTP (Mode Dev): <?= e($_SESSION['pending_2fa_dev_hint']) ?></strong>
                    <?php endif; ?>
                </div>
                <div class="filter-group">
                    <label for="otp_code">Kode OTP 6 Digit</label>
                    <input type="text" name="otp_code" id="otp_code" class="form-control" maxlength="6" required placeholder="123456">
                </div>
                <button type="submit" class="btn btn-gold btn-lg" style="width:100%;">Verifikasi OTP</button>
            </form>
            <form method="post" style="margin-top:8px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="cancel_special_flow">
                <button type="submit" class="btn btn-outline btn-sm" style="width:100%;">Kembali ke Login</button>
            </form>

        <?php elseif (!empty($_SESSION['oauth_merge_pending'])): $mg = $_SESSION['oauth_merge_pending']; ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="confirm_oauth_merge">
                <div class="alert alert-warning">
                    Email <strong><?= e($mg['provider_email']) ?></strong> sudah terdaftar. Untuk keamanan, masukkan kata sandi akun lama untuk menggabungkan akun <?= e(strtoupper($mg['provider'])) ?> ini.
                </div>
                <div class="filter-group">
                    <label for="merge_password">Kata Sandi Akun Lama</label>
                    <input type="password" name="merge_password" id="merge_password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-gold btn-lg" style="width:100%;">Verifikasi &amp; Gabungkan Akun</button>
            </form>
            <form method="post" style="margin-top:8px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="cancel_special_flow">
                <button type="submit" class="btn btn-outline btn-sm" style="width:100%;">Batal</button>
            </form>

        <?php elseif ($showOauthSim): $pInfo = $providers[$oauthProvider]; ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="oauth_callback">
                <input type="hidden" name="provider" value="<?= e($oauthProvider) ?>">
                <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
                <div class="alert alert-info">Otentikasi OAuth 2.0: <strong><?= e($pInfo['label']) ?></strong></div>
                <div class="filter-group">
                    <label>Email Akun <?= e($pInfo['label']) ?></label>
                    <input type="email" name="oauth_email" class="form-control" required value="oauth.demo@<?= e($pInfo['domain']) ?>">
                </div>
                <div class="filter-group">
                    <label>Nama Tampilan</label>
                    <input type="text" name="oauth_name" class="form-control" required value="Pengguna <?= e($pInfo['label']) ?>">
                </div>
                <button type="submit" class="btn btn-gold btn-lg" style="width:100%;">Lanjutkan dengan <?= e($pInfo['label']) ?></button>
                <a href="<?= e(base_url('login.php')) ?>" class="btn btn-outline btn-sm" style="width:100%; margin-top:8px;">Batalkan</a>
            </form>

        <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="password_login">
                <input type="hidden" name="redirect" value="<?= e($redirect) ?>">

                <div class="filter-group">
                    <label for="identifier">Email atau Nama Pengguna</label>
                    <input type="text" name="identifier" id="identifier" class="form-control" required placeholder="nama@email.com atau username">
                </div>

                <div class="filter-group">
                    <label for="password">Kata Sandi</label>
                    <input type="password" name="password" id="password" class="form-control" required placeholder="••••••••">
                </div>

                <div style="text-align:right; margin-bottom:12px;">
                    <a href="<?= e(base_url('forgot-password.php')) ?>" style="font-size:12.5px; color:#D99B0C; font-weight:700;">Lupa Kata Sandi?</a>
                </div>

                <button type="submit" class="btn btn-gold btn-lg" style="width: 100%;">Masuk Sekarang</button>
            </form>

            <div style="margin:16px 0; text-align:center; font-size:12px; color:var(--text-muted);">atau masuk dengan</div>
            <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px;">
                <?php foreach ($providers as $pk => $pv): ?>
                    <a href="<?= e(base_url('login.php?oauth=' . $pk)) ?>" class="btn btn-outline btn-sm" style="justify-content:center; border-color:<?= e($pv['color']) ?>; color:<?= e($pv['color']) ?>;">
                        <?= e($pv['label']) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <details style="margin-top:14px; font-size:13px;">
                <summary style="cursor:pointer; font-weight:700; color:var(--text-muted);">Masuk Tanpa Kata Sandi (Tautan Sekali Pakai)</summary>
                <form method="post" style="margin-top:10px; display:flex; gap:6px;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="send_magic_link">
                    <input type="email" name="magic_email" class="form-control" required placeholder="Masukkan email terdaftar">
                    <button type="submit" class="btn btn-dark btn-sm">Kirim</button>
                </form>
            </details>

            <p style="text-align: center; margin-top: 16px; font-size: 13px;">
                Belum punya akun? <a href="<?= e(base_url('register.php')) ?>" style="color: #D99B0C; font-weight: 700;">Daftar Gratis</a>
            </p>

            <div class="demo-box">
                <strong>Akun Demo Siap Pakai:</strong><br>
                <div style="display:flex; gap:8px; margin-top:8px; flex-wrap:wrap;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="fillDemo('budi@gmail.com','user123')">Customer (budi@gmail.com)</button>
                    <button type="button" class="btn btn-dark btn-sm" onclick="fillDemo('admin@drivexrent.id','admin123')">Admin (admin@drivexrent.id)</button>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function fillDemo(id, pass) {
    document.getElementById('identifier').value = id;
    document.getElementById('password').value = pass;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
