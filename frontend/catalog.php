<?php
declare(strict_types=1);
$pageTitle = 'Katalog Sewa Mobil, Motor & HP';
require_once __DIR__ . '/includes/header.php';

$pdo = db();
$type = $_GET['type'] ?? '';
$categorySlug = $_GET['category'] ?? '';
$locationId = (int) ($_GET['location_id'] ?? 0);
$brandId = (int) ($_GET['brand_id'] ?? 0);
$q = trim((string) ($_GET['q'] ?? ''));
$searchMode = ($_GET['search_mode'] ?? 'fulltext') === 'semantic' ? 'semantic' : 'fulltext';
$deals = isset($_GET['deals']) && $_GET['deals'] === '1';
$sort = $_GET['sort'] ?? 'featured';
$promoCode = strtoupper(trim((string) ($_GET['promo'] ?? '')));
$pickupDate = $_GET['pickup_date'] ?? date('Y-m-d');
$dropoffDate = $_GET['dropoff_date'] ?? date('Y-m-d', strtotime('+2 days'));
$mode = $_GET['mode'] ?? 'harian';

// Server-side Pagination (Feature 154)
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 9;
$offset = ($page - 1) * $perPage;

$totalItems = 0;
$items = [];

if ($q !== '' && $searchMode === 'semantic') {
    $allSemantic = ai_semantic_search($q, 24);
    if (in_array($type, ['mobil', 'motor', 'hp'], true)) {
        $allSemantic = array_values(array_filter($allSemantic, fn($x) => $x['item_type'] === $type));
    }
    $totalItems = count($allSemantic);
    $items = array_slice($allSemantic, $offset, $perPage);
} else {
    $where = ['r.status != "maintenance"', 'r.deleted_at IS NULL'];
    $params = [];
    $selectExtra = '0 AS relevance_score';

    if (in_array($type, ['mobil', 'motor', 'hp'], true)) {
        $where[] = 'r.item_type = ?';
        $params[] = $type;
    }
    if ($categorySlug !== '') {
        $where[] = 'c.slug = ?';
        $params[] = $categorySlug;
    }
    if ($locationId > 0) {
        $where[] = 'r.location_id = ?';
        $params[] = $locationId;
    }
    if ($brandId > 0) {
        $where[] = 'r.brand_id = ?';
        $params[] = $brandId;
    }
    if ($deals) {
        $where[] = 'r.discount_percent > 0';
    }

    // FULLTEXT search with relevance ranking (Feature 153) + fallback LIKE for short tokens
    if ($q !== '') {
        if (strlen($q) >= 3) {
            $selectExtra = 'MATCH(r.name, r.description, r.spec_one, r.spec_two) AGAINST (? IN NATURAL LANGUAGE MODE) AS relevance_score';
            $where[] = '(MATCH(r.name, r.description, r.spec_one, r.spec_two) AGAINST (? IN NATURAL LANGUAGE MODE) OR r.name LIKE ? OR b.name LIKE ?)';
            $like = '%' . $q . '%';
            array_unshift($params, $q); // for selectExtra placeholder
            array_push($params, $q, $like, $like);
        } else {
            $where[] = '(r.name LIKE ? OR b.name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like);
        }
    }

    // Strict whitelist sort mapping (Feature 51, 154)
    $orderBy = match ($sort) {
        'price_asc' => '(r.daily_price * (100 - r.discount_percent) / 100) ASC',
        'price_desc' => '(r.daily_price * (100 - r.discount_percent) / 100) DESC',
        'discount' => 'r.discount_percent DESC, r.id ASC',
        default => ($q !== '' && strlen($q) >= 3) ? 'relevance_score DESC, r.is_featured DESC' : 'r.is_featured DESC, r.id ASC',
    };

    $countSql = '
        SELECT COUNT(*)
        FROM rental_items r
        JOIN categories c ON r.category_id = c.id
        JOIN brands b ON r.brand_id = b.id
        JOIN locations l ON r.location_id = l.id
        WHERE ' . implode(' AND ', $where);
    $countParams = ($q !== '' && strlen($q) >= 3) ? array_slice($params, 1) : $params;
    $cStmt = $pdo->prepare($countSql);
    $cStmt->execute($countParams);
    $totalItems = (int) $cStmt->fetchColumn();

    $sql = "
        SELECT r.*, c.name AS category_name, b.name AS brand_name, l.name AS location_name, l.city, {$selectExtra}
        FROM rental_items r
        JOIN categories c ON r.category_id = c.id
        JOIN brands b ON r.brand_id = b.id
        JOIN locations l ON r.location_id = l.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY {$orderBy}
        LIMIT ? OFFSET ?
    ";
    $execParams = $params;
    $execParams[] = $perPage;
    $execParams[] = $offset;
    $items = db_timed_fetch_all($sql, $execParams, 150.0, 'catalog.php');
}

$totalPages = max(1, (int) ceil($totalItems / $perPage));
$categories = $pdo->query('SELECT * FROM categories WHERE deleted_at IS NULL ORDER BY sort_order ASC')->fetchAll();
$locations = $pdo->query('SELECT * FROM locations WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id ASC')->fetchAll();
$brands = $pdo->query('SELECT * FROM brands WHERE deleted_at IS NULL ORDER BY name ASC')->fetchAll();
?>

<div class="page-banner">
    <div class="container">
        <h1>
            <?php
            if ($deals) echo 'Promo &amp; Top Deals';
            elseif ($type === 'mobil') echo 'Sewa Mobil Terbaik';
            elseif ($type === 'motor') echo 'Sewa Motor Harian &amp; Touring';
            elseif ($type === 'hp') echo 'Sewa HP / Smartphone Flagship';
            else echo e(t('catalog_title', 'Katalog Lengkap Mobil, Motor & HP'));
            ?>
        </h1>
        <p>Ditemukan <?= $totalItems ?> unit siap sewa · Halaman <?= $page ?> dari <?= $totalPages ?>.</p>
    </div>
</div>

<div class="container catalog-layout">
    <aside class="filter-box">
        <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 16px;">Filter &amp; Pencarian</h3>
        <form method="get" action="<?= e(base_url('catalog.php')) ?>">
            <input type="hidden" name="pickup_date" value="<?= e($pickupDate) ?>">
            <input type="hidden" name="dropoff_date" value="<?= e($dropoffDate) ?>">
            <input type="hidden" name="mode" value="<?= e($mode) ?>">
            <?php if ($promoCode !== ''): ?>
                <input type="hidden" name="promo" value="<?= e($promoCode) ?>">
            <?php endif; ?>

            <div class="filter-group">
                <label for="q">Kata Kunci</label>
                <input type="text" name="q" id="q" class="form-control" placeholder="Mobil keluarga irit / iPhone konser..." value="<?= e($q) ?>">
            </div>

            <div class="filter-group">
                <label for="search_mode">Mode Pencarian</label>
                <select name="search_mode" id="search_mode" class="form-control">
                    <option value="fulltext" <?= $searchMode === 'fulltext' ? 'selected' : '' ?>>FULLTEXT (Relevansi SQL)</option>
                    <option value="semantic" <?= $searchMode === 'semantic' ? 'selected' : '' ?>>AI Semantik (Makna &amp; Kosinus)</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="type">Jenis Unit</label>
                <select name="type" id="type" class="form-control">
                    <option value="">Semua (Mobil, Motor &amp; HP)</option>
                    <option value="mobil" <?= $type === 'mobil' ? 'selected' : '' ?>>🚗 Mobil</option>
                    <option value="motor" <?= $type === 'motor' ? 'selected' : '' ?>>🏍️ Motor</option>
                    <option value="hp" <?= $type === 'hp' ? 'selected' : '' ?>>📱 HP / Smartphone</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="category">Kategori</label>
                <select name="category" id="category" class="form-control">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat['slug']) ?>" <?= $categorySlug === $cat['slug'] ? 'selected' : '' ?>>
                            <?= e(strtoupper($cat['type'])) ?> — <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label for="brand_id">Merek / Brand</label>
                <select name="brand_id" id="brand_id" class="form-control">
                    <option value="">Semua Merek</option>
                    <?php foreach ($brands as $br): ?>
                        <option value="<?= (int) $br['id'] ?>" <?= $brandId === (int) $br['id'] ? 'selected' : '' ?>>
                            <?= e($br['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label for="location_id">Lokasi Cabang</label>
                <select name="location_id" id="location_id" class="form-control">
                    <option value="">Semua Cabang</option>
                    <?php foreach ($locations as $loc): ?>
                        <option value="<?= (int) $loc['id'] ?>" <?= $locationId === (int) $loc['id'] ? 'selected' : '' ?>>
                            <?= e($loc['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label for="sort">Urutkan</label>
                <select name="sort" id="sort" class="form-control">
                    <option value="featured" <?= $sort === 'featured' ? 'selected' : '' ?>>Rekomendasi</option>
                    <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Harga Termurah</option>
                    <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Harga Tertinggi</option>
                    <option value="discount" <?= $sort === 'discount' ? 'selected' : '' ?>>Diskon Terbesar</option>
                </select>
            </div>

            <div class="filter-group" style="display:flex; align-items:center; gap:8px;">
                <input type="checkbox" name="deals" id="deals" value="1" <?= $deals ? 'checked' : '' ?>>
                <label for="deals" style="margin:0; cursor:pointer;">Hanya Promo / Diskon</label>
            </div>

            <button type="submit" class="btn btn-gold" style="width: 100%; margin-bottom: 8px;">Terapkan Filter</button>
            <a href="<?= e(base_url('catalog.php')) ?>" class="btn btn-outline" style="width: 100%;">Reset Filter</a>
        </form>
    </aside>

    <main>
        <?php if ($promoCode !== ''): ?>
            <div class="alert alert-info">
                Kode promo <strong><?= e($promoCode) ?></strong> siap digunakan! Pilih unit di bawah untuk langsung menerapkan promo saat booking.
            </div>
        <?php endif; ?>

        <?php if ($q !== ''): ?>
            <div class="alert alert-info" style="margin-bottom:16px;">
                Menampilkan hasil <strong><?= $searchMode === 'semantic' ? 'AI Pencarian Semantik (Vektor Kosinus)' : 'FULLTEXT Relevansi SQL' ?></strong> untuk "<em><?= e($q) ?></em>".
            </div>
        <?php endif; ?>

        <?php if (empty($items)): ?>
            <div class="panel" style="text-align: center; padding: 48px 20px;">
                <h3>Unit tidak ditemukan</h3>
                <p style="color: var(--text-muted); margin: 8px 0 18px;">Coba ubah filter kategori, lokasi, atau gunakan mode AI Semantik.</p>
                <a href="<?= e(base_url('catalog.php')) ?>" class="btn btn-gold">Lihat Semua Unit</a>
            </div>
        <?php else: ?>
            <div class="grid-3">
                <?php foreach ($items as $item):
                    $finalPrice = effective_daily_price($item);
                    $detailQuery = http_build_query(array_filter([
                        'slug' => $item['slug'],
                        'pickup_date' => $pickupDate,
                        'dropoff_date' => $dropoffDate,
                        'mode' => $mode,
                        'promo' => $promoCode,
                    ]));
                ?>
                    <a href="<?= e(base_url('detail.php?' . $detailQuery)) ?>" class="ride-card">
                        <?php if ((int) $item['discount_percent'] > 0): ?>
                            <span class="deal-badge"><?= (int) $item['discount_percent'] ?>% OFF</span>
                        <?php endif; ?>
                        <span class="ride-type-tag"><?= e(strtoupper($item['item_type'])) ?></span>
                        <div class="ride-img-wrap">
                            <img src="<?= e(base_url($item['image'])) ?>" alt="<?= e($item['name']) ?>">
                        </div>
                        <div style="font-size: 11px; color: var(--text-muted); font-weight: 700; margin-bottom: 2px;">
                            <?= e($item['brand_name']) ?> · <?= e($item['city']) ?>
                            <?php if (isset($item['similarity_score'])): ?>
                                · <span style="color:#0369A1;">Skor: <?= number_format((float) $item['similarity_score'], 2) ?></span>
                            <?php endif; ?>
                        </div>
                        <h3 class="ride-title"><?= e($item['name']) ?></h3>
                        <div class="ride-specs">
                            <span>● <?= e($item['spec_one']) ?></span>
                            <span>● <?= e($item['spec_two']) ?></span>
                        </div>
                        <div class="ride-price-row">
                            <div>
                                <span class="price-main"><?= e(format_rupiah($finalPrice)) ?></span>
                                <?php if ((int) $item['discount_percent'] > 0): ?>
                                    <span class="price-old"><?= e(format_rupiah($item['daily_price'])) ?></span>
                                <?php endif; ?>
                                <span class="price-unit">/hari</span>
                                <span class="price-hourly">Est. <?= e(format_rupiah(estimated_hourly_price($item))) ?>/jam</span>
                            </div>
                            <span class="badge <?= status_badge_class($item['status']) ?>">
                                <?= $item['status'] === 'available' ? e(t('status_available', 'Tersedia')) : 'Disewa' ?>
                            </span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <div style="display:flex; justify-content:center; gap:8px; margin-top:26px; flex-wrap:wrap;">
                    <?php for ($p = 1; $p <= $totalPages; $p++):
                        $qParams = $_GET;
                        $qParams['page'] = $p;
                    ?>
                        <a href="<?= e(base_url('catalog.php?' . http_build_query($qParams))) ?>" class="btn btn-sm <?= $p === $page ? 'btn-gold' : 'btn-outline' ?>">
                            <?= $p ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
