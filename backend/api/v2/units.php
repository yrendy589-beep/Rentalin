<?php
declare(strict_types=1);
require_once __DIR__ . '/../_api_bootstrap.php';

/**
 * REST API v2 (Feature 139 - Versioned envelope + multi-currency conversion without breaking v1)
 */
api_authenticate(false);
$pdo = db();

$curr = in_array($_GET['currency'] ?? 'IDR', ['IDR', 'USD', 'SGD'], true) ? $_GET['currency'] : 'IDR';
$rateStmt = $pdo->prepare('SELECT rate_to_idr FROM currency_rates WHERE currency_code = ? AND CURDATE() BETWEEN valid_from AND valid_until LIMIT 1');
$rateStmt->execute([$curr]);
$rate = (float) ($rateStmt->fetchColumn() ?: 1.0);

$rows = $pdo->query('SELECT id, item_type, name, slug, category_name, brand_name, city, effective_price, status FROM v_public_catalog ORDER BY id ASC')->fetchAll();
foreach ($rows as &$r) {
    $r['price_idr'] = (float) $r['effective_price'];
    $r['converted_price'] = round(((float) $r['effective_price']) / $rate, 2);
    $r['currency'] = $curr;
}

api_json(200, [
    'api_version' => 'v2',
    'meta' => [
        'count' => count($rows),
        'currency' => $curr,
        'exchange_rate_to_idr' => $rate,
        'timestamp' => gmdate('c'),
    ],
    'data' => $rows,
]);
