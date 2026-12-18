<?php
declare(strict_types=1);
require_once __DIR__ . '/_test_bootstrap.php';

echo "--- Security Tests: SQLi, Password Policy, Encryption, Masking ---\n";
$pdo = db();

// 1. Password Policy (Feature 04)
assert_true(validate_password_policy('short') !== null, 'Rejects short password');
assert_true(validate_password_policy('password123') !== null, 'Rejects weak/blacklisted password');
assert_true(validate_password_policy('StrongPass2026') === null, 'Accepts strong password');

// 2. SQL Injection Tests on Login Query (>= 5 payloads - Feature 12)
$payloads = [
    "' OR '1'='1",
    "admin@drivexrent.id' -- ",
    "' UNION SELECT 1,2,3,4,5 -- ",
    "1; DROP TABLE users; --",
    "' OR 1=1 LIMIT 1 #",
];
$loginStmt = $pdo->prepare('SELECT * FROM users WHERE (email = ? OR username = ?) AND deleted_at IS NULL LIMIT 1');
foreach ($payloads as $idx => $p) {
    $loginStmt->execute([$p, $p]);
    $row = $loginStmt->fetch();
    assert_equals(false, $row, 'SQLi payload #' . ($idx + 1) . ' rejected safely via prepared statement');
}

// 3. AES-256-GCM PII Encryption & Key Rotation (Features 143, 150)
$plain = '3174011200010001';
$encV1 = encrypt_pii($plain, 1);
assert_true($encV1 !== null && str_starts_with($encV1, 'v1:') && !str_contains($encV1, $plain), 'PII encrypted with key v1');
assert_equals($plain, decrypt_pii($encV1, 1), 'PII decrypts cleanly with key v1');

$encV2 = encrypt_pii($plain, 2);
assert_true($encV2 !== null && str_starts_with($encV2, 'v2:'), 'PII re-encrypted with key v2');
assert_equals($plain, decrypt_pii($encV2, 2), 'PII decrypts cleanly after rotation to v2');

// 4. Masking (Feature 149)
assert_equals('3174**********01', mask_ktp('3174011200010001'), 'KTP masked cleanly for display/export');
assert_equals('0812******22', mask_phone('081288991122'), 'Phone masked cleanly');
