<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';

$pdo = db();
$slug = trim((string) ($_GET['slug'] ?? ''));
$stmt = $pdo->prepare('
    SELECT r.*, c.name AS category_name, b.name AS brand_name, l.name AS location_name, l.city, l.address AS location_address
    FROM rental_items r
    JOIN categories c ON r.category_id = c.id
    JOIN brands b ON r.brand_id = b.id
    JOIN locations l ON r.location_id = l.id
    WHERE r.slug = ? AND r.deleted_at IS NULL
    LIMIT 1
');
$stmt->execute([$slug]);
$item = $stmt->fetch();

if (!$item) {
    set_flash('error', 'Unit rental tidak ditemukan.');
    header('Location: ' . base_url('catalog.php'));
    exit;
}

$unitPrice = effective_daily_price($item);
$locations = $pdo->query('SELECT * FROM locations WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id ASC')->fetchAll();
$rates = $pdo->query('SELECT r.currency_code, r.rate_to_idr, c.symbol FROM currency_rates r JOIN ref_currencies c ON c.code = r.currency_code WHERE CURDATE() BETWEEN r.valid_from AND r.valid_until')->fetchAll();
$weather = fetch_branch_weather($item['city']);

// Handle Hold or Booking Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_login('detail.php?slug=' . urlencode($item['slug']));
    if (!verify_csrf()) {
        set_flash('error', 'Sesi formulir tidak valid. Silakan coba lagi.');
        header('Location: ' . base_url('detail.php?slug=' . urlencode($item['slug'])));
        exit;
    }

    $action = $_POST['action'] ?? 'create_booking';
    $pickupDate = trim((string) ($_POST['pickup_date'] ?? date('Y-m-d')));
    $dropoffDate = trim((string) ($_POST['dropoff_date'] ?? date('Y-m-d', strtotime('+2 days'))));

    if ($action === 'hold_stock') {
        // Temporary 15-minute stock hold (Feature 101)
        $pdo->prepare("DELETE FROM stock_holds WHERE expires_at < NOW() AND released_at IS NULL")->execute();
        $pdo->prepare("INSERT INTO stock_holds (item_id, user_id, pickup_date, dropoff_date, qty, expires_at) VALUES (?, ?, ?, ?, 1, DATE_ADD(NOW(), INTERVAL 15 MINUTE))")
            ->execute([$item['id'], (int) $user['id'], $pickupDate, $dropoffDate]);
        log_activity((int) $user['id'], 'detail.php', 'hold_stock', "Menahan unit {$item['name']} selama 15 menit");
        set_flash('success', 'Unit berhasil ditahan sementara untuk Anda selama 15 menit! Silakan selesaikan konfirmasi booking.');
        header('Location: ' . base_url('detail.php?slug=' . urlencode($item['slug']) . '&pickup_date=' . urlencode($pickupDate) . '&dropoff_date=' . urlencode($dropoffDate)));
        exit;
    }

    $pickupLocId = (int) ($_POST['pickup_location_id'] ?? $item['location_id']);
    $dropoffLocId = (int) ($_POST['dropoff_location_id'] ?? $item['location_id']);
    $rentalMode = in_array($_POST['rental_mode'] ?? '', ['harian', 'one_way', 'jangka_panjang'], true) ? $_POST['rental_mode'] : 'harian';
    $pickupTime = trim((string) ($_POST['pickup_time'] ?? '09:00')) . ':00';
    $dropoffTime = trim((string) ($_POST['dropoff_time'] ?? '09:00')) . ':00';
    $promoCode = strtoupper(trim((string) ($_POST['promo_code'] ?? '')));
    $paymentMethod = in_array($_POST['payment_method'] ?? '', ['qris', 'bca_va', 'mandiri_va', 'gopay', 'ovo', 'credit_card', 'cash'], true) ? $_POST['payment_method'] : 'qris';
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $idemKey = trim((string) ($_POST['idempotency_key'] ?? ''));
    $currencyCode = in_array($_POST['currency_code'] ?? '', ['IDR', 'USD', 'SGD'], true) ? $_POST['currency_code'] : 'IDR';

    // Optional Add-on mapped safely
    $addonsMap = [
        'none' => ['', 0],
        'driver' => ['Sopir Profesional (12 Jam/Hari)', 150000],
        'insurance' => ['Asuransi Perlindungan Penuh', 50000],
        'kit' => ['Paket Aksesori (Helm SNI / Powerbank & Tripod)', 25000],
    ];
    $addonChoice = $_POST['addon_choice'] ?? 'none';
    [$addonName, $addonPrice] = $addonsMap[$addonChoice] ?? ['', 0];

    try {
        // Call atomic Stored Procedure with OUT params & Savepoint (Features 34, 35, 40, 41, 64, 65, 112)
        $call = $pdo->prepare('CALL sp_create_booking(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, @sc, @msg, @bid, @bcode)');
        $call->execute([
            (int) $user['id'],
            (int) $item['id'],
            $pickupLocId,
            $dropoffLocId,
            $promoCode,
            $rentalMode,
            $pickupDate,
            $pickupTime,
            $dropoffDate,
            $dropoffTime,
            $paymentMethod,
            $notes,
            $idemKey,
            $addonName,
            $addonPrice,
        ]);
        $call->closeCursor();

        $res = $pdo->query('SELECT @sc AS status_code, @msg AS message, @bid AS booking_id, @bcode AS booking_code')->fetch();
        $sc = (int) ($res['status_code'] ?? 500);
        $bid = (int) ($res['booking_id'] ?? 0);
        $bcode = (string) ($res['booking_code'] ?? '');

        if ($sc === 201 || $sc === 200) {
            // Update effective currency rate snapshot on booking (Feature 93)
            $rateStmt = $pdo->prepare('SELECT rate_to_idr FROM currency_rates WHERE currency_code = ? AND ? BETWEEN valid_from AND valid_until LIMIT 1');
            $rateStmt->execute([$currencyCode, $pickupDate]);
            $exRate = (float) ($rateStmt->fetchColumn() ?: 1.0);
            $pdo->prepare('UPDATE bookings SET currency_code = ?, exchange_rate = ? WHERE id = ?')->execute([$currencyCode, $exRate, $bid]);

            cache_invalidate_tag('dashboard');
            dispatch_webhook_event('booking.created', ['booking_id' => $bid, 'booking_code' => $bcode, 'user_id' => (int) $user['id']]);
            create_notification((int) $user['id'], 'booking', "Booking {$bcode} Dibuat", "Pesanan {$item['name']} berhasil dibuat. Silakan selesaikan pembayaran.", 'my-bookings.php');
            log_activity((int) $user['id'], 'detail.php', 'create_booking', "Membuat booking {$bcode}");

            set_flash('success', $sc === 200 ? "Booking {$bcode} sudah tercatat (permintaan ganda dicegah)." : "Booking {$bcode} berhasil dibuat! Silakan selesaikan pembayaran.");
            header('Location: ' . base_url('my-bookings.php'));
            exit;
        }
        set_flash('error', $res['message'] ?? 'Gagal membuat booking.');
    } catch (Throwable $e) {
        log_app_error('ERROR', $e->getMessage(), __FILE__, __LINE__);
        set_flash('error', 'Terjadi kesalahan saat memproses booking: ' . $e->getMessage());
    }
    header('Location: ' . base_url('detail.php?slug=' . urlencode($item['slug'])));
    exit;
}

$specStmt = $pdo->prepare('SELECT * FROM item_specifications WHERE item_id = ? ORDER BY id ASC');
$specStmt->execute([$item['id']]);
$specs = $specStmt->fetchAll();

$revStmt = $pdo->prepare('
    SELECT rv.*, u.name AS user_name, u.avatar
    FROM reviews rv
    JOIN users u ON rv.user_id = u.id
    WHERE rv.item_id = ?
    ORDER BY rv.id DESC
');
$revStmt->execute([$item['id']]);
$itemReviews = $revStmt->fetchAll();

$pickupDate = $_GET['pickup_date'] ?? date('Y-m-d');
$dropoffDate = $_GET['dropoff_date'] ?? date('Y-m-d', strtotime('+2 days'));
$mode = $_GET['mode'] ?? 'harian';
$promoPrefill = strtoupper(trim((string) ($_GET['promo'] ?? '')));
$idemToken = bin2hex(random_bytes(16));

$pageTitle = $item['name'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-banner">
    <div class="container">
        <div style="font-size: 12.5px; color: var(--gold); font-weight: 700; margin-bottom: 6px;">
            <a href="<?= e(base_url('catalog.php?type=' . $item['item_type'])) ?>"><?= e(item_type_label($item['item_type'])) ?></a>
            &rsaquo; <?= e($item['category_name']) ?>
        </div>
        <h1><?= e($item['name']) ?></h1>
        <p><?= e($item['brand_name']) ?> · Tahun <?= (int) $item['year'] ?> · Warna <?= e($item['color']) ?> · Lokasi <?= e($item['location_name']) ?> · Cuaca Cabang: <?= e((string) $weather['temp_c']) ?>°C (<?= e($weather['condition']) ?>)</p>
    </div>
</div>

<div class="container detail-layout">
    <div>
        <div class="detail-img-box">
            <img src="<?= e(base_url($item['image'])) ?>" alt="<?= e($item['name']) ?>">
        </div>

        <div class="panel" style="margin-bottom: 22px;">
            <h2 style="font-size: 18px; font-weight: 800; margin-bottom: 10px;">Deskripsi &amp; Spesifikasi Unit</h2>
            <p style="color: #475569; margin-bottom: 16px;"><?= e($item['description']) ?></p>

            <table class="spec-table">
                <tr><td>Kategori</td><td><?= e($item['category_name']) ?> (<?= e(item_type_label($item['item_type'])) ?>)</td></tr>
                <tr><td>Merek / Tahun</td><td><?= e($item['brand_name']) ?> · <?= (int) $item['year'] ?></td></tr>
                <tr><td>No. Polisi / IMEI</td><td><?= e($item['plate_or_imei']) ?></td></tr>
                <tr><td>Spesifikasi Utama</td><td><?= e($item['spec_one']) ?> · <?= e($item['spec_two']) ?></td></tr>
                <tr><td>Lokasi Unit</td><td><?= e($item['location_name']) ?> — <?= e($item['location_address']) ?></td></tr>
                <?php foreach ($specs as $sp): ?>
                    <tr><td><?= e($sp['spec_key']) ?></td><td><?= e($sp['spec_value']) ?></td></tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div class="panel">
            <h2 style="font-size: 18px; font-weight: 800; margin-bottom: 14px;">Ulasan Penyewa (<?= count($itemReviews) ?>)</h2>
            <?php if (empty($itemReviews)): ?>
                <p style="color: var(--text-muted);">Belum ada ulasan untuk unit ini. Jadilah yang pertama memberikan ulasan!</p>
            <?php else: ?>
                <?php foreach ($itemReviews as $rv): ?>
                    <div style="padding: 12px 0; border-bottom: 1px solid #F1F5F9;">
                        <div style="display:flex; justify-content:space-between; margin-bottom:4px;">
                            <strong><?= e($rv['user_name']) ?></strong>
                            <div>
                                <?php if (!empty($rv['final_sentiment']) || !empty($rv['ai_sentiment'])): ?>
                                    <span class="badge badge-info"><?= e(strtoupper($rv['final_sentiment'] ?? $rv['ai_sentiment'])) ?></span>
                                <?php endif; ?>
                                <span class="stars"><?= str_repeat('★', (int) $rv['rating']) ?></span>
                            </div>
                        </div>
                        <p style="font-size: 13px; color: #334155;"><?= e($rv['comment']) ?></p>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="panel" style="position: sticky; top: 90px;">
            <div style="display:flex; justify-content:space-between; align-items:baseline; margin-bottom: 16px;">
                <div>
                    <span class="price-main" style="font-size: 26px;"><?= e(format_rupiah($unitPrice)) ?></span>
                    <span class="price-unit">/hari</span>
                    <div class="price-hourly">Estimasi <?= e(format_rupiah(estimated_hourly_price($item))) ?>/jam; booking tetap per hari</div>
                    <?php if ((int) $item['discount_percent'] > 0): ?>
                        <div>
                            <span class="price-old"><?= e(format_rupiah($item['daily_price'])) ?></span>
                            <span class="badge badge-warning" style="margin-left:6px;">Hemat <?= (int) $item['discount_percent'] ?>%</span>
                        </div>
                    <?php endif; ?>
                </div>
                <span class="badge <?= status_badge_class($item['status']) ?>">
                    <?= $item['status'] === 'available' ? 'Siap Sewa' : ucfirst($item['status']) ?>
                </span>
            </div>

            <div id="availMsg" style="display:none; margin-bottom: 14px;"></div>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create_booking">
                <input type="hidden" name="idempotency_key" value="<?= e($idemToken) ?>">

                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                    <div class="filter-group">
                        <label for="rental_mode">Tipe Penyewaan</label>
                        <select name="rental_mode" id="rental_mode" class="form-control">
                            <option value="harian" <?= $mode === 'harian' ? 'selected' : '' ?>>Sewa Harian</option>
                            <option value="one_way" <?= $mode === 'one_way' ? 'selected' : '' ?>>One Way (Beda Cabang)</option>
                            <option value="jangka_panjang" <?= $mode === 'jangka_panjang' ? 'selected' : '' ?>>Jangka Panjang</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="currency_code">Mata Uang Tampilan</label>
                        <select name="currency_code" id="currency_code" class="form-control">
                            <?php foreach ($rates as $rt): ?>
                                <option value="<?= e($rt['currency_code']) ?>" data-rate="<?= (float) $rt['rate_to_idr'] ?>">
                                    <?= e($rt['currency_code']) ?> (<?= e($rt['symbol']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div class="filter-group">
                        <label for="pickup_location_id">Lokasi Ambil</label>
                        <select name="pickup_location_id" id="pickup_location_id" class="form-control">
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['id'] ?>" <?= (int) $loc['id'] === (int) $item['location_id'] ? 'selected' : '' ?>>
                                    <?= e($loc['city']) ?> — <?= e($loc['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="dropoff_location_id">Lokasi Kembali</label>
                        <select name="dropoff_location_id" id="dropoff_location_id" class="form-control">
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['id'] ?>" <?= (int) $loc['id'] === (int) $item['location_id'] ? 'selected' : '' ?>>
                                    <?= e($loc['city']) ?> — <?= e($loc['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: 1fr 0.75fr; gap: 10px;">
                    <div class="filter-group">
                        <label for="pickup_date">Tanggal Ambil</label>
                        <input type="date" name="pickup_date" id="pickup_date" class="form-control" value="<?= e($pickupDate) ?>" min="<?= e(date('Y-m-d')) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="pickup_time">Jam Ambil</label>
                        <input type="time" name="pickup_time" id="pickup_time" class="form-control" value="09:00" required>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: 1fr 0.75fr; gap: 10px;">
                    <div class="filter-group">
                        <label for="dropoff_date">Tanggal Kembali</label>
                        <input type="date" name="dropoff_date" id="dropoff_date" class="form-control" value="<?= e($dropoffDate) ?>" min="<?= e(date('Y-m-d')) ?>" required>
                    </div>
                    <div class="filter-group">
                        <label for="dropoff_time">Jam Kembali</label>
                        <input type="time" name="dropoff_time" id="dropoff_time" class="form-control" value="09:00" required>
                    </div>
                </div>

                <div class="filter-group">
                    <label for="addon_choice">Layanan Tambahan (Rincian Item)</label>
                    <select name="addon_choice" id="addon_choice" class="form-control">
                        <option value="none">Tanpa Tambahan (Hanya Unit)</option>
                        <option value="kit">Paket Aksesori (Helm / Powerbank &amp; Tripod) (+Rp 25.000/hari)</option>
                        <option value="insurance">Asuransi All-Risk (+Rp 50.000/hari)</option>
                        <option value="driver">Sopir Profesional (+Rp 150.000/hari)</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="promo_code">Kode Promo (Opsional: WEEKEND20, LONGTERM30, HPKONSER15)</label>
                    <div style="display:flex; gap:8px;">
                        <input type="text" name="promo_code" id="promo_code" class="form-control" placeholder="Masukkan kode promo" value="<?= e($promoPrefill) ?>">
                        <button type="button" id="applyPromoBtn" class="btn btn-outline btn-sm">Cek</button>
                    </div>
                    <small id="promoMsg" style="display:block; margin-top:4px; font-weight:600;"></small>
                </div>

                <div class="filter-group">
                    <label for="payment_method">Metode Pembayaran</label>
                    <select name="payment_method" id="payment_method" class="form-control">
                        <option value="qris">QRIS (Semua E-Wallet &amp; Bank)</option>
                        <option value="bca_va">BCA Virtual Account</option>
                        <option value="mandiri_va">Mandiri Virtual Account</option>
                        <option value="gopay">GoPay</option>
                        <option value="ovo">OVO</option>
                        <option value="credit_card">Kartu Kredit (VISA / Mastercard)</option>
                        <option value="cash">Bayar di Cabang (Tunai)</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="notes">Catatan Tambahan</label>
                    <textarea name="notes" id="notes" rows="2" class="form-control" placeholder="Contoh: minta helm ukuran L, powerbank, dll."></textarea>
                </div>

                <div class="summary-box">
                    <div class="summary-row"><span>Durasi Sewa</span><strong id="calcDays">2 hari</strong></div>
                    <div class="summary-row"><span>Biaya Sewa Dasar</span><span id="calcBase">Rp 0</span></div>
                    <div class="summary-row" style="color: #166534;"><span>Diskon Promo</span><span id="calcDiscount">-Rp 0</span></div>
                    <div class="summary-row"><span>Subtotal Sewa</span><strong id="calcTotal">Rp 0</strong></div>
                    <div class="summary-row"><span>Uang Jaminan / Deposit (Dikembalikan)</span><span id="calcDeposit">Rp 0</span></div>
                    <div class="summary-row summary-total">
                        <span>Total Pembayaran</span>
                        <span style="color: #D99B0C;" id="calcGrand">Rp 0</span>
                    </div>
                </div>

                <?php if (current_user()): ?>
                    <button type="submit" class="btn btn-gold btn-lg" style="width: 100%; margin-bottom:8px;">Konfirmasi &amp; Booking Sekarang</button>
                <?php else: ?>
                    <a href="<?= e(base_url('login.php?redirect=' . urlencode('detail.php?slug=' . $item['slug']))) ?>" class="btn btn-gold btn-lg" style="width: 100%;">
                        Masuk untuk Booking Unit Ini
                    </a>
                <?php endif; ?>
            </form>

            <?php if (current_user()): ?>
                <form method="post" style="margin-top:6px;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="hold_stock">
                    <input type="hidden" name="pickup_date" value="<?= e($pickupDate) ?>">
                    <input type="hidden" name="dropoff_date" value="<?= e($dropoffDate) ?>">
                    <button type="submit" class="btn btn-outline btn-sm" style="width:100%;">⏳ Tahan Sementara 15 Menit</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    initBookingCalculator({
        itemId: <?= (int) $item['id'] ?>,
        dailyPrice: <?= (float) $unitPrice ?>,
        deposit: <?= (float) $item['deposit_amount'] ?>,
        baseUrl: <?= json_encode(base_url('')) ?>
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
