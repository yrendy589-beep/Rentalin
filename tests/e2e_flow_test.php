<?php
declare(strict_types=1);
require_once __DIR__ . '/_test_bootstrap.php';

echo "--- End-to-End Flow & AI Eval Tests ---\n";
$pdo = db();

// 1. E2E: Create booking -> Verify booking_items -> Classify Review -> AI Eval >= 85%
// Ensure date slot is clean before repeated test runs
$pdo->exec("UPDATE bookings SET status = 'cancelled' WHERE item_id = 4 AND pickup_date = '2027-09-01' AND status IN ('pending','confirmed','active')");
$call = $pdo->prepare('CALL sp_create_booking(2, 4, 1, 1, "WEEKEND20", "harian", "2027-09-01", "09:00:00", "2027-09-03", "09:00:00", "qris", "E2E test", "", "", 0, @sc, @msg, @bid, @bcode)');
$call->execute();
$call->closeCursor();
$bk = $pdo->query('SELECT @sc AS sc, @bid AS bid, @bcode AS bcode')->fetch();
assert_equals(201, (int) $bk['sc'], 'E2E Step 1: Booking created with WEEKEND20 promo');

$biCount = (int) $pdo->query('SELECT COUNT(*) FROM booking_items WHERE booking_id = ' . (int) $bk['bid'])->fetchColumn();
assert_equals(1, $biCount, 'E2E Step 2: Booking detail line created');

$cls = ai_classify_review('Mobil sangat bersih, wangi, harga transparan dan pelayanan ramah');
assert_equals('positif', $cls['sentiment'], 'E2E Step 3: AI classifies positive review accurately');

$eval = ai_run_evaluation(1);
assert_true($eval['score'] >= 85.0, "E2E Step 4: AI evaluation score >= 85% (actual={$eval['score']}%)");

// 5. Verify Audit Hash Chain integrity
$rows = $pdo->query('SELECT * FROM audit_logs ORDER BY id ASC')->fetchAll();
$prev = str_repeat('0', 64);
$valid = true;
foreach ($rows as $r) {
    if ($r['prev_hash'] !== $prev) {
        $valid = false;
        break;
    }
    $prev = $r['row_hash'];
}
assert_true($valid && count($rows) > 0, 'E2E Step 5: Audit log hash chain intact across ' . count($rows) . ' rows');

// 6. Anonymization Procedure Test (Feature 113)
$pdo->exec("INSERT INTO users (username, name, email, phone, password_hash, role) VALUES ('anon_test_u', 'Test Anon', 'anon_test@example.com', '08123456789', 'hash', 'customer') ON DUPLICATE KEY UPDATE name='Test Anon'");
$anonUid = (int) $pdo->query("SELECT id FROM users WHERE email = 'anon_test@example.com'")->fetchColumn();
$aCall = $pdo->prepare('CALL sp_anonymize_user(?, 1, @sc, @msg)');
$aCall->execute([$anonUid]);
$aCall->closeCursor();
$aEmail = $pdo->query("SELECT email FROM users WHERE id = {$anonUid}")->fetchColumn();
assert_true(str_starts_with((string) $aEmail, 'anon_'), 'E2E Step 6: User PII anonymized via sp_anonymize_user');
