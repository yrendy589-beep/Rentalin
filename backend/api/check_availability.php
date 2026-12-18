<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
header('Content-Type: application/json; charset=utf-8');

$itemId = (int) ($_GET['item_id'] ?? 0);
$pickup = trim((string) ($_GET['pickup_date'] ?? ''));
$dropoff = trim((string) ($_GET['dropoff_date'] ?? ''));

if ($itemId <= 0 || $pickup === '' || $dropoff === '') {
    echo json_encode(['available' => false, 'message' => 'Tanggal sewa belum lengkap.']);
    exit;
}

if ($dropoff < $pickup) {
    echo json_encode(['available' => false, 'message' => 'Tanggal kembali harus setelah atau sama dengan tanggal ambil.']);
    exit;
}

$itemStmt = db()->prepare('SELECT status, stock_qty FROM rental_items WHERE id = ? AND deleted_at IS NULL LIMIT 1');
$itemStmt->execute([$itemId]);
$item = $itemStmt->fetch();

if (!$item) {
    echo json_encode(['available' => false, 'message' => 'Unit tidak ditemukan.']);
    exit;
}

if ($item['status'] === 'maintenance' || (int) $item['stock_qty'] <= 0) {
    echo json_encode(['available' => false, 'message' => 'Unit sedang dalam perawatan berkala atau stok habis.']);
    exit;
}

$conflictStmt = db()->prepare("
    SELECT COUNT(*) FROM bookings
    WHERE item_id = ?
      AND status IN ('pending', 'confirmed', 'active')
      AND NOT (dropoff_date < ? OR pickup_date > ?)
");
$conflictStmt->execute([$itemId, $pickup, $dropoff]);
$conflicts = (int) $conflictStmt->fetchColumn();

$curUid = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$holdStmt = db()->prepare("
    SELECT COALESCE(SUM(qty), 0) FROM stock_holds
    WHERE item_id = ?
      AND user_id <> ?
      AND released_at IS NULL
      AND expires_at > NOW()
      AND NOT (dropoff_date < ? OR pickup_date > ?)
");
$holdStmt->execute([$itemId, $curUid, $pickup, $dropoff]);
$holds = (int) $holdStmt->fetchColumn();

if (($conflicts + $holds) >= (int) $item['stock_qty']) {
    $msg = $holds > 0
        ? 'Unit sedang ditahan sementara oleh pengguna lain pada tanggal tersebut.'
        : 'Unit sudah dibooking pada rentang tanggal tersebut. Silakan pilih tanggal atau unit lain.';
    echo json_encode(['available' => false, 'message' => $msg]);
    exit;
}

echo json_encode(['available' => true, 'message' => 'Unit tersedia pada tanggal yang dipilih!']);
