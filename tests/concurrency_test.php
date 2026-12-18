<?php
declare(strict_types=1);
require_once __DIR__ . '/_test_bootstrap.php';

echo "--- Concurrency Test: Two Simultaneous Sessions Booking Same Unit (Feature 77) ---\n";

$workerCode = <<<'PHP'
putenv('APP_ENV=test');
require_once $argv[1] . '/backend/config/app.php';
$pdo = db(true);
$call = $pdo->prepare('CALL sp_create_booking(2, 3, 1, 1, "", "harian", "2027-08-10", "09:00:00", "2027-08-12", "09:00:00", "qris", "Concurrency worker", "", "", 0, @sc, @msg, @bid, @bcode)');
$call->execute();
$call->closeCursor();
$res = $pdo->query('SELECT @sc AS sc, @msg AS msg')->fetch();
echo json_encode($res);
PHP;

$root = dirname(__DIR__);
$tmpWorker = sys_get_temp_dir() . '/drivex_conc_worker.php';
file_put_contents($tmpWorker, "<?php\n" . $workerCode);

// Clean previous test dates
db()->exec("DELETE FROM bookings WHERE pickup_date = '2027-08-10' AND item_id = 3");

$p1 = proc_open('php ' . escapeshellarg($tmpWorker) . ' ' . escapeshellarg($root), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
$p2 = proc_open('php ' . escapeshellarg($tmpWorker) . ' ' . escapeshellarg($root), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);

$o1 = stream_get_contents($pipes1[1]);
$o2 = stream_get_contents($pipes2[1]);
proc_close($p1);
proc_close($p2);
@unlink($tmpWorker);

$r1 = json_decode((string) $o1, true) ?: [];
$r2 = json_decode((string) $o2, true) ?: [];
$codes = [(int) ($r1['sc'] ?? 0), (int) ($r2['sc'] ?? 0)];
sort($codes);

assert_equals([201, 409], $codes, 'Exactly 1 concurrent session succeeds (201) and 1 gets conflict (409) without double-booking');
