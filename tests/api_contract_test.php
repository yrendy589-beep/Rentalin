<?php
declare(strict_types=1);
require_once __DIR__ . '/_test_bootstrap.php';

echo "--- API Contract Tests (v1, v2, Rate Limit, Webhook HMAC) ---\n";
$pdo = db();

// Ensure test admin has an active API key & customer has a restricted key
$rawKey = 'drx_test_' . bin2hex(random_bytes(8));
$pdo->prepare('INSERT INTO api_keys (user_id, name, key_prefix, key_hash, rate_limit_per_min) VALUES (1, "ContractTestAdmin", ?, ?, 100)')
    ->execute([substr($rawKey, 0, 10), hash('sha256', $rawKey)]);

$custKey = 'drx_cust_' . bin2hex(random_bytes(8));
$pdo->prepare('INSERT INTO api_keys (user_id, name, key_prefix, key_hash, rate_limit_per_min) VALUES (2, "ContractTestCust", ?, ?, 3)')
    ->execute([substr($custKey, 0, 10), hash('sha256', $custKey)]);

$port = 18923;
$docRoot = dirname(__DIR__);
$cmd = [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $docRoot];
putenv('APP_ENV=test');
$proc = proc_open($cmd, [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
], $pipes, $docRoot, null, ['bypass_shell' => true]);
usleep(500000);

function http_call(string $url, string $method = 'GET', array $headers = [], string $body = ''): array
{
    $hdr = implode("\r\n", $headers);
    $ctx = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => $hdr,
            'content' => $body,
            'ignore_errors' => true,
            'timeout' => 5,
        ],
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $code = (int) $m[1];
    }
    return ['code' => $code, 'body' => json_decode((string) $resp, true)];
}

try {
    $base = "http://127.0.0.1:{$port}";

    $r1 = http_call("{$base}/backend/api/v1/units.php");
    assert_equals(200, $r1['code'], 'GET /v1/units.php returns 200');
    assert_true(isset($r1['body']['items']) && is_array($r1['body']['items']), 'v1 units contract includes items array');

    $r2 = http_call("{$base}/backend/api/v2/units.php?currency=USD");
    assert_equals(200, $r2['code'], 'GET /v2/units.php returns 200');
    assert_equals('v2', $r2['body']['api_version'] ?? '', 'v2 units contract returns api_version=v2');
    assert_equals('USD', $r2['body']['meta']['currency'] ?? '', 'v2 units contract returns currency=USD');

    $r401 = http_call("{$base}/backend/api/v1/bookings.php");
    assert_equals(401, $r401['code'], 'GET /v1/bookings.php without key returns 401');

    $rAuth = http_call("{$base}/backend/api/v1/bookings.php", 'GET', ["X-API-Key: {$rawKey}"]);
    assert_equals(200, $rAuth['code'], 'GET /v1/bookings.php with valid X-API-Key returns 200');

    $r403 = http_call("{$base}/backend/api/v1/units.php", 'POST', ["X-API-Key: {$custKey}", 'Content-Type: application/json'], '{"name":"ForbiddenUnit","item_type":"mobil","daily_price":100000}');
    assert_equals(403, $r403['code'], 'POST /v1/units.php with customer key returns 403');

    $r404 = http_call("{$base}/backend/api/v1/units.php?id=999999");
    assert_equals(404, $r404['code'], 'GET /v1/units.php?id=999999 returns 404');

    $rBadPost = http_call("{$base}/backend/api/v1/units.php", 'POST', ["X-API-Key: {$rawKey}", 'Content-Type: application/json'], '{"name":""}');
    assert_equals(400, $rBadPost['code'], 'POST /v1/units.php with invalid payload returns 400');

    // Rate limiting check (Feature 137 - custKey limit is 3/min; already used 1 call above)
    http_call("{$base}/backend/api/v1/bookings.php", 'GET', ["X-API-Key: {$custKey}"]);
    http_call("{$base}/backend/api/v1/bookings.php", 'GET', ["X-API-Key: {$custKey}"]);
    $r429 = http_call("{$base}/backend/api/v1/bookings.php", 'GET', ["X-API-Key: {$custKey}"]);
    assert_equals(429, $r429['code'], 'Rate limiting returns 429 after exceeding per-minute limit');

    $rHookBad = http_call("{$base}/backend/api/payment_webhook.php", 'POST', ['X-Signature: invalid', 'Content-Type: application/json'], '{"event_id":"e1"}');
    assert_equals(401, $rHookBad['code'], 'Payment webhook rejects invalid HMAC signature with 401');
} finally {
    if (is_resource($proc)) {
        $status = proc_get_status($proc);
        if (PHP_OS_FAMILY === 'Windows' && !empty($status['pid'])) {
            exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' >NUL 2>&1');
        } else {
            proc_terminate($proc);
        }
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_close($proc);
    }
}
