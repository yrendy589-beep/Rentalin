<?php
declare(strict_types=1);
require_once __DIR__ . '/../_api_bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($method === 'GET') {
    api_authenticate(false);
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM v_public_catalog WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            api_json(404, ['error' => 'Unit not found']);
        }
        api_json(200, $row);
    }
    $type = $_GET['type'] ?? '';
    if (in_array($type, ['mobil', 'motor', 'hp'], true)) {
        $stmt = $pdo->prepare('SELECT * FROM v_public_catalog WHERE item_type = ? ORDER BY id ASC');
        $stmt->execute([$type]);
        api_json(200, ['items' => $stmt->fetchAll()]);
    }
    $rows = $pdo->query('SELECT * FROM v_public_catalog ORDER BY id ASC')->fetchAll();
    api_json(200, ['items' => $rows]);
}

$user = api_authenticate(true);
if (!has_permission('master.manage', $user)) {
    api_json(403, ['error' => 'Forbidden: memerlukan izin master.manage']);
}

$body = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];

if ($method === 'POST') {
    $name = trim((string) ($body['name'] ?? ''));
    $type = in_array($body['item_type'] ?? '', ['mobil', 'motor', 'hp'], true) ? $body['item_type'] : '';
    $price = (float) ($body['daily_price'] ?? 0);
    if ($name === '' || $type === '' || $price <= 0) {
        api_json(400, ['error' => 'Bad Request: name, item_type (mobil/motor/hp), dan daily_price > 0 wajib diisi']);
    }
    $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)) . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    $catId = $type === 'mobil' ? 1 : ($type === 'motor' ? 4 : 6);
    $pdo->prepare('INSERT INTO rental_items (category_id, brand_id, location_id, item_type, name, slug, plate_or_imei, year, color, spec_one, spec_two, daily_price, deposit_amount, image, description) VALUES (?, 1, 1, ?, ?, ?, ?, 2025, "Hitam", "Standar", "Otomatis", ?, 300000, "assets/images/items/car-city.png", ?)')
        ->execute([$catId, $type, $name, $slug, strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)), $price, $body['description'] ?? $name]);
    $newId = (int) $pdo->lastInsertId();
    api_json(201, ['id' => $newId, 'slug' => $slug, 'message' => 'Unit created']);
}

if ($method === 'PUT' && $id > 0) {
    $chk = $pdo->prepare('SELECT id FROM rental_items WHERE id = ? AND deleted_at IS NULL');
    $chk->execute([$id]);
    if (!$chk->fetch()) {
        api_json(404, ['error' => 'Unit not found']);
    }
    $price = (float) ($body['daily_price'] ?? 0);
    if ($price <= 0) {
        api_json(400, ['error' => 'Bad Request: daily_price > 0 wajib diisi']);
    }
    $pdo->prepare('UPDATE rental_items SET daily_price = ?, version_no = version_no + 1 WHERE id = ?')->execute([$price, $id]);
    api_json(200, ['id' => $id, 'daily_price' => $price, 'message' => 'Unit updated']);
}

if ($method === 'DELETE' && $id > 0) {
    $stmt = $pdo->prepare('UPDATE rental_items SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        api_json(404, ['error' => 'Unit not found']);
    }
    api_json(200, ['id' => $id, 'message' => 'Unit soft-deleted']);
}

api_json(400, ['error' => 'Unsupported method or missing ID']);
