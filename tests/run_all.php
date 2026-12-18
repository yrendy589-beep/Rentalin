<?php
declare(strict_types=1);
/**
 * Single-Command Test Runner (CI Entrypoint - Feature 165)
 * Runs all test suites against isolated rentall_test_db.
 */

$suites = [
    __DIR__ . '/db_routines_test.php',
    __DIR__ . '/rbac_test.php',
    __DIR__ . '/security_test.php',
    __DIR__ . '/api_contract_test.php',
    __DIR__ . '/concurrency_test.php',
    __DIR__ . '/e2e_flow_test.php',
    __DIR__ . '/load_test.php',
];

$totalPassed = 0;
$totalFailed = 0;

echo "==========================================================\n";
echo " DriveX RentAll Enterprise - Automated CI Test Suite\n";
echo "==========================================================\n";

foreach ($suites as $file) {
    $out = [];
    $code = 0;
    exec('php ' . escapeshellarg($file), $out, $code);
    foreach ($out as $line) {
        echo $line . "\n";
        if (str_contains($line, '[PASS]')) $totalPassed++;
        if (str_contains($line, '[FAIL]')) $totalFailed++;
    }
    if ($code !== 0) {
        $totalFailed++;
    }
}

echo "==========================================================\n";
echo " SUMMARY: PASSED={$totalPassed}, FAILED={$totalFailed}\n";
echo "==========================================================\n";

exit($totalFailed > 0 ? 1 : 0);
