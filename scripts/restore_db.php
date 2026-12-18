<?php
declare(strict_types=1);
/**
 * Restore & Integrity Verification into Isolated Database (Features 75, 81)
 */
require_once dirname(__DIR__) . '/backend/config/env.php';
load_app_env();

$root = dirname(__DIR__);
$backups = glob($root . '/storage/backups/backup_*.sql');
if (empty($backups)) {
    fwrite(STDERR, "No backup files found. Run scripts/backup_db.php first.\n");
    exit(1);
}
rsort($backups);
$latest = $backups[0];

$host = env_val('DB_HOST', '127.0.0.1');
$port = env_val('DB_PORT', '3306');
$srcDb = env_val('DB_NAME', 'rentall_db');
$verifyDb = $srcDb . '_verify';
$user = env_val('DB_ADMIN_USER', 'root');
$pass = env_val('DB_ADMIN_PASS', '');

$pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("DROP DATABASE IF EXISTS `{$verifyDb}`");
$pdo->exec("CREATE DATABASE `{$verifyDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$mysqlBin = 'C:\\xampp\\mysql\\bin\\mysql.exe';
if (!file_exists($mysqlBin)) $mysqlBin = 'mysql';
$passOpt = $pass !== '' ? ' --password=' . escapeshellarg($pass) : '';
$cmd = sprintf('"%s" --host=%s --port=%s --user=%s%s %s < "%s"',
    $mysqlBin, escapeshellarg($host), escapeshellarg($port), escapeshellarg($user), $passOpt, escapeshellarg($verifyDb), $latest);
exec($cmd, $out, $code);
if ($code !== 0) {
    fwrite(STDERR, "Restore failed (code={$code}).\n");
    exit(1);
}

$srcTables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$srcDb}'")->fetchColumn();
$dstTables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$verifyDb}'")->fetchColumn();
$srcBookings = (int) $pdo->query("SELECT COUNT(*) FROM `{$srcDb}`.bookings")->fetchColumn();
$dstBookings = (int) $pdo->query("SELECT COUNT(*) FROM `{$verifyDb}`.bookings")->fetchColumn();

echo "Restored {$latest} -> {$verifyDb}\n";
echo "Tables: source={$srcTables}, restored={$dstTables}\n";
echo "Bookings: source={$srcBookings}, restored={$dstBookings}\n";
if ($srcTables !== $dstTables || $srcBookings !== $dstBookings) {
    exit(1);
}
$pdo->exec("DROP DATABASE `{$verifyDb}`");
echo "Restore verification PASSED!\n";
