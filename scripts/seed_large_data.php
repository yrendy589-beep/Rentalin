<?php
declare(strict_types=1);
/**
 * 50,000+ Row Partitioned Data Generator (Features 72, 114)
 */
require_once dirname(__DIR__) . '/backend/config/app.php';

$pdo = db();
$target = 50000;
$existing = (int) $pdo->query('SELECT COUNT(*) FROM telemetry_logs')->fetchColumn();
if ($existing >= $target) {
    echo "telemetry_logs already has {$existing} rows (>= {$target}).\n";
    exit(0);
}

$need = $target - $existing;
echo "Generating {$need} rows into partitioned telemetry_logs...\n";
$t0 = microtime(true);
$events = ['catalog_view', 'detail_view', 'search_fulltext', 'api_units_get', 'availability_check'];
$dates = ['2026-05-15 10:00:00', '2026-10-15 14:30:00', '2026-12-15 18:00:00', '2027-03-10 09:15:00'];

$pdo->beginTransaction();
$batchSize = 1000;
for ($i = 0; $i < $need; $i += $batchSize) {
    $chunk = min($batchSize, $need - $i);
    $placeholders = [];
    $vals = [];
    for ($j = 0; $j < $chunk; $j++) {
        $placeholders[] = '(?, ?, ?, ?, ?, ?)';
        $vals[] = $events[($i + $j) % 5];
        $vals[] = (($i + $j) % 4) + 1;
        $vals[] = (($i + $j) % 13) + 1;
        $vals[] = 5 + (($i + $j) % 95);
        $vals[] = '{"source":"seed"}';
        $vals[] = $dates[($i + $j) % 4];
    }
    $sql = 'INSERT INTO telemetry_logs (event_type, user_id, item_id, duration_ms, meta_json, created_at) VALUES ' . implode(',', $placeholders);
    $pdo->prepare($sql)->execute($vals);
}
$pdo->commit();

$total = (int) $pdo->query('SELECT COUNT(*) FROM telemetry_logs')->fetchColumn();
$elapsed = round(microtime(true) - $t0, 2);
echo "Done: {$total} total rows in telemetry_logs ({$elapsed}s).\n";
