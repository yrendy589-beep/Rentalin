<?php
declare(strict_types=1);
$pageTitle = 'DriveX RentAll — Sewa Mobil, Motor & HP';
require_once __DIR__ . '/includes/header.php';

$pdo = db();
$locations = $pdo->query('SELECT * FROM locations WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$categories = $pdo->query('SELECT * FROM categories ORDER BY sort_order ASC')->fetchAll();
$topDeals = $pdo->query('
    SELECT r.*, c.name AS category_name, b.name AS brand_name
    FROM rental_items r
    JOIN categories c ON r.category_id = c.id
    JOIN brands b ON r.brand_id = b.id
    WHERE r.is_top_deal = 1 AND r.status != "maintenance"
    ORDER BY FIELD(r.id, 3, 7, 10, 1, 11), r.discount_percent DESC
    LIMIT 5
')->fetchAll();

$reviews = $pdo->query('
    SELECT rv.*, u.name AS user_name, u.avatar, r.name AS item_name
    FROM reviews rv
    JOIN users u ON rv.user_id = u.id
    JOIN rental_items r ON rv.item_id = r.id
    WHERE rv.is_featured = 1
    ORDER BY rv.id DESC
    LIMIT 3
')->fetchAll();

$today = date('Y-m-d');
$nextTwoDays = date('Y-m-d', strtotime('+2 days'));
?>

<!-- HERO SECTION -->
<section class="hero">
    <img src="<?= e(base_url('assets/images/hero-banner.png')) ?>" alt="DriveX Rental Mobil Motor HP" class="hero-bg-img">
    <div class="hero-overlay"></div>
    <div class="container hero-inner">
        <div class="hero-content">
            <h1>
                <?= e(setting('hero_title', 'Sewa Mobil, Motor & HP')) ?>
                <span class="highlight"><?= e(setting('hero_highlight', 'Sesuai Gayamu.')) ?></span>
            </h1>
            <p class="hero-subtitle">
                Jelajahi kota, touring, atau abadikan momen konser dengan mobil keluarga, motor gesit, dan smartphone flagship berkualitas terbaik.
            </p>
            <div class="hero-trust">
                <div class="trust-item">
                    <div class="trust-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    </div>
                    <div>
                        <strong>Tanpa Biaya Tersembunyi</strong>
                        <span>Harga Transparan</span>
                    </div>
                </div>
                <div class="trust-item">
                    <div class="trust-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                    </div>
                    <div>
                        <strong>Gratis Pembatalan</strong>
                        <span>Hingga 48 Jam</span>
                    </div>
                </div>
                <div class="trust-item">
                    <div class="trust-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    </div>
                    <div>
                        <strong>Dukungan 24/7</strong>
                        <span>Siap Membantu Anda</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="hero-showcase">
            <div class="hero-multi-badges">
                <span class="hero-chip">🚗 Mobil</span>
                <span class="hero-chip">🏍️ Motor</span>
                <span class="hero-chip">📱 HP Flagship</span>
            </div>
        </div>
    </div>
</section>

<!-- FLOATING SEARCH BAR -->
<div class="container search-wrapper">
    <div class="search-tabs" role="tablist">
        <button type="button" class="search-tab active" data-type="" data-mode="harian">✨ Semua Unit</button>
        <button type="button" class="search-tab" data-type="mobil" data-mode="harian">🚗 Sewa Mobil</button>
        <button type="button" class="search-tab" data-type="motor" data-mode="harian">🏍️ Sewa Motor</button>
        <button type="button" class="search-tab" data-type="hp" data-mode="harian">📱 Sewa HP</button>
        <button type="button" class="search-tab" data-type="" data-mode="one_way">🔄 One Way</button>
        <button type="button" class="search-tab" data-type="" data-mode="jangka_panjang">📅 Jangka Panjang</button>
    </div>
    <form action="<?= e(base_url('catalog.php')) ?>" method="get" class="search-card">
        <input type="hidden" name="type" id="searchType" value="">
        <input type="hidden" name="mode" id="searchMode" value="harian">
        <div class="search-grid">
            <div class="search-field">
                <label for="location_id">Lokasi Pengambilan</label>
                <select name="location_id" id="location_id">
                    <option value="">Semua Cabang</option>
                    <?php foreach ($locations as $loc): ?>
                        <option value="<?= (int) $loc['id'] ?>"><?= e($loc['name']) ?> (<?= e($loc['city']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="search-field">
                <label for="s_pickup_date">Tanggal Ambil</label>
                <input type="date" name="pickup_date" id="s_pickup_date" value="<?= e($today) ?>" min="<?= e($today) ?>">
            </div>
            <div class="search-field">
                <label for="s_pickup_time">Jam Ambil</label>
                <input type="time" name="pickup_time" id="s_pickup_time" value="09:00">
            </div>
            <div class="search-field">
                <label for="s_dropoff_date">Tanggal Kembali</label>
                <input type="date" name="dropoff_date" id="s_dropoff_date" value="<?= e($nextTwoDays) ?>" min="<?= e($today) ?>">
            </div>
            <div class="search-field">
                <label for="s_dropoff_time">Jam Kembali</label>
                <input type="time" name="dropoff_time" id="s_dropoff_time" value="09:00">
            </div>
            <button type="submit" id="searchSubmitBtn" class="btn btn-gold search-submit">Cari Unit</button>
        </div>
    </form>
</div>

<!-- CHOOSE YOUR RIDE / KATEGORI SEWA -->
<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <h2>PILIH UNIT ANDA</h2>
                <p>Temukan mobil, motor, atau smartphone flagship terbaik untuk kebutuhan perjalanan &amp; aktivitas Anda</p>
            </div>
            <div class="header-controls">
                <div class="pill-tabs">
                    <button type="button" class="pill-tab active" data-cat-filter="all">Semua</button>
                    <button type="button" class="pill-tab" data-cat-filter="mobil">Mobil</button>
                    <button type="button" class="pill-tab" data-cat-filter="motor">Motor</button>
                    <button type="button" class="pill-tab" data-cat-filter="hp">HP</button>
                </div>
                <a href="<?= e(base_url('catalog.php')) ?>" class="view-all-btn">Lihat Semua Unit &rarr;</a>
            </div>
        </div>

        <div class="carousel-wrap">
            <div class="carousel-row" id="categoryCarousel">
                <?php foreach ($categories as $cat): ?>
                    <a href="<?= e(base_url('catalog.php?category=' . urlencode($cat['slug']))) ?>"
                       class="ride-card"
                       data-cat-type="<?= e($cat['type']) ?>">
                        <span class="ride-type-tag"><?= e(strtoupper($cat['type'])) ?></span>
                        <div class="ride-img-wrap">
                            <img src="<?= e(base_url($cat['image'])) ?>" alt="<?= e($cat['name']) ?>">
                        </div>
                        <h3 class="ride-title"><?= e($cat['name']) ?></h3>
                        <div class="ride-specs">
                            <span>● <?= e($cat['spec_primary_label']) ?></span>
                            <span>● <?= e($cat['spec_secondary_label']) ?></span>
                        </div>
                        <div class="ride-price-row">
                            <span class="price-from">Mulai</span>
                            <div>
                                <span class="price-main"><?= e(format_rupiah_short($cat['starting_price'])) ?></span>
                                <span class="price-unit">/hari</span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <button type="button" class="carousel-next-btn" aria-label="Geser kategori" onclick="document.getElementById('categoryCarousel').scrollBy({left: 480, behavior: 'smooth'})">&rsaquo;</button>
        </div>
    </div>
</section>

<!-- TWO PROMO SPLIT BANNERS -->
<section class="section" style="padding-top: 10px;">
    <div class="container">
        <div class="promo-split">
            <div class="promo-banner promo-banner-dark">
                <img src="<?= e(base_url('assets/images/promo-weekend.png')) ?>" alt="Weekend Special 20% OFF" class="promo-banner-bg">
                <div class="promo-banner-content">
                    <div class="promo-kicker">Weekend Special</div>
                    <h3>Diskon <span>20% OFF</span></h3>
                    <p>Untuk semua sewa mobil, motor &amp; HP akhir pekan dengan kode promo <strong>WEEKEND20</strong>.</p>
                    <a href="<?= e(base_url('catalog.php?deals=1&promo=WEEKEND20')) ?>" class="btn btn-gold btn-sm">Booking Sekarang</a>
                </div>
            </div>

            <div class="promo-banner promo-banner-light">
                <img src="<?= e(base_url('assets/images/promo-longterm.png')) ?>" alt="Sewa Jangka Panjang Hemat 30%" class="promo-banner-bg">
                <div class="promo-banner-content">
                    <div class="promo-kicker">Sewa Jangka Panjang</div>
                    <h3>Hemat Hingga <span>30%</span></h3>
                    <p>Ideal untuk perjalanan bisnis, kuliah, atau pemakaian mingguan &amp; bulanan dengan kode <strong>LONGTERM30</strong>.</p>
                    <a href="<?= e(base_url('catalog.php?mode=jangka_panjang&promo=LONGTERM30')) ?>" class="btn btn-dark btn-sm">Pelajari Lebih Lanjut</a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- TOP DEALS -->
<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <h2>TOP DEALS</h2>
                <p>Penawaran spesial unit favorit dengan potongan harga harian terbaik</p>
            </div>
            <a href="<?= e(base_url('catalog.php?deals=1')) ?>" class="view-all-btn">Lihat Semua Deals &rarr;</a>
        </div>

        <div class="grid-5">
            <?php foreach ($topDeals as $item):
                $finalPrice = effective_daily_price($item);
            ?>
                <a href="<?= e(base_url('detail.php?slug=' . urlencode($item['slug']))) ?>" class="ride-card">
                    <?php if ((int) $item['discount_percent'] > 0): ?>
                        <span class="deal-badge"><?= (int) $item['discount_percent'] ?>% OFF</span>
                    <?php endif; ?>
                    <span class="ride-type-tag"><?= e(strtoupper($item['item_type'])) ?></span>
                    <div class="ride-img-wrap">
                        <img src="<?= e(base_url($item['image'])) ?>" alt="<?= e($item['name']) ?>">
                    </div>
                    <h3 class="ride-title"><?= e($item['name']) ?></h3>
                    <div class="ride-specs">
                        <span><?= e($item['spec_one']) ?></span>
                        <span>·</span>
                        <span><?= e($item['spec_two']) ?></span>
                    </div>
                    <div class="ride-price-row">
                        <div>
                            <span class="price-main"><?= e(format_rupiah_short($finalPrice)) ?></span>
                            <?php if ((int) $item['discount_percent'] > 0): ?>
                                <span class="price-old"><?= e(format_rupiah_short($item['daily_price'])) ?></span>
                            <?php endif; ?>
                            <span class="price-unit">/hari</span>
                            <span class="price-hourly">Est. <?= e(format_rupiah(estimated_hourly_price($item))) ?>/jam</span>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- HOW IT WORKS -->
<section class="how-section" id="cara-kerja">
    <div class="container">
        <h2 class="how-title">CARA KERJA LAYANAN</h2>
        <div class="steps-row">
            <div class="step-item">
                <div class="step-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                </div>
                <div>
                    <h4>1. Cari Unit</h4>
                    <p>Pilih lokasi cabang, tanggal, dan unit mobil, motor, atau HP.</p>
                </div>
            </div>
            <div class="step-item">
                <div class="step-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                </div>
                <div>
                    <h4>2. Booking &amp; Bayar</h4>
                    <p>Lengkapi pesanan, masukkan kode promo, dan bayar via QRIS/VA.</p>
                </div>
            </div>
            <div class="step-item">
                <div class="step-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M5 17h14v-5l-2-5H7L5 12v5z"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="16.5" cy="17.5" r="1.5"/></svg>
                </div>
                <div>
                    <h4>3. Ambil Unit</h4>
                    <p>Ambil unit di cabang DriveX terdekat atau pesan antar langsung.</p>
                </div>
            </div>
            <div class="step-item">
                <div class="step-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>
                </div>
                <div>
                    <h4>4. Nikmati Sewa</h4>
                    <p>Gunakan kendaraan atau HP dengan aman dan dukungan 24/7.</p>
                </div>
            </div>
            <div class="step-item">
                <div class="step-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                </div>
                <div>
                    <h4>5. Pengembalian</h4>
                    <p>Kembalikan tepat waktu, cek kondisi, dan deposit kembali 100%.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- TESTIMONIALS + DOWNLOAD APP -->
<section class="section" id="testimoni" style="padding-bottom: 0;">
    <div class="container">
        <div class="bottom-split">
            <div>
                <div class="section-header" style="margin-bottom: 16px;">
                    <div>
                        <h2>KATA PELANGGAN KAMI</h2>
                    </div>
                </div>
                <div class="reviews-grid">
                    <?php foreach ($reviews as $rv): ?>
                        <div class="review-card">
                            <div>
                                <div class="review-top">
                                    <img src="<?= e(base_url($rv['avatar'] ?: 'assets/images/avatars/avatar-1.png')) ?>" alt="<?= e($rv['user_name']) ?>" class="review-avatar">
                                    <div>
                                        <div class="stars"><?= str_repeat('★', (int) $rv['rating']) ?></div>
                                        <small style="color: var(--text-muted); font-size: 11px;"><?= e($rv['item_name']) ?></small>
                                    </div>
                                </div>
                                <p class="review-text">"<?= e($rv['comment']) ?>"</p>
                            </div>
                            <div class="review-author">— <?= e($rv['user_name']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="app-card">
                <div>
                    <h3>Download Aplikasi Kami</h3>
                    <p>Booking mobil, motor &amp; HP kapan saja, di mana saja dalam hitungan detik!</p>
                    <div class="store-buttons">
                        <a href="<?= e(base_url('catalog.php')) ?>" class="store-btn">
                            <span>▶</span>
                            <div>GET IT ON<strong>Google Play</strong></div>
                        </a>
                        <a href="<?= e(base_url('catalog.php')) ?>" class="store-btn">
                            <span></span>
                            <div>Download on the<strong>App Store</strong></div>
                        </a>
                    </div>
                </div>
                <div class="app-mockup-wrap">
                    <img src="<?= e(base_url('assets/images/app-mockup.png')) ?>" alt="DriveX Mobile App">
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
