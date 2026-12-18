<?php
declare(strict_types=1);
require_once __DIR__ . '/../_api_bootstrap.php';

$user = api_authenticate(true);
$pdo = db();
$uid = (int) $user['id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($method === 'GET') {
    $isSuper = has_permission('booking.view_all', $user);
    $isBranch = has_permission('booking.view_branch', $user);
    $orgId = (int) ($user['organization_id'] ?? 1);
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM v_customer_bookings WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) api_json(404, ['error' => 'Booking not found']);
        if (!$isSuper && !($isBranch && (int) $row['organization_id'] === $orgId) && (int) $row['user_id'] !== $uid) {
            api_json(403, ['error' => 'Forbidden']);
        }
        api_json(200, $row);
    }
    if ($isSuper) {
        $rows = $pdo->query('SELECT * FROM v_customer_bookings ORDER BY id DESC LIMIT 50')->fetchAll();
    } elseif ($isBranch) {
        $stmt = $pdo->prepare('SELECT * FROM v_customer_bookings WHERE organization_id = ? ORDER BY id DESC LIMIT 50');
        $stmt->execute([$orgId]);
        $rows = $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare('SELECT * FROM v_customer_bookings WHERE user_id = ? ORDER BY id DESC');
        $stmt->execute([$uid]);
        $rows = $stmt->fetchAll();
    }
    api_json(200, ['bookings' => $rows]);
}

if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
    $itemId = (int) ($body['item_id'] ?? 0);
    $pickup = trim((string) ($body['pickup_date'] ?? ''));
    $dropoff = trim((string) ($body['dropoff_date'] ?? ''));
    $idem = trim((string) ($body['idempotency_key'] ?? ''));
    if ($itemId <= 0 || $pickup === '' || $dropoff === '') {
        api_json(400, ['error' => 'Bad Request: item_id, pickup_date, dropoff_date wajib diisi']);
    }
    $call = $pdo->prepare('CALL sp_create_booking(?, ?, 1, 1, ?, "harian", ?, "09:00:00", ?, "09:00:00", "qris", "API Booking", ?, "", 0, @sc, @msg, @bid, @bcode)');
    $call->execute([$uid, $itemId, $body['promo_code'] ?? '', $pickup, $dropoff, $idem]);
    $call->closeCursor();
    $res = $pdo->query('SELECT @sc AS status_code, @msg AS message, @bid AS booking_id, @bcode AS booking_code')->fetch();
    $sc = (int) $res['status_code'];
    api_json($sc === 201 || $sc === 200 ? $sc : 400, $res);
}

api_json(400, ['error' => 'Unsupported method']);
