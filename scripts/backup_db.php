<?php
declare(strict_types=1);
/**
 * Scheduled Logical Backup & Verification Script (Features 75, 81)
 */
require_once dirname(__DIR__) . '/backend/config/env.php';
load_app_env();

$root = dirname(__DIR__);
$backupDir = $root . '/storage/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}

$host = env_val('DB_HOST', '127.0.0.1');
$port = env_val('DB_PORT', '3306');
$dbName = env_val('DB_NAME', 'rentall_db');
$user = env_val('DB_ADMIN_USER', 'root');
$pass = env_val('DB_ADMIN_PASS', '');

$mysqldump = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';
if (!file_exists($mysqldump)) {
    $mysqldump = 'mysqldump';
}

$file = $backupDir . '/backup_' . $dbName . '_' . date('Ymd_His') . '.sql';
$passOpt = $pass !== '' ? ' --password=' . escapeshellarg($pass) : '';
$cmd = sprintf('"%s" --host=%s --port=%s --user=%s%s --routines --triggers --events --single-transaction %s > "%s"',
    $mysqldump, escapeshellarg($host), escapeshellarg($port), escapeshellarg($user), $passOpt, escapeshellarg($dbName), $file);

exec($cmd, $out, $code);
if ($code !== 0 || !file_exists($file) || filesize($file) < 1000) {
    fwrite(STDERR, "Backup failed (code={$code}).\n");
    exit(1);
}
echo "Backup created: {$file} (" . round(filesize($file) / 1024, 1) . " KB)\n";
