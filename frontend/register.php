<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';

if (current_user()) {
    header('Location: ' . base_url('index.php'));
    exit;
}

$pdo = db();
$error = '';
$info = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $action = $_POST['action'] ?? 'register';
        if ($action === 'resend_verify') {
            $email = trim((string) ($_POST['resend_email'] ?? ''));
            $uStmt = $pdo->prepare("SELECT id, email FROM users WHERE email = ? AND account_status = 'pending_verification' LIMIT 1");
            $uStmt->execute([$email]);
            $u = $uStmt->fetch();
            if ($u) {
                $recent = $pdo->prepare('SELECT COUNT(*) FROM email_verification_tokens WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)');
                $recent->execute([$u['id']]);
                if ((int) $recent->fetchColumn() > 0) {
                    $error = 'Tunggu 2 menit sebelum mengirim ulang tautan verifikasi.';
                } else {
                    $tok = bin2hex(random_bytes(24));
                    $pdo->prepare('INSERT INTO email_verification_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))')
                        ->execute([$u['id'], hash('sha256', $tok)]);
                    $verifyUrl = base_url('login.php?verify_token=' . $tok);
                    $pdo->prepare('INSERT INTO email_outbox (recipient_email, subject, body_text) VALUES (?, ?, ?)')
                        ->execute([$u['email'], 'Verifikasi Email DriveX RentAll', "Klik tautan verifikasi: {$verifyUrl}"]);
                    $info = "Tautan verifikasi dikirim ulang. <a href='{$verifyUrl}' style='font-weight:700;text-decoration:underline;'>Verifikasi Sekarang (Dev)</a>";
                }
            }
        } else {
            $name = trim((string) ($_POST['name'] ?? ''));
            $username = strtolower(trim((string) ($_POST['username'] ?? '')));
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $ktp = trim((string) ($_POST['ktp_number'] ?? ''));
            $address = trim((string) ($_POST['address'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $consent = isset($_POST['privacy_consent']) && $_POST['privacy_consent'] === '1';

            $pwErr = validate_password_policy($password);
            if ($name === '' || !preg_match('/^[a-z0-9_]{4,30}$/', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Mohon isi nama lengkap, username (4-30 huruf/angka/_), dan email yang valid.';
            } elseif ($pwErr !== null) {
                $error = $pwErr;
            } elseif ($ktp !== '' && !preg_match('/^\d{16}$/', $ktp)) {
                $error = 'NIK KTP harus terdiri dari tepat 16 digit angka.';
            } elseif (!$consent) {
                $error = 'Anda wajib menyetujui Kebijakan Privasi untuk mendaftar.';
            } else {
                $check = $pdo->prepare('SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1');
                $check->execute([$email, $username]);
                if ($check->fetch()) {
                    $error = 'Email atau nama pengguna sudah terdaftar.';
                } else {
                    $encKtp = $ktp !== '' ? encrypt_pii($ktp) : null;
                    $keyVer = (int) env_val('APP_ENC_ACTIVE_VERSION', '1');

                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare("
                        INSERT INTO users (username, name, email, phone, password_hash, role, address, ktp_number, ktp_encrypted, encryption_key_version, account_status, is_active, avatar)
                        VALUES (?, ?, ?, ?, ?, 'customer', ?, ?, ?, ?, 'pending_verification', 0, 'assets/images/avatars/avatar-1.png')
                    ");
                    $stmt->execute([
                        $username,
                        $name,
                        $email,
                        $phone,
                        password_hash($password, PASSWORD_BCRYPT),
                        $address,
                        $ktp !== '' ? $ktp : null,
                        $encKtp,
                        $keyVer,
                    ]);
                    $newUserId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, 1)')->execute([$newUserId]);

                    // Record privacy consent (Feature 148)
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $pdo->prepare("INSERT INTO privacy_consents (user_id, policy_version, ip_address) VALUES (?, 'v2.0', ?)")
                        ->execute([$newUserId, $ip]);

                    // Email verification token (Feature 89)
                    $tok = bin2hex(random_bytes(24));
                    $pdo->prepare('INSERT INTO email_verification_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))')
                        ->execute([$newUserId, hash('sha256', $tok)]);
                    $verifyUrl = base_url('login.php?verify_token=' . $tok);
                    $pdo->prepare('INSERT INTO email_outbox (recipient_email, subject, body_text) VALUES (?, ?, ?)')
                        ->execute([$email, 'Verifikasi Pendaftaran Akun DriveX RentAll', "Silakan verifikasi email Anda: {$verifyUrl}"]);
                    $pdo->commit();

                    $info = "Pendaftaran berhasil! Silakan verifikasi email sebelum masuk. " .
                        (env_val('APP_ENV', 'dev') !== 'prod' ? "<a href='{$verifyUrl}' style='font-weight:700;text-decoration:underline;'>Klik Tautan Verifikasi (Mode Dev)</a>" : '');
                }
            }
        }
    }
}

$pageTitle = 'Daftar Akun Baru';
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-wrap">
    <div class="auth-card" style="max-width:500px;">
        <h1 style="font-size: 24px; font-weight: 800; margin-bottom: 6px;">Daftar Akun Baru</h1>
        <p style="color: var(--text-muted); margin-bottom: 20px;">Sewa mobil, motor &amp; HP dengan akun terverifikasi.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($info !== ''): ?>
            <div class="alert alert-success"><?= $info ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="register">
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="filter-group">
                    <label for="name">Nama Lengkap</label>
                    <input type="text" name="name" id="name" class="form-control" required>
                </div>
                <div class="filter-group">
                    <label for="username">Username</label>
                    <input type="text" name="username" id="username" class="form-control" required placeholder="budi_santoso">
                </div>
            </div>
            <div class="filter-group">
                <label for="email">Email</label>
                <input type="email" name="email" id="email" class="form-control" required>
            </div>
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="filter-group">
                    <label for="phone">No. WhatsApp</label>
                    <input type="text" name="phone" id="phone" class="form-control" required placeholder="0812...">
                </div>
                <div class="filter-group">
                    <label for="ktp_number">NIK / No. KTP (16 digit)</label>
                    <input type="text" name="ktp_number" id="ktp_number" class="form-control" maxlength="16" placeholder="Opsional (terenkripsi)">
                </div>
            </div>
            <div class="filter-group">
                <label for="address">Alamat Domisili</label>
                <input type="text" name="address" id="address" class="form-control">
            </div>
            <div class="filter-group">
                <label for="password">Kata Sandi (min. 8 karakter, huruf besar/kecil &amp; angka)</label>
                <input type="password" name="password" id="password" class="form-control" minlength="8" required>
            </div>
            <div class="filter-group">
                <label style="display:flex; gap:8px; align-items:flex-start; font-size:12.5px; font-weight:500;">
                    <input type="checkbox" name="privacy_consent" value="1" required style="margin-top:3px;">
                    <span>Saya menyetujui <strong>Kebijakan Privasi (v2.0)</strong> dan pemrosesan data terenkripsi sesuai syarat DriveX RentAll.</span>
                </label>
            </div>
            <button type="submit" class="btn btn-gold btn-lg" style="width: 100%; margin-top: 6px;">Buat Akun</button>
        </form>

        <details style="margin-top:14px; font-size:12.5px;">
            <summary style="cursor:pointer; color:var(--text-muted);">Kirim ulang tautan verifikasi email</summary>
            <form method="post" style="margin-top:8px; display:flex; gap:6px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="resend_verify">
                <input type="email" name="resend_email" class="form-control" required placeholder="Email terdaftar">
                <button type="submit" class="btn btn-outline btn-sm">Kirim Ulang</button>
            </form>
        </details>

        <p style="text-align: center; margin-top: 16px; font-size: 13px;">
            Sudah punya akun? <a href="<?= e(base_url('login.php')) ?>" style="color: #D99B0C; font-weight: 700;">Masuk</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
