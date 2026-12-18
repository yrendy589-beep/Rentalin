<?php
declare(strict_types=1);

putenv('APP_ENV=test');
$_ENV['APP_ENV'] = 'test';

require_once dirname(__DIR__) . '/backend/config/app.php';

$GLOBALS['_test_passed'] = 0;
$GLOBALS['_test_failed'] = 0;

register_shutdown_function(function (): void {
    if (($GLOBALS['_test_failed'] ?? 0) > 0) {
        exit(1);
    }
});

function assert_true(bool $cond, string $msg): void
{
    if ($cond) {
        $GLOBALS['_test_passed']++;
        echo "  [PASS] {$msg}\n";
    } else {
        $GLOBALS['_test_failed']++;
        echo "  [FAIL] {$msg}\n";
    }
}

function assert_equals(mixed $expected, mixed $actual, string $msg): void
{
    if ($expected == $actual) {
        $GLOBALS['_test_passed']++;
        echo "  [PASS] {$msg}\n";
    } else {
        $GLOBALS['_test_failed']++;
        echo "  [FAIL] {$msg} (expected=" . var_export($expected, true) . ", actual=" . var_export($actual, true) . ")\n";
    }
}
