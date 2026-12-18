<?php
declare(strict_types=1);
/**
 * Load & Query Cache Benchmark Test (Features 78, 115)
 * Simulates repeated catalog & dashboard reads and measures response time before/after cache.
 */
require_once __DIR__ . '/_test_bootstrap.php';

echo "--- Load & Cache Performance Test (Feature 78 & 115) ---\n";
$pdo = db();
$iterations = 100;

// 1. Uncached DB view queries
$t0 = microtime(true);
$errors = 0;
for ($i = 0; $i < $iterations; $i++) {
    try {
        $pdo->query('SELECT * FROM v_public_catalog ORDER BY is_featured DESC LIMIT 12')->fetchAll();
    } catch (Throwable) {
        $errors++;
    }
}
$uncachedMs = round((microtime(true) - $t0) * 1000, 2);
$uncachedAvg = round($uncachedMs / $iterations, 3);

// 2. Cached query store (Feature 115)
cache_invalidate_tag('load_test');
$payload = $pdo->query('SELECT * FROM v_dashboard_kpi LIMIT 1')->fetch();
cache_set('load_test_kpi', $payload, 120, 'load_test');

$t1 = microtime(true);
for ($i = 0; $i < $iterations; $i++) {
    $hit = cache_get('load_test_kpi');
    if ($hit === null) {
        $errors++;
    }
}
$cachedMs = round((microtime(true) - $t1) * 1000, 2);
$cachedAvg = round($cachedMs / $iterations, 3);

// 3. Cache invalidation verification
cache_invalidate_tag('load_test');
$afterInv = cache_get('load_test_kpi');

echo "  Uncached {$iterations}x catalog queries: total={$uncachedMs}ms (avg={$uncachedAvg}ms/req)\n";
echo "  Cached   {$iterations}x KPI lookups    : total={$cachedMs}ms (avg={$cachedAvg}ms/req)\n";

assert_equals(0, $errors, 'Zero database errors across 200 load requests');
assert_true($uncachedAvg < 50.0, "Average uncached catalog query < 50ms (actual={$uncachedAvg}ms)");
assert_equals(null, $afterInv, 'Cache invalidation removes tagged entries immediately');
