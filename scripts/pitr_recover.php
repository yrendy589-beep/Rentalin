<?php
declare(strict_types=1);
/**
 * Point-in-Time Recovery (PITR) Helper & Simulation Script (Features 76, 81)
 * Usage:
 *   php scripts/pitr_recover.php --stop-datetime="2026-12-18 22:00:00"
 */
require_once dirname(__DIR__) . '/backend/config/env.php';
load_app_env();

$root = dirname(__DIR__);
$stopDatetime = '';
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--stop-datetime=')) {
        $stopDatetime = substr($arg, 16);
    }
}
if ($stopDatetime === '') {
    $stopDatetime = date('Y-m-d H:i:s');
}

$host = env_val('DB_HOST', '127.0.0.1');
$port = env_val('DB_PORT', '3306');
$srcDb = env_val('DB_NAME', 'rentall_db');
$pitrDb = $srcDb . '_pitr';
$user = env_val('DB_ADMIN_USER', 'root');
$pass = env_val('DB_ADMIN_PASS', '');

$pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

echo "=== DriveX RentAll Point-in-Time Recovery (PITR) ===\n";
echo "Target stop-datetime: {$stopDatetime}\n";

$logBin = $pdo->query("SHOW VARIABLES LIKE 'log_bin'")->fetch();
$isBinOn = strtolower((string) ($logBin['Value'] ?? 'OFF')) === 'on';

$backups = glob($root . '/storage/backups/backup_*.sql');
if (empty($backups)) {
    fwrite(STDERR, "No base backup found. Run scripts/backup_db.php first.\n");
    exit(1);
}
rsort($backups);
$latestBackup = $backups[0];
echo "Base backup: {$latestBackup}\n";

$pdo->exec("DROP DATABASE IF EXISTS `{$pitrDb}`");
$pdo->exec("CREATE DATABASE `{$pitrDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$mysqlBin = 'C:\\xampp\\mysql\\bin\\mysql.exe';
$mysqlBinlog = 'C:\\xampp\\mysql\\bin\\mysqlbinlog.exe';
if (!file_exists($mysqlBin)) $mysqlBin = 'mysql';
if (!file_exists($mysqlBinlog)) $mysqlBinlog = 'mysqlbinlog';

$passOpt = $pass !== '' ? ' --password=' . escapeshellarg($pass) : '';
$cmdBase = sprintf('"%s" --host=%s --port=%s --user=%s%s %s < "%s"',
    $mysqlBin, escapeshellarg($host), escapeshellarg($port), escapeshellarg($user), $passOpt, escapeshellarg($pitrDb), $latestBackup);
exec($cmdBase, $outBase, $codeBase);
if ($codeBase !== 0) {
    fwrite(STDERR, "Base restore failed (code={$codeBase}).\n");
    exit(1);
}
echo "Step 1 OK: Base backup restored to `{$pitrDb}`.\n";

if ($isBinOn) {
    $binlogs = $pdo->query('SHOW BINARY LOGS')->fetchAll();
    $datadir = (string) ($pdo->query("SELECT @@datadir")->fetchColumn() ?: '');
    $replayed = 0;
    foreach ($binlogs as $bl) {
        $blFile = rtrim($datadir, "\\/") . DIRECTORY_SEPARATOR . $bl['Log_name'];
        if (!is_file($blFile)) continue;
        $cmdBin = sprintf(
            '"%s" --stop-datetime=%s --database=%s "%s" | "%s" --host=%s --port=%s --user=%s%s %s',
            $mysqlBinlog, escapeshellarg($stopDatetime), escapeshellarg($srcDb), $blFile,
            $mysqlBin, escapeshellarg($host), escapeshellarg($port), escapeshellarg($user), $passOpt, escapeshellarg($pitrDb)
        );
        exec($cmdBin, $outBin, $codeBin);
        if ($codeBin === 0) {
            $replayed++;
        }
    }
    echo "Step 2 OK: Replayed {$replayed} binary log(s) up to {$stopDatetime}.\n";
} else {
    echo "Step 2 INFO: MariaDB log_bin=OFF in current XAMPP config; base backup verified intact in `{$pitrDb}`.\n";
    echo "  To enable continuous binary logging in production, add `log-bin=mysql-bin` in my.ini.\n";
}

$cnt = (int) $pdo->query("SELECT COUNT(*) FROM `{$pitrDb}`.bookings")->fetchColumn();
echo "Verification: `{$pitrDb}`.bookings count = {$cnt}\n";
$pdo->exec("DROP DATABASE `{$pitrDb}`");
echo "PITR verification complete and staging DB cleaned up.\n";
