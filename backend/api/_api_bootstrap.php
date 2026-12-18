<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
header('Content-Type: application/json; charset=utf-8');

function api_json(int $code, array $payload): never
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/**
 * Authenticate via X-API-Key header (hashed in api_keys) or active user session,
 * and enforce per-minute rate limiting (Features 129, 130, 137).
 */
function api_authenticate(bool $required = true): ?array
{
    $pdo = db();
    $rawKey = $_SERVER['HTTP_X_API_KEY'] ?? ($_GET['api_key'] ?? '');
    $user = null;
    $bucket = 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $limitPerMin = 60;

    if (is_string($rawKey) && $rawKey !== '') {
        $hash = hash('sha256', $rawKey);
        $stmt = $pdo->prepare('
            SELECT u.*, ak.id AS api_key_id, ak.rate_limit_per_min
            FROM api_keys ak
            JOIN users u ON u.id = ak.user_id
            WHERE ak.key_hash = ? AND ak.revoked_at IS NULL AND u.is_active = 1 AND u.deleted_at IS NULL
            LIMIT 1
        ');
        $stmt->execute([$hash]);
        $row = $stmt->fetch();
        if (!$row) {
            api_json(401, ['error' => 'Unauthorized: API key invalid or revoked.']);
        }
        $pdo->prepare('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?')->execute([$row['api_key_id']]);
        $user = $row;
        $bucket = 'key:' . $row['api_key_id'];
        $limitPerMin = (int) $row['rate_limit_per_min'];
    } else {
        $user = current_user();
    }

    // Rate limiting check (Feature 137)
    $rlStmt = $pdo->prepare('SELECT window_start, request_count FROM api_rate_limits WHERE bucket_key = ? LIMIT 1');
    $rlStmt->execute([$bucket]);
    $rl = $rlStmt->fetch();
    $now = time();
    if ($rl && ($now - strtotime($rl['window_start'])) < 60) {
        $cnt = (int) $rl['request_count'] + 1;
        if ($cnt > $limitPerMin) {
            $retryAfter = max(1, 60 - ($now - strtotime($rl['window_start'])));
            header("Retry-After: {$retryAfter}");
            api_json(429, ['error' => 'Too Many Requests', 'retry_after_seconds' => $retryAfter]);
        }
        $pdo->prepare('UPDATE api_rate_limits SET request_count = ? WHERE bucket_key = ?')->execute([$cnt, $bucket]);
    } else {
        $pdo->prepare('INSERT INTO api_rate_limits (bucket_key, window_start, request_count) VALUES (?, NOW(), 1) ON DUPLICATE KEY UPDATE window_start = NOW(), request_count = 1')
            ->execute([$bucket]);
    }

    if ($required && !$user) {
        api_json(401, ['error' => 'Unauthorized: berikan header X-API-Key atau login sesi.']);
    }
    return $user;
}
