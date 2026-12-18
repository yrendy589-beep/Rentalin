<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

/**
 * Koneksi PDO ke database MariaDB/MySQL dengan akun hak minimum (Feature 19, 58, 142).
 */
function db(bool $forceReconnect = false): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO && !$forceReconnect) {
        return $pdo;
    }

    $host = env_val('DB_HOST', '127.0.0.1');
    $port = env_val('DB_PORT', '3306');
    $dbname = env_val('DB_NAME', 'rentall_db');
    $user = env_val('DB_USER', 'rentall_app');
    $pass = env_val('DB_PASS', 'RentallApp#2026!');

    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
    } catch (PDOException $e) {
        // Fallback to admin account only if least-privilege account hasn't been provisioned yet
        $adminUser = env_val('DB_ADMIN_USER', '');
        $adminPass = env_val('DB_ADMIN_PASS', '');
        if ($adminUser !== '' && $adminUser !== $user) {
            try {
                $pdo = new PDO($dsn, $adminUser, $adminPass, $options);
                return $pdo;
            } catch (PDOException) {
            }
        }
        http_response_code(500);
        die('Koneksi database gagal. Pastikan MySQL aktif dan installer sudah dijalankan.');
    }

    return $pdo;
}

/**
 * Koneksi read-only (hanya akses VIEW) untuk laporan aman & Text-to-SQL AI (Features 19, 111, 120).
 */
function db_readonly(): PDO
{
    static $ro = null;
    if ($ro instanceof PDO) {
        return $ro;
    }

    $host = env_val('DB_HOST', '127.0.0.1');
    $port = env_val('DB_PORT', '3306');
    $dbname = env_val('DB_NAME', 'rentall_db');
    $user = env_val('DB_READONLY_USER', 'rentall_readonly');
    $pass = env_val('DB_READONLY_PASS', 'RentallRead#2026!');

    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
    $ro = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $ro;
}

/**
 * Koneksi salinan baca (Read Replica) opsional dengan fallback & pengukuran jeda replikasi (Feature 116).
 */
function db_replica(): PDO
{
    static $rep = null;
    if ($rep instanceof PDO) {
        return $rep;
    }

    $repHost = env_val('DB_REPLICA_HOST', '');
    $repPort = env_val('DB_REPLICA_PORT', env_val('DB_PORT', '3306'));
    if ($repHost === '') {
        $rep = db_readonly();
        return $rep;
    }

    $dbname = env_val('DB_NAME', 'rentall_db');
    $user = env_val('DB_READONLY_USER', 'rentall_readonly');
    $pass = env_val('DB_READONLY_PASS', 'RentallRead#2026!');
    $dsn = "mysql:host={$repHost};port={$repPort};dbname={$dbname};charset=utf8mb4";

    try {
        $rep = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException) {
        $rep = db_readonly();
    }
    return $rep;
}

function check_replication_lag(): array
{
    $repHost = env_val('DB_REPLICA_HOST', '');
    $t0 = microtime(true);
    if ($repHost === '') {
        db_readonly()->query('SELECT 1');
        return [
            'configured' => false,
            'mode' => 'single_instance_readonly_fallback',
            'seconds_behind_master' => 0,
            'probe_ms' => round((microtime(true) - $t0) * 1000, 2),
        ];
    }
    try {
        $status = db_replica()->query('SHOW SLAVE STATUS')->fetch();
        return [
            'configured' => true,
            'mode' => 'master_replica',
            'slave_io_running' => $status['Slave_IO_Running'] ?? 'Unknown',
            'slave_sql_running' => $status['Slave_SQL_Running'] ?? 'Unknown',
            'seconds_behind_master' => isset($status['Seconds_Behind_Master']) ? (int) $status['Seconds_Behind_Master'] : null,
            'probe_ms' => round((microtime(true) - $t0) * 1000, 2),
        ];
    } catch (Throwable $e) {
        return ['configured' => true, 'mode' => 'error', 'error' => $e->getMessage()];
    }
}

/**
 * Jalankan query terparameter sekaligus pantau query lambat (> threshold ms) (Feature 74).
 */
function db_timed_fetch_all(string $sql, array $params = [], float $thresholdMs = 150.0, string $page = ''): array
{
    $t0 = microtime(true);
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $ms = (microtime(true) - $t0) * 1000.0;

    if ($ms >= $thresholdMs) {
        try {
            $hash = hash('sha256', $sql);
            $ins = db()->prepare('INSERT INTO slow_query_logs (query_hash, sql_text, duration_ms, page) VALUES (?, ?, ?, ?)');
            $ins->execute([$hash, substr($sql, 0, 2000), round($ms, 2), $page ?: ($_SERVER['PHP_SELF'] ?? 'cli')]);
        } catch (Throwable) {
        }
    }
    return $rows;
}
