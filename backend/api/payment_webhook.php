<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
header('Content-Type: application/json; charset=utf-8');

/**
 * Payment Provider Webhook Endpoint with HMAC-SHA256 & Idempotency (Feature 98)
 */
$rawBody = file_get_contents('php://input') ?: '';
$sigHeader = $_SERVER['HTTP_X_SIGNATURE'] ?? '';
$secret = env_val('WEBHOOK_HMAC_SECRET', 'drivex-hmac-secret-2026-lampung');
$expectedSig = hash_hmac('sha256', $rawBody, $secret);

if (!is_string($sigHeader) || $sigHeader === '' || !hash_equals($expectedSig, $sigHeader)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid HMAC signature']);
    exit;
}

$data = json_decode($rawBody, true);
$eventId = trim((string) ($data['event_id'] ?? ''));
$bookingCode = trim((string) ($data['booking_code'] ?? ''));
$payStatus = $data['status'] ?? '';

if ($eventId === '' || $bookingCode === '' || !in_array($payStatus, ['pending', 'paid', 'failed', 'expired'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid payload']);
    exit;
}

$pdo = db();
// Idempotent check against duplicate webhook replay
$dup = $pdo->prepare('SELECT id FROM webhook_events WHERE event_id = ? LIMIT 1');
$dup->execute([$eventId]);
if ($dup->fetch()) {
    echo json_encode(['ok' => true, 'message' => 'Event already processed (idempotent)']);
    exit;
}

$bStmt = $pdo->prepare('SELECT id, status, user_id FROM bookings WHERE booking_code = ? LIMIT 1');
$bStmt->execute([$bookingCode]);
$bk = $bStmt->fetch();
if (!$bk) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Booking not found']);
    exit;
}

$pdo->beginTransaction();
$pdo->prepare('INSERT INTO webhook_events (event_id, provider, booking_code, status, payload_json, signature) VALUES (?, "midtrans_sim", ?, ?, ?, ?)')
    ->execute([$eventId, $bookingCode, $payStatus, $rawBody, $sigHeader]);

if ($payStatus === 'paid') {
    $pdo->prepare("UPDATE payments SET payment_status = 'paid', paid_at = NOW() WHERE booking_id = ?")->execute([$bk['id']]);
    $pdo->prepare("UPDATE bookings SET status = 'confirmed' WHERE id = ? AND status = 'pending'")->execute([$bk['id']]);
    create_notification((int) $bk['user_id'], 'booking', "Pembayaran {$bookingCode} Lunas", 'Pembayaran dikonfirmasi melalui webhook.', 'my-bookings.php');
} else {
    $pdo->prepare('UPDATE payments SET payment_status = ? WHERE booking_id = ?')->execute([$payStatus, $bk['id']]);
}
$pdo->commit();

echo json_encode(['ok' => true, 'booking_code' => $bookingCode, 'payment_status' => $payStatus]);
