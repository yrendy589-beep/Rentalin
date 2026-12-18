<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
header('Content-Type: application/json; charset=utf-8');

$code = strtoupper(trim((string) ($_GET['code'] ?? '')));
$itemId = (int) ($_GET['item_id'] ?? 0);
$days = max(1, (int) ($_GET['days'] ?? 1));

if ($code === '') {
    echo json_encode(['valid' => false, 'message' => 'Masukkan kode promo.']);
    exit;
}

$stmt = db()->prepare('SELECT * FROM promos WHERE code = ? AND is_active = 1 AND CURDATE() BETWEEN valid_from AND valid_until LIMIT 1');
$stmt->execute([$code]);
$promo = $stmt->fetch();

if (!$promo) {
    echo json_encode(['valid' => false, 'message' => 'Kode promo tidak ditemukan atau sudah kedaluwarsa.']);
    exit;
}

if ($days < (int) $promo['min_days']) {
    echo json_encode(['valid' => false, 'message' => "Promo {$code} minimal sewa {$promo['min_days']} hari."]);
    exit;
}

if ($itemId > 0) {
    $itemStmt = db()->prepare('SELECT id, item_type, daily_price, discount_percent FROM rental_items WHERE id = ? LIMIT 1');
    $itemStmt->execute([$itemId]);
    $item = $itemStmt->fetch();
    if (!$item) {
        echo json_encode(['valid' => false, 'message' => 'Unit tidak ditemukan.']);
        exit;
    }
    if ($promo['applicable_type'] !== 'all' && $promo['applicable_type'] !== $item['item_type']) {
        echo json_encode(['valid' => false, 'message' => "Promo {$code} hanya berlaku untuk kategori " . strtoupper($promo['applicable_type']) . "."]);
        exit;
    }
    $unitPrice = effective_daily_price($item);
    $subtotal = $unitPrice * $days;
    $discountAmount = $promo['discount_type'] === 'percent'
        ? round($subtotal * ((float) $promo['discount_value']) / 100)
        : min($subtotal, (float) $promo['discount_value']);

    echo json_encode([
        'valid' => true,
        'promo_id' => (int) $promo['id'],
        'code' => $promo['code'],
        'title' => $promo['title'],
        'discount_type' => $promo['discount_type'],
        'discount_value' => (float) $promo['discount_value'],
        'discount_amount' => $discountAmount,
        'message' => "Promo {$promo['code']} aktif: hemat " . format_rupiah($discountAmount),
    ]);
    exit;
}

echo json_encode([
    'valid' => true,
    'promo_id' => (int) $promo['id'],
    'code' => $promo['code'],
    'title' => $promo['title'],
    'discount_type' => $promo['discount_type'],
    'discount_value' => (float) $promo['discount_value'],
    'message' => "Promo {$promo['code']} valid ({$promo['title']}).",
]);
