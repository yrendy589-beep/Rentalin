<?php
declare(strict_types=1);

/**
 * One-Shot Installer & Versioned Migration Runner (Features 25, 161, 162)
 * Usage:
 *   php scripts/install.php           (installs/upgrades dev env from .env)
 *   php scripts/install.php --env=test (installs/upgrades isolated test DB from .env.test)
 */

$root = dirname(__DIR__);
$envArg = 'dev';
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--env=')) {
        $envArg = substr($arg, 6);
    }
}

$envFile = $envArg === 'test' ? $root . '/.env.test' : $root . '/.env';
if (!file_exists($envFile)) {
    $envFile = $root . '/.env.example';
}

$env = [];
foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
        continue;
    }
    [$k, $v] = explode('=', $line, 2);
    $env[trim($k)] = trim($v);
}

$host = $env['DB_HOST'] ?? '127.0.0.1';
$port = $env['DB_PORT'] ?? '3306';
$dbName = $env['DB_NAME'] ?? 'rentall_db';
$adminUser = $env['DB_ADMIN_USER'] ?? 'root';
$adminPass = $env['DB_ADMIN_PASS'] ?? '';

echo "=== DriveX RentAll Enterprise Installer (env={$envArg}, db={$dbName}) ===\n";

$pdo = new PDO(
    "mysql:host={$host};port={$port};charset=utf8mb4",
    $adminUser,
    $adminPass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$dbName}`");

// Enable event scheduler if permitted
try {
    $pdo->exec("SET GLOBAL event_scheduler = ON");
} catch (Throwable $e) {
    echo "[WARN] Could not enable event_scheduler globally: {$e->getMessage()}\n";
}

// Migration tracking table
$pdo->exec("
    CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `version` VARCHAR(100) PRIMARY KEY,
        `checksum` CHAR(64) NOT NULL,
        `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

/**
 * Execute SQL file supporting DELIMITER $$ blocks cleanly via PDO.
 */
function executeSqlScript(PDO $pdo, string $sql, string $dbName): void
{
    $sql = str_replace('rentall_db', $dbName, $sql);
    $delimiter = ';';
    $buffer = '';
    $lines = preg_split("/\r\n|\n|\r/", $sql);

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        if (preg_match('/^DELIMITER\s+(.+)$/i', $trimmed, $m)) {
            $delimiter = trim($m[1]);
            continue;
        }
        $buffer .= $line . "\n";
        if (str_ends_with(rtrim($buffer), $delimiter)) {
            $stmt = substr(rtrim($buffer), 0, -strlen($delimiter));
            $buffer = '';
            $stmt = trim($stmt);
            if ($stmt !== '') {
                $pdo->exec($stmt);
            }
        }
    }
    if (trim($buffer) !== '') {
        $pdo->exec(trim($buffer));
    }
}

// Check if base seed data is needed (e.g. fresh DB without users)
$userCount = (int) ($pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$dbName}' AND table_name = 'users'")->fetchColumn());
$needBaseSeed = false;
if ($userCount === 0) {
    $needBaseSeed = true;
}

$migrations = glob($root . '/database/migrations/*.sql');
sort($migrations);

foreach ($migrations as $file) {
    $version = basename($file);
    $sql = file_get_contents($file);
    $checksum = hash('sha256', $sql);

    $chk = $pdo->prepare('SELECT checksum FROM schema_migrations WHERE version = ?');
    $chk->execute([$version]);
    $existing = $chk->fetchColumn();

    if ($existing === $checksum) {
        echo "[SKIP] {$version} (already applied)\n";
        continue;
    }

    echo "[RUN ] {$version} ... ";
    executeSqlScript($pdo, $sql, $dbName);

    // If this is 001 and users table is empty, import base seed from schema.sql seed section
    if ($version === '001_base_tables.sql') {
        $cnt = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($cnt === 0 && file_exists($root . '/database/schema.sql')) {
            $schemaSql = file_get_contents($root . '/database/schema.sql');
            $pos = strpos($schemaSql, '-- SEED DATA');
            if ($pos !== false) {
                $seedSql = substr($schemaSql, $pos);
                executeSqlScript($pdo, $seedSql, $dbName);
                echo "(base seed loaded) ";
            }
        }
    }

    $pdo->prepare('INSERT INTO schema_migrations (version, checksum) VALUES (?, ?) ON DUPLICATE KEY UPDATE checksum = VALUES(checksum), applied_at = NOW()')
        ->execute([$version, $checksum]);
    echo "OK\n";
}

// Ensure storage directories exist
foreach (['storage/uploads', 'storage/backups', 'storage/logs', 'storage/cache'] as $dir) {
    $path = $root . '/' . $dir;
    if (!is_dir($path)) {
        mkdir($path, 0775, true);
    }
}

// Seed initial TF-IDF semantic embeddings for all items
$items = $pdo->query('SELECT id, item_type, name, spec_one, spec_two, description FROM rental_items')->fetchAll();
$stopwords = ['dan', 'yang', 'untuk', 'dengan', 'di', 'ke', 'dari', 'atau', 'ini', 'itu', 'pada', 'super', 'sangat'];
$insEmb = $pdo->prepare('INSERT INTO item_embeddings (item_id, model_version, vector_json) VALUES (?, "tfidf-v1", ?) ON DUPLICATE KEY UPDATE vector_json = VALUES(vector_json)');
foreach ($items as $it) {
    $text = strtolower($it['item_type'] . ' ' . $it['name'] . ' ' . $it['spec_one'] . ' ' . $it['spec_two'] . ' ' . $it['description']);
    $tokens = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    $vec = [];
    foreach ($tokens as $tok) {
        if (strlen($tok) < 2 || in_array($tok, $stopwords, true)) {
            continue;
        }
        $vec[$tok] = ($vec[$tok] ?? 0) + 1;
    }
    $norm = sqrt(array_sum(array_map(fn($v) => $v * $v, $vec))) ?: 1;
    foreach ($vec as $k => $v) {
        $vec[$k] = round($v / $norm, 4);
    }
    $insEmb->execute([$it['id'], json_encode($vec)]);
}

$tableCount = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$dbName}' AND table_type = 'BASE TABLE'")->fetchColumn();
$viewCount = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$dbName}' AND table_type = 'VIEW'")->fetchColumn();
echo "=== Install Complete: {$tableCount} tables, {$viewCount} views in {$dbName} ===\n";
