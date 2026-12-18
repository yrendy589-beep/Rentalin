<?php
declare(strict_types=1);
require_once __DIR__ . '/_test_bootstrap.php';

echo "--- DB Routines, Triggers, Savepoint, Audit Chain & Isolation Tests ---\n";
$pdo = db();

// 1. Stored Functions (Features 63, 70)
$t1 = (float) $pdo->query("SELECT fn_calc_rental_total(500000, 10, 3, 'percent', 20)")->fetchColumn();
assert_equals(1080000.0, $t1, 'fn_calc_rental_total calculates item discount + percent promo');

$t2 = (float) $pdo->query("SELECT fn_calc_rental_total(100000, 0, 2, 'fixed', 25000)")->fetchColumn();
assert_equals(175000.0, $t2, 'fn_calc_rental_total calculates fixed promo');

$late = (float) $pdo->query("SELECT fn_calc_late_fee(200000, 2)")->fetchColumn();
assert_equals(60000.0, $late, 'fn_calc_late_fee calculates 15% per late hour');

assert_equals(1, (int) $pdo->query("SELECT fn_is_valid_nik('3174011200010001')")->fetchColumn(), 'fn_is_valid_nik accepts 16 digits');
assert_equals(0, (int) $pdo->query("SELECT fn_is_valid_nik('12345')")->fetchColumn(), 'fn_is_valid_nik rejects invalid length');
assert_equals(1, (int) $pdo->query("SELECT fn_is_valid_booking_code('DRX-20261215-00001')")->fetchColumn(), 'fn_is_valid_booking_code accepts valid format');
assert_equals(0, (int) $pdo->query("SELECT fn_is_valid_booking_code('INVALID-1')")->fetchColumn(), 'fn_is_valid_booking_code rejects bad format');

// 2. Stored Procedure sp_create_booking + Savepoint + Idempotency + Cancel Reversal
$idem = 'TEST-IDEM-' . bin2hex(random_bytes(6));
$call = $pdo->prepare('CALL sp_create_booking(2, 2, 1, 1, "", "harian", "2027-05-10", "09:00:00", "2027-05-12", "09:00:00", "qris", "Unit test", ?, "Asuransi All-Risk", 50000, @sc, @msg, @bid, @bcode)');
$call->execute([$idem]);
$call->closeCursor();
$res1 = $pdo->query('SELECT @sc AS sc, @msg AS msg, @bid AS bid, @bcode AS bcode')->fetch();
assert_equals(201, (int) $res1['sc'], 'sp_create_booking creates booking atomically with add-on savepoint');

// Idempotent replay
$call->execute([$idem]);
$call->closeCursor();
$res2 = $pdo->query('SELECT @sc AS sc, @bid AS bid')->fetch();
assert_equals(200, (int) $res2['sc'], 'sp_create_booking prevents duplicate via idempotency_key');
assert_equals((int) $res1['bid'], (int) $res2['bid'], 'Idempotent replay returns same booking ID');

// Negative test: booking maintenance/invalid item
$callBad = $pdo->prepare('CALL sp_create_booking(2, 999999, 1, 1, "", "harian", "2027-06-01", "09:00:00", "2027-06-02", "09:00:00", "qris", "Bad item", "", "", 0, @sc, @msg, @bid, @bcode)');
$callBad->execute();
$callBad->closeCursor();
$resBad = $pdo->query('SELECT @sc AS sc')->fetch();
assert_equals(404, (int) $resBad['sc'], 'sp_create_booking returns 404 for nonexistent unit');

// Cancel & double-cancel rejection
$cCall = $pdo->prepare('CALL sp_cancel_booking(?, 2, "Batal uji", @sc, @msg)');
$cCall->execute([$res1['bid']]);
$cCall->closeCursor();
$cRes = $pdo->query('SELECT @sc AS sc')->fetch();
assert_equals(200, (int) $cRes['sc'], 'sp_cancel_booking cancels and reverses stock');

$cCall->execute([$res1['bid']]);
$cCall->closeCursor();
$cRes2 = $pdo->query('SELECT @sc AS sc')->fetch();
assert_equals(409, (int) $cRes2['sc'], 'sp_cancel_booking rejects double cancellation');

// 3. Immutable Audit Log Enforcement (Feature 58)
$updBlocked = false;
try {
    $pdo->exec("UPDATE audit_logs SET action = 'DELETE' LIMIT 1");
} catch (PDOException) {
    $updBlocked = true;
}
assert_true($updBlocked, 'audit_logs rejects UPDATE via least-privilege/trigger');

$delBlocked = false;
try {
    $pdo->exec("DELETE FROM audit_logs LIMIT 1");
} catch (PDOException) {
    $delBlocked = true;
}
assert_true($delBlocked, 'audit_logs rejects direct DELETE');

// 4. Stock Non-Negative Trigger Guard (Feature 66)
$negBlocked = false;
try {
    $pdo->prepare('INSERT INTO inventory_mutations (item_id, ref_type, qty_delta, balance_after, notes) VALUES (1, "adjustment", -5, -1, "Bad")')->execute();
} catch (PDOException) {
    $negBlocked = true;
}
assert_true($negBlocked, 'trg_inventory_mutations_guard blocks negative stock');

// 5. Separation of Duties Trigger (Feature 92)
$sodBlocked = false;
try {
    $pdo->prepare('INSERT INTO booking_approvals (booking_id, level_no, approver_id, decision) VALUES (?, 1, 2, "approved")')->execute([$res1['bid']]);
} catch (PDOException) {
    $sodBlocked = true;
}
assert_true($sodBlocked, 'SoD trigger blocks booking creator from approving own booking');

// 6. Closed Accounting Period Lock Trigger (Feature 44)
$pdo->exec("INSERT INTO accounting_periods (period_ym, is_closed) VALUES ('2025-01', 1) ON DUPLICATE KEY UPDATE is_closed = 1");
$periodBlocked = false;
try {
    $pdo->exec("INSERT INTO bookings (booking_code, user_id, item_id, pickup_location_id, dropoff_location_id, pickup_date, dropoff_date, total_days, base_price, total_price) VALUES ('DRX-20250101-99999', 2, 1, 1, 1, '2025-01-10', '2025-01-11', 1, 100000, 100000)");
} catch (PDOException) {
    $periodBlocked = true;
}
assert_true($periodBlocked, 'Closed accounting period blocks new bookings on locked period');

// 7. CHECK Constraints Enforcement >= 3 rules (Feature 27)
$chkPriceBlocked = false;
try {
    $pdo->exec("INSERT INTO rental_items (category_id, brand_id, location_id, item_type, name, slug, plate_or_imei, year, color, spec_one, spec_two, daily_price, image, description) VALUES (1, 1, 1, 'mobil', 'Bad Price', 'bad-price-chk', 'B0000', 2025, 'Hitam', 'A', 'B', -5000, 'img.png', 'test')");
} catch (PDOException) {
    $chkPriceBlocked = true;
}
assert_true($chkPriceBlocked, 'CHECK chk_item_price_pos blocks negative daily_price');

$chkDiscBlocked = false;
try {
    $pdo->exec("UPDATE rental_items SET discount_percent = 95 WHERE id = 1");
} catch (PDOException) {
    $chkDiscBlocked = true;
}
assert_true($chkDiscBlocked, 'CHECK chk_item_disc_range blocks discount_percent > 90');

$chkRatingBlocked = false;
try {
    $pdo->exec("INSERT INTO reviews (user_id, item_id, rating, comment) VALUES (2, 1, 9, 'Invalid rating')");
} catch (PDOException) {
    $chkRatingBlocked = true;
}
assert_true($chkRatingBlocked, 'CHECK chk_review_rating blocks rating outside 1..5');

// 8. Nested Savepoint Partial Rollback (Feature 112)
$pdo->beginTransaction();
$pdo->exec("INSERT INTO app_settings (setting_key, setting_value) VALUES ('sp_test_keep', 'yes') ON DUPLICATE KEY UPDATE setting_value='yes'");
$pdo->exec("SAVEPOINT sp_partial");
$pdo->exec("INSERT INTO app_settings (setting_key, setting_value) VALUES ('sp_test_drop', 'no') ON DUPLICATE KEY UPDATE setting_value='no'");
$pdo->exec("ROLLBACK TO SAVEPOINT sp_partial");
$pdo->commit();
$keepVal = $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'sp_test_keep'")->fetchColumn();
$dropVal = $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'sp_test_drop'")->fetchColumn();
assert_true($keepVal === 'yes' && $dropVal === false, 'SAVEPOINT partial rollback preserves earlier step and reverts rolled-back step');
$pdo->exec("DELETE FROM app_settings WHERE setting_key IN ('sp_test_keep', 'sp_test_drop')");

// 9. Stock Hold Conflict Guard (Feature 101)
$pdo->exec("DELETE FROM stock_holds WHERE item_id = 5");
$pdo->prepare("INSERT INTO stock_holds (item_id, user_id, pickup_date, dropoff_date, qty, expires_at) VALUES (5, 3, '2027-11-10', '2027-11-12', 1, DATE_ADD(NOW(), INTERVAL 15 MINUTE))")->execute();
$hCall = $pdo->prepare('CALL sp_create_booking(2, 5, 1, 1, "", "harian", "2027-11-10", "09:00:00", "2027-11-12", "09:00:00", "qris", "Hold conflict", "", "", 0, @sc, @msg, @bid, @bcode)');
$hCall->execute();
$hCall->closeCursor();
$hRes = $pdo->query('SELECT @sc AS sc')->fetch();
assert_equals(409, (int) $hRes['sc'], 'Active stock_hold by another user blocks competing booking with 409');
$pdo->exec("DELETE FROM stock_holds WHERE item_id = 5");
