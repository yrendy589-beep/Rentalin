<?php
declare(strict_types=1);

/**
 * Auth, Session Management, Lockout, OAuth & Hierarchical RBAC Service
 * Covers Features: 03, 05, 06, 09, 10, 13-22, 60, 82-89, 91, 92
 */

function parse_device_label(string $ua): string
{
    if (stripos($ua, 'Mobile') !== false || stripos($ua, 'Android') !== false || stripos($ua, 'iPhone') !== false) {
        return 'Mobile Browser';
    }
    if (stripos($ua, 'Edg') !== false) {
        return 'Microsoft Edge';
    }
    if (stripos($ua, 'Chrome') !== false) {
        return 'Google Chrome';
    }
    if (stripos($ua, 'Firefox') !== false) {
        return 'Mozilla Firefox';
    }
    return 'Desktop Client';
}

function record_login_attempt(?int $userId, string $identifier, bool $success, string $method = 'password', ?string $reason = null): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'CLI'), 0, 255);
    $dev = parse_device_label($ua);

    try {
        db()->prepare('
            INSERT INTO login_history (user_id, identifier, ip_address, user_agent, device_label, login_method, success, failure_reason)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([$userId, substr($identifier, 0, 120), substr($ip, 0, 45), $ua, $dev, $method, $success ? 1 : 0, $reason]);

        // Suspicious activity detector: >= 5 failed logins in 10 minutes (Feature 60)
        if (!$success) {
            $cntStmt = db()->prepare('
                SELECT COUNT(*) FROM login_history
                WHERE ip_address = ? AND success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
            ');
            $cntStmt->execute([$ip]);
            $fails = (int) $cntStmt->fetchColumn();
            if ($fails >= 5) {
                $dupStmt = db()->prepare("
                    SELECT COUNT(*) FROM security_alerts
                    WHERE alert_type = 'brute_force_login' AND ip_address = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
                ");
                $dupStmt->execute([$ip]);
                if ((int) $dupStmt->fetchColumn() === 0) {
                    db()->prepare("
                        INSERT INTO security_alerts (alert_type, severity, user_id, ip_address, description)
                        VALUES ('brute_force_login', 'high', ?, ?, ?)
                    ")->execute([$userId, $ip, "Terdeteksi {$fails} percobaan masuk gagal berturut-turut dalam 10 menit dari IP {$ip}."]);
                }
            }
        }
    } catch (Throwable) {
    }
}

function create_user_session(int $userId): string
{
    $rawToken = bin2hex(random_bytes(32));
    $hash = hash('sha256', $rawToken);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Web'), 0, 255);
    $dev = parse_device_label($ua);

    // Check if this device/UA is new for user -> security notification (Features 88, 108)
    $prevStmt = db()->prepare('SELECT COUNT(*) FROM user_sessions WHERE user_id = ? AND device_name = ?');
    $prevStmt->execute([$userId, $dev]);
    $isKnownDevice = (int) $prevStmt->fetchColumn() > 0;

    db()->prepare('
        INSERT INTO user_sessions (user_id, session_token_hash, device_name, ip_address, user_agent, is_trusted, last_activity_at, expires_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 7 DAY))
    ')->execute([$userId, $hash, $dev, substr($ip, 0, 45), $ua, $isKnownDevice ? 1 : 0]);

    db()->prepare("UPDATE users SET last_login_at = NOW(), failed_login_attempts = 0, locked_until = NULL, account_status = CASE WHEN account_status = 'locked' THEN 'active' ELSE account_status END WHERE id = ?")->execute([$userId]);

    if (!$isKnownDevice) {
        create_notification($userId, 'security', 'Login dari Perangkat Baru', "Akun Anda baru saja masuk menggunakan {$dev} dari IP {$ip}.", 'profile.php#sesi');
    }

    $_SESSION['user_id'] = $userId;
    $_SESSION['session_token'] = $rawToken;
    return $rawToken;
}

function validate_current_session(int $userId): bool
{
    $raw = $_SESSION['session_token'] ?? '';
    if ($raw === '') {
        // Legacy session without token: upgrade or allow during migration
        return true;
    }
    $hash = hash('sha256', $raw);
    $stmt = db()->prepare('
        SELECT id FROM user_sessions
        WHERE user_id = ? AND session_token_hash = ? AND revoked_at IS NULL AND expires_at > NOW()
        LIMIT 1
    ');
    $stmt->execute([$userId, $hash]);
    $sid = $stmt->fetchColumn();
    if (!$sid) {
        return false;
    }
    db()->prepare('UPDATE user_sessions SET last_activity_at = NOW() WHERE id = ?')->execute([$sid]);
    return true;
}

function revoke_all_user_sessions(int $userId): void
{
    db()->prepare('UPDATE user_sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL')->execute([$userId]);
}

/**
 * Ambil seluruh izin pengguna menggunakan kueri rekursif pewarisan peran (Features 13, 14, 17, 21).
 */
function get_user_permissions(int $userId): array
{
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }

    $sql = "
        WITH RECURSIVE role_tree AS (
            SELECT r.id, r.parent_role_id
            FROM roles r
            JOIN user_roles ur ON ur.role_id = r.id
            WHERE ur.user_id = ?
              AND (ur.expires_at IS NULL OR ur.expires_at > NOW())
            UNION ALL
            SELECT child.id, child.parent_role_id
            FROM roles child
            JOIN role_tree rt ON child.id = rt.parent_role_id
        )
        SELECT DISTINCT p.code
        FROM role_tree rt
        JOIN role_permissions rp ON rp.role_id = rt.id
        JOIN permissions p ON p.id = rp.permission_id
    ";
    $stmt = db()->prepare($sql);
    $stmt->execute([$userId]);
    $perms = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $cache[$userId] = $perms;
    return $perms;
}

function get_user_roles(int $userId): array
{
    $stmt = db()->prepare('
        SELECT r.id, r.code, r.name, ur.expires_at
        FROM user_roles ur
        JOIN roles r ON r.id = ur.role_id
        WHERE ur.user_id = ? AND (ur.expires_at IS NULL OR ur.expires_at > NOW())
    ');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function has_permission(string $permCode, ?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!$u) {
        return false;
    }
    // Backward compatibility if user has legacy admin role without user_roles row
    $perms = get_user_permissions((int) $u['id']);
    if (empty($perms) && ($u['role'] ?? '') === 'admin') {
        return true;
    }
    return in_array($permCode, $perms, true);
}

function require_permission(string $permCode): array
{
    $user = require_login();
    if (!has_permission($permCode, $user)) {
        http_response_code(403);
        log_activity((int) $user['id'], $_SERVER['PHP_SELF'] ?? '', 'forbidden_access', "Ditolak akses izin: {$permCode}");
        set_flash('error', "Akses ditolak (403): Anda tidak memiliki izin '{$permCode}'.");
        header('Location: ' . base_url('index.php'));
        exit;
    }
    return $user;
}

/**
 * Konfigurasi OAuth Penyedia Eksternal (Google, Facebook, X) tanpa duplikasi logika (Features 82-86).
 */
function oauth_providers(): array
{
    return [
        'google' => ['label' => 'Google', 'color' => '#EA4335', 'domain' => 'gmail.com'],
        'facebook' => ['label' => 'Facebook', 'color' => '#1877F2', 'domain' => 'fb.drivex.local'],
        'x' => ['label' => 'X (Twitter)', 'color' => '#0F172A', 'domain' => 'x.drivex.local'],
    ];
}
