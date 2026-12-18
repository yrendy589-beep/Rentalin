<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$user = require_login();
$attId = (int) ($_GET['id'] ?? 0);
$verReq = (int) ($_GET['ver'] ?? 0);

$stmt = db()->prepare('
    SELECT a.*, b.user_id AS booking_owner
    FROM booking_attachments a
    JOIN bookings b ON b.id = a.booking_id
    WHERE a.id = ? LIMIT 1
');
$stmt->execute([$attId]);
$att = $stmt->fetch();

if (!$att || ((int) $att['booking_owner'] !== (int) $user['id'] && !is_admin())) {
    http_response_code(403);
    die('Akses berkas ditolak.');
}

$storedName = $att['stored_name'];
if ($verReq > 0) {
    $vStmt = db()->prepare('SELECT stored_name FROM file_versions WHERE attachment_id = ? AND version_no = ? LIMIT 1');
    $vStmt->execute([$attId, $verReq]);
    $vName = $vStmt->fetchColumn();
    if ($vName !== false) {
        $storedName = (string) $vName;
    }
}

$path = dirname(__DIR__, 2) . '/storage/uploads/' . basename($storedName);
if (!is_file($path)) {
    http_response_code(404);
    die('Berkas tidak ditemukan.');
}

header('Content-Type: ' . $att['mime_type']);
header('Content-Disposition: inline; filename="' . basename($att['original_name']) . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
