<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';
$user = require_login();
$pdo = db();

$code = trim((string) ($_GET['code'] ?? ''));
$stmt = $pdo->prepare('
    SELECT b.*, u.name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
           r.name AS item_name, r.plate_or_imei, r.item_type,
           pl.name AS pickup_loc, dl.name AS dropoff_loc,
           p.payment_method, p.payment_status, p.amount AS pay_amount, p.transaction_ref, p.paid_at
    FROM bookings b
    JOIN users u ON u.id = b.user_id
    JOIN rental_items r ON r.id = b.item_id
    JOIN locations pl ON pl.id = b.pickup_location_id
    JOIN locations dl ON dl.id = b.dropoff_location_id
    LEFT JOIN payments p ON p.booking_id = b.id
    WHERE b.booking_code = ? LIMIT 1
');
$stmt->execute([$code]);
$bk = $stmt->fetch();

if (!$bk || ((int) $bk['user_id'] !== (int) $user['id'] && !is_admin())) {
    http_response_code(403);
    die('Faktur tidak ditemukan atau akses ditolak.');
}

$linesStmt = $pdo->prepare('SELECT * FROM booking_items WHERE booking_id = ? ORDER BY id ASC');
$linesStmt->execute([$bk['id']]);
$lines = $linesStmt->fetchAll();

$verifHash = strtoupper(substr(hash('sha256', $bk['booking_code'] . '|' . $bk['total_price'] . '|' . $bk['created_at']), 0, 16));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Faktur <?= e($bk['booking_code']) ?> — DriveX RentAll</title>
    <style>
        body{font-family:Segoe UI,Arial,sans-serif;color:#0F172A;margin:24px;background:#F8FAFC}
        .sheet{max-width:780px;margin:0 auto;background:#fff;padding:32px;border:1px solid #CBD5E1;border-radius:10px}
        .hdr{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #0F172A;padding-bottom:14px;margin-bottom:18px}
        table{width:100%;border-collapse:collapse;margin:16px 0}
        th,td{border:1px solid #CBD5E1;padding:8px 10px;text-align:left;font-size:13px}
        th{background:#F1F5F9}
        .right{text-align:right}
        .no-print{margin-bottom:14px;text-align:right}
        @media print{body{background:#fff;margin:0}.sheet{border:none;padding:0}.no-print{display:none}}
    </style>
</head>
<body>
<div class="no-print">
    <button onclick="window.print()" style="padding:8px 16px;background:#F5B700;border:none;border-radius:6px;font-weight:700;cursor:pointer;">🖨️ Cetak / Simpan PDF</button>
</div>
<div class="sheet">
    <div class="hdr">
        <div>
            <h1 style="margin:0;font-size:20px;"><?= e(setting('site_name', 'DriveX RentAll')) ?></h1>
            <small><?= e(setting('address')) ?> · <?= e(setting('phone')) ?></small>
        </div>
        <div class="right">
            <strong style="font-size:16px;">FAKTUR PENYEWAAN</strong><br>
            <span>No: <strong><?= e($bk['booking_code']) ?></strong></span><br>
            <small>Status: <?= e(strtoupper($bk['status'])) ?> · Bayar: <?= e(strtoupper($bk['payment_status'] ?? 'unpaid')) ?></small>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;font-size:13px;margin-bottom:12px;">
        <div>
            <strong>Penyewa:</strong><br>
            <?= e($bk['customer_name']) ?><br>
            <?= e($bk['customer_email']) ?> · <?= e(mask_phone($bk['customer_phone'])) ?>
        </div>
        <div>
            <strong>Jadwal &amp; Lokasi:</strong><br>
            Ambil: <?= e($bk['pickup_date']) ?> <?= e($bk['pickup_time']) ?> (<?= e($bk['pickup_loc']) ?>)<br>
            Kembali: <?= e($bk['dropoff_date']) ?> <?= e($bk['dropoff_time']) ?> (<?= e($bk['dropoff_loc']) ?>)
        </div>
    </div>

    <table>
        <thead>
            <tr><th>Deskripsi Item</th><th>Tipe</th><th class="right">Qty</th><th class="right">Hari</th><th class="right">Tarif</th><th class="right">Subtotal</th></tr>
        </thead>
        <tbody>
            <?php foreach ($lines as $ln): ?>
                <tr>
                    <td><?= e($ln['description']) ?></td>
                    <td><?= e(strtoupper($ln['line_type'])) ?></td>
                    <td class="right"><?= (int) $ln['qty'] ?></td>
                    <td class="right"><?= (int) $ln['days'] ?></td>
                    <td class="right"><?= e(format_rupiah($ln['unit_price'])) ?></td>
                    <td class="right"><?= e(format_rupiah($ln['subtotal'])) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div style="max-width:340px;margin-left:auto;font-size:13px;">
        <div style="display:flex;justify-content:space-between;padding:4px 0;"><span>Subtotal Sewa:</span><span><?= e(format_rupiah($bk['base_price'])) ?></span></div>
        <div style="display:flex;justify-content:space-between;padding:4px 0;"><span>Diskon Promo:</span><span>-<?= e(format_rupiah($bk['discount_amount'])) ?></span></div>
        <div style="display:flex;justify-content:space-between;padding:4px 0;"><span>Deposit Jaminan:</span><span><?= e(format_rupiah($bk['deposit_amount'])) ?></span></div>
        <div style="display:flex;justify-content:space-between;padding:8px 0;border-top:2px solid #0F172A;font-weight:800;font-size:15px;">
            <span>Total Tagihan:</span>
            <span><?= e(format_rupiah((float) $bk['total_price'] + (float) $bk['deposit_amount'])) ?></span>
        </div>
    </div>

    <div style="margin-top:24px;padding-top:12px;border-top:1px dashed #CBD5E1;font-size:11.5px;color:#475569;display:flex;justify-content:space-between;">
        <span>Ref Transaksi: <?= e($bk['transaction_ref'] ?? '-') ?> · Metode: <?= e(strtoupper($bk['payment_method'] ?? 'QRIS')) ?></span>
        <span>Kode Keabsahan: <code><?= e($verifHash) ?></code></span>
    </div>
</div>
</body>
</html>
