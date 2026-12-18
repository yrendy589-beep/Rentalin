<?php
declare(strict_types=1);

/**
 * Security, Encryption, Masking, Upload, Logging & Notification Service
 * Covers Features: 04, 42, 56, 57, 108, 125, 140-152, 155, 167
 */

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: https:; connect-src 'self'; frame-ancestors 'none';");
}

function validate_password_policy(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Kata sandi minimal 8 karakter.';
    }
    if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Kata sandi wajib mengandung huruf besar, huruf kecil, dan angka.';
    }
    $blacklist = ['password', 'password123', '12345678', 'qwerty123', 'admin1234', 'drivex123', 'rahasia123'];
    if (in_array(strtolower($password), $blacklist, true)) {
        return 'Kata sandi terlalu umum. Gunakan kombinasi yang lebih kuat.';
    }
    return null;
}

function get_encryption_key(int $version): string
{
    $raw = $version === 2
        ? env_val('APP_ENC_KEY_V2', 'drivex-rentall-aes256-key-v2-rot!')
        : env_val('APP_ENC_KEY_V1', 'drivex-rentall-aes256-key-v1-prod!');
    return hash('sha256', $raw, true);
}

function encrypt_pii(?string $plaintext, ?int $version = null): ?string
{
    if ($plaintext === null || $plaintext === '') {
        return null;
    }
    $ver = $version ?? (int) env_val('APP_ENC_ACTIVE_VERSION', '1');
    $key = get_encryption_key($ver);
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        return null;
    }
    return 'v' . $ver . ':' . base64_encode($iv . $tag . $cipher);
}

function decrypt_pii(?string $encoded, ?int $fallbackVersion = 1): ?string
{
    if ($encoded === null || $encoded === '') {
        return null;
    }
    $ver = $fallbackVersion ?? 1;
    $payloadB64 = $encoded;
    if (preg_match('/^v(\d+):(.+)$/', $encoded, $m)) {
        $ver = (int) $m[1];
        $payloadB64 = $m[2];
    }
    $raw = base64_decode($payloadB64, true);
    if ($raw === false || strlen($raw) < 28) {
        return null;
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $key = get_encryption_key($ver);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return $plain !== false ? $plain : null;
}

function mask_ktp(?string $ktp): string
{
    $val = trim((string) $ktp);
    if ($val === '') {
        return '-';
    }
    $len = strlen($val);
    if ($len <= 6) {
        return str_repeat('*', $len);
    }
    return substr($val, 0, 4) . str_repeat('*', $len - 6) . substr($val, -2);
}

function mask_phone(?string $phone): string
{
    $val = trim((string) $phone);
    if ($val === '') {
        return '-';
    }
    $len = strlen($val);
    if ($len <= 5) {
        return str_repeat('*', $len);
    }
    return substr($val, 0, 4) . str_repeat('*', max(2, $len - 6)) . substr($val, -2);
}

/**
 * Masking PII sebelum dikirim ke AI eksternal dan memulihkannya untuk pengguna berhak (Feature 125).
 */
function mask_prompt_pii(string $text): array
{
    $map = [];
    $idx = 1;
    $masked = preg_replace_callback('/\b\d{16}\b/', function ($m) use (&$map, &$idx) {
        $token = "[NIK_{$idx}]";
        $idx++;
        $map[$token] = $m[0];
        return $token;
    }, $text);

    $masked = preg_replace_callback('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', function ($m) use (&$map, &$idx) {
        $token = "[EMAIL_{$idx}]";
        $idx++;
        $map[$token] = $m[0];
        return $token;
    }, $masked);

    $masked = preg_replace_callback('/\b(?:\+62|08)\d{8,12}\b/', function ($m) use (&$map, &$idx) {
        $token = "[PHONE_{$idx}]";
        $idx++;
        $map[$token] = $m[0];
        return $token;
    }, $masked);

    return ['masked' => $masked, 'map' => $map];
}

function unmask_prompt_pii(string $text, array $map): string
{
    return $map ? strtr($text, $map) : $text;
}

function log_activity(?int $userId, string $page, string $action, string $details = ''): void
{
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        db()->prepare('INSERT INTO activity_logs (user_id, page, action, details, ip_address) VALUES (?, ?, ?, ?, ?)')
            ->execute([$userId, substr($page, 0, 100), substr($action, 0, 80), $details, substr($ip, 0, 45)]);
    } catch (Throwable) {
    }
}

function log_app_error(string $severity, string $message, ?string $file = null, ?int $line = null, array $context = []): void
{
    try {
        $uid = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        db()->prepare('INSERT INTO error_logs (severity, message, file_path, line_no, context_json, user_id) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$severity, $message, $file, $line, json_encode($context), $uid]);

        if (in_array($severity, ['ERROR', 'CRITICAL'], true)) {
            $admins = db()->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1 LIMIT 5")->fetchAll();
            foreach ($admins as $adm) {
                create_notification((int) $adm['id'], 'system', "Peringatan Galat ({$severity})", substr($message, 0, 200), 'admin/operations.php');
            }
        }
    } catch (Throwable) {
    }
}

function create_notification(int $userId, string $type, string $title, string $message, ?string $linkUrl = null): void
{
    try {
        $prefStmt = db()->prepare('SELECT is_enabled FROM notification_preferences WHERE user_id = ? AND notif_type = ? LIMIT 1');
        $prefStmt->execute([$userId, $type]);
        $pref = $prefStmt->fetchColumn();
        if ($pref !== false && (int) $pref === 0) {
            return;
        }
        db()->prepare('INSERT INTO notifications (user_id, notif_type, title, message, link_url) VALUES (?, ?, ?, ?, ?)')
            ->execute([$userId, $type, substr($title, 0, 140), $message, $linkUrl]);
    } catch (Throwable) {
    }
}

/**
 * Unggah berkas aman di luar webroot publik dengan validasi MIME, ukuran, dan kuota (Features 42, 144, 155).
 */
function handle_secure_upload(array $file, int $userId, int $maxBytes = 2097152): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah berkas.'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        return ['ok' => false, 'error' => 'Ukuran berkas harus antara 1 byte hingga 2 MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: '';
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Jenis berkas tidak diizinkan (hanya JPG, PNG, PDF).'];
    }

    // Check user storage quota (Feature 155)
    $pdo = db();
    $used = (int) $pdo->prepare('SELECT COALESCE(SUM(file_size), 0) FROM booking_attachments WHERE uploaded_by = ?')
        ->execute([$userId]) ? 0 : 0;
    $qStmt = $pdo->prepare('SELECT COALESCE(SUM(file_size), 0) FROM booking_attachments WHERE uploaded_by = ?');
    $qStmt->execute([$userId]);
    $used = (int) $qStmt->fetchColumn();

    $limStmt = $pdo->prepare('SELECT storage_quota_bytes FROM users WHERE id = ? LIMIT 1');
    $limStmt->execute([$userId]);
    $quota = (int) ($limStmt->fetchColumn() ?: 10485760);

    if ($used + $size > $quota) {
        return ['ok' => false, 'error' => 'Kuota penyimpanan berkas Anda penuh (' . round($quota / 1048576, 1) . ' MB).'];
    }

    $uploadDir = dirname(__DIR__, 2) . '/storage/uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $ext = $allowed[$mime];
    $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $storedName)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan berkas ke penyimpanan aman.'];
    }

    return [
        'ok' => true,
        'stored_name' => $storedName,
        'original_name' => basename((string) ($file['name'] ?? 'dokumen.' . $ext)),
        'mime_type' => $mime,
        'file_size' => $size,
    ];
}
