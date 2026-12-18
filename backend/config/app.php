<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/../services/SecurityService.php';
require_once __DIR__ . '/../services/AuthRbacService.php';
require_once __DIR__ . '/../services/CacheService.php';
require_once __DIR__ . '/../services/WebhookService.php';
require_once __DIR__ . '/../services/PublicService.php';
require_once __DIR__ . '/../services/AiService.php';

load_app_env();

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
    send_security_headers();
}

// Structured Exception Handler logging to error_logs without leaking internals to users (Feature 57)
if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $e): void {
        log_app_error('ERROR', $e->getMessage(), $e->getFile(), $e->getLine(), ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo '<div style="max-width:640px;margin:40px auto;padding:24px;font-family:sans-serif;border:1px solid #fecaca;background:#fef2f2;border-radius:12px;">'
           . '<h2 style="color:#991b1b;margin-top:0;">Terjadi Gangguan Sementara</h2>'
           . '<p style="color:#7f1d1d;">Sistem telah mencatat kendala ini secara otomatis. Silakan kembali atau coba beberapa saat lagi.</p>'
           . '</div>';
    });
}

// Bilingual language switcher (Feature 158)
if (PHP_SAPI !== 'cli' && isset($_GET['lang']) && in_array($_GET['lang'], ['id', 'en'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
    if (!empty($_SESSION['user_id'])) {
        try {
            db()->prepare('UPDATE users SET preferred_lang = ? WHERE id = ?')->execute([$_GET['lang'], (int) $_SESSION['user_id']]);
        } catch (Throwable) {
        }
    }
}

function current_lang(): string
{
    return ($_SESSION['lang'] ?? 'id') === 'en' ? 'en' : 'id';
}

function t(string $key, string $fallback = ''): string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        try {
            $rows = db()->query('SELECT t_key, text_id, text_en FROM ui_translations')->fetchAll();
            foreach ($rows as $r) {
                $map[$r['t_key']] = ['id' => $r['text_id'], 'en' => $r['text_en']];
            }
        } catch (Throwable) {
        }
    }
    $lang = current_lang();
    if (isset($map[$key][$lang]) && $map[$key][$lang] !== '') {
        return $map[$key][$lang];
    }
    return $map[$key]['id'] ?? ($fallback !== '' ? $fallback : $key);
}

/**
 * Ambil pengaturan aplikasi dari tabel app_settings.
 */
function get_settings(): array
{
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }

    $settings = [];
    $stmt = db()->query('SELECT setting_key, setting_value FROM app_settings');
    foreach ($stmt->fetchAll() as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    return $settings;
}

function setting(string $key, string $default = ''): string
{
    $settings = get_settings();
    return $settings[$key] ?? $default;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_rupiah(float|int|string $amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function format_rupiah_short(float|int|string $amount): string
{
    $val = (float) $amount;
    if ($val >= 1000000) {
        $jt = $val / 1000000;
        return 'Rp ' . rtrim(rtrim(number_format($jt, 2, ',', '.'), '0'), ',') . 'jt';
    }
    if ($val >= 1000) {
        return 'Rp ' . number_format($val / 1000, 0, ',', '.') . 'rb';
    }
    return format_rupiah($val);
}

function item_type_label(string $type): string
{
    return match ($type) {
        'mobil' => 'Mobil',
        'motor' => 'Motor',
        'hp' => 'HP / Smartphone',
        default => ucfirst($type),
    };
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'available', 'completed', 'paid', 'good', 'approved', 'delivered', 'active' => 'badge-success',
        'confirmed', 'retrying' => 'badge-info',
        'pending', 'pending_l1', 'pending_l2', 'unpaid', 'minor_damage', 'maintenance', 'pending_verification' => 'badge-warning',
        'cancelled', 'rented', 'major_damage', 'refunded', 'rejected', 'locked', 'disabled', 'failed' => 'badge-danger',
        default => 'badge-neutral',
    };
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = null;
    static $cachedId = null;
    $uid = (int) $_SESSION['user_id'];
    if ($cached !== null && $cachedId === $uid) {
        return $cached;
    }
    $stmt = db()->prepare('SELECT id, username, name, email, phone, role, organization_id, branch_id, address, ktp_number, sim_number, ktp_encrypted, sim_encrypted, encryption_key_version, avatar, preferred_lang, two_factor_enabled, has_password, account_status, email_verified_at, is_active FROM users WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$uid]);
    $user = $stmt->fetch();
    if (!$user || !(int) $user['is_active'] || !validate_current_session($uid)) {
        unset($_SESSION['user_id'], $_SESSION['session_token']);
        return null;
    }
    // Bind actor ID to MariaDB session for audit triggers (Feature 55)
    try {
        db()->prepare('SET @current_actor_id = ?')->execute([$uid]);
    } catch (Throwable) {
    }
    $cached = $user;
    $cachedId = $uid;
    return $cached;
}

function is_admin(): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    return $user['role'] === 'admin' || has_permission('booking.view_branch', $user) || has_permission('master.manage', $user);
}

function require_login(string $redirectTo = ''): array
{
    $user = current_user();
    if (!$user) {
        $target = $redirectTo ?: ($_SERVER['REQUEST_URI'] ?? 'index.php');
        header('Location: ' . base_url('login.php?redirect=' . urlencode($target)));
        exit;
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if (!is_admin()) {
        http_response_code(403);
        header('Location: ' . base_url('index.php'));
        exit;
    }
    return $user;
}

function base_url(string $path = ''): string
{
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $root = preg_replace('#/(?:frontend|backend/(?:admin|api(?:/v[12])?))$#', '', rtrim($scriptDir, '/'));
    if ($root === '/' || $root === '\\') {
        $root = '';
    }

    $path = ltrim($path, '/');
    if ($path === '') {
        return $root . '/';
    }

    if (str_starts_with($path, 'admin/')) {
        $path = 'backend/' . $path;
    } elseif (str_starts_with($path, 'api/')) {
        $path = 'backend/' . $path;
    } elseif (str_starts_with($path, 'assets/')) {
        $path = 'frontend/' . $path;
    } else {
        $path = 'frontend/' . $path;
    }

    return $root . '/' . $path;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function effective_daily_price(array $item): float
{
    $price = (float) $item['daily_price'];
    $disc = (int) ($item['discount_percent'] ?? 0);
    if ($disc > 0) {
        return round($price * (100 - $disc) / 100);
    }
    return $price;
}

function estimated_hourly_price(array $item): int
{
    $hoursPerDay = $item['item_type'] === 'mobil' ? 12 : 8;
    return (int) (round(effective_daily_price($item) / $hoursPerDay / 1000) * 1000);
}

/**
 * Unread Notification Counter for Navbar Badge (Feature 151)
 */
function unread_notification_count(?int $userId = null): int
{
    if ($userId === null) {
        $u = current_user();
        if (!$u) return 0;
        $userId = (int) $u['id'];
    }
    try {
        $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable) {
        return 0;
    }
}
