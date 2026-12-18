<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';

$pdo = db();
$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$error = '';
$info = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';
    if ($action === 'request_reset') {
        $email = trim((string) ($_POST['email'] ?? ''));
        $stmt = $pdo->prepare('SELECT id, email FROM users WHERE email = ? AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$email]);
        $u = $stmt->fetch();
        if ($u) {
            $rawTok = bin2hex(random_bytes(24));
            $pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))')
                ->execute([$u['id'], hash('sha256', $rawTok)]);
            $resetLink = base_url('forgot-password.php?token=' . $rawTok);
            $pdo->prepare('INSERT INTO email_outbox (recipient_email, subject, body_text) VALUES (?, ?, ?)')
                ->execute([$u['email'], 'Reset Kata Sandi DriveX RentAll', "Tautan reset (berlaku 30 menit, sekali pakai): {$resetLink}"]);
            $info = env_val('APP_ENV', 'dev') !== 'prod'
                ? "Token reset dibuat. <a href='{$resetLink}' style='font-weight:700;text-decoration:underline;'>Reset Kata Sandi Sekarang (Mode Dev)</a>"
                : 'Jika email terdaftar, tautan reset kata sandi telah dikirim.';
        } else {
            $info = 'Jika email terdaftar, tautan reset kata sandi telah dikirim.';
        }
    } elseif ($action === 'reset_password') {
        $newPass = (string) ($_POST['new_password'] ?? '');
        $pwErr = validate_password_policy($newPass);
        if ($pwErr !== null) {
            $error = $pwErr;
        } else {
            $hash = hash('sha256', $token);
            $tStmt = $pdo->prepare('SELECT * FROM password_reset_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1');
            $tStmt->execute([$hash]);
            $tokRow = $tStmt->fetch();
            if (!$tokRow) {
                $error = 'Token reset tidak valid, sudah dipakai, atau kedaluwarsa.';
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET password_hash = ?, failed_login_attempts = 0, locked_until = NULL WHERE id = ?')
                    ->execute([password_hash($newPass, PASSWORD_BCRYPT), $tokRow['user_id']]);
                $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE id = ?')->execute([$tokRow['id']]);
                revoke_all_user_sessions((int) $tokRow['user_id']);
                create_notification((int) $tokRow['user_id'], 'security', 'Kata Sandi Direset', 'Kata sandi Anda baru saja direset menggunakan token pemulihan.', 'login.php');
                $pdo->commit();
                set_flash('success', 'Kata sandi berhasil diperbarui! Silakan masuk dengan sandi baru.');
                header('Location: ' . base_url('login.php'));
                exit;
            }
        }
    }
}

$pageTitle = 'Lupa Kata Sandi';
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-wrap">
    <div class="auth-card">
        <h1 style="font-size: 22px; font-weight: 800; margin-bottom: 6px;">Pemulihan Kata Sandi</h1>
        <p style="color: var(--text-muted); margin-bottom: 18px;">Token bersifat rahasia (hash), sekali pakai, dan kedaluwarsa dalam 30 menit.</p>

        <?php if ($error !== ''): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($info !== ''): ?><div class="alert alert-success"><?= $info ?></div><?php endif; ?>

        <?php if ($token !== ''): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div class="filter-group">
                    <label>Kata Sandi Baru (min. 8 karakter, huruf besar/kecil &amp; angka)</label>
                    <input type="password" name="new_password" class="form-control" required minlength="8">
                </div>
                <button type="submit" class="btn btn-gold btn-lg" style="width:100%;">Simpan Kata Sandi Baru</button>
            </form>
        <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="request_reset">
                <div class="filter-group">
                    <label>Email Akun Terdaftar</label>
                    <input type="email" name="email" class="form-control" required placeholder="nama@email.com">
                </div>
                <button type="submit" class="btn btn-gold btn-lg" style="width:100%;">Kirim Tautan Reset</button>
            </form>
        <?php endif; ?>
        <p style="text-align:center; margin-top:14px; font-size:13px;"><a href="<?= e(base_url('login.php')) ?>">Kembali ke halaman masuk</a></p>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
