<?php
declare(strict_types=1);
require_once __DIR__ . '/_api_bootstrap.php';

$user = api_authenticate(true);
if (!has_permission('ops.manage', $user) && ($user['role'] ?? '') !== 'admin') {
    api_json(403, ['error' => 'Forbidden: hanya pengelola yang dapat mengakses status kesehatan sistem']);
}

$pdo = db();
$dbOk = true;
try {
    $pdo->query('SELECT 1');
} catch (Throwable) {
    $dbOk = false;
}

$lastJob = $pdo->query('SELECT job_type, status, finished_at FROM background_jobs ORDER BY id DESC LIMIT 1')->fetch();

api_json($dbOk ? 200 : 503, [
    'status' => $dbOk ? 'healthy' : 'degraded',
    'env' => env_val('APP_ENV', 'dev'),
    'database_connected' => $dbOk,
    'free_disk_mb' => round((disk_free_space(__DIR__) ?: 0) / 1048576, 1),
    'last_job' => $lastJob ?: null,
    'checked_at' => gmdate('c'),
]);
