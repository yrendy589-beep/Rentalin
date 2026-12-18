<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$adminUser = require_permission('master.manage');
$pdo = db();
$uid = (int) $adminUser['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_promo') {
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $title = trim((string) ($_POST['title'] ?? ''));
        $dtype = $_POST['discount_type'] === 'fixed' ? 'fixed' : 'percent';
        $dval = (float) ($_POST['discount_value'] ?? 10);
        $minDays = max(1, (int) ($_POST['min_days'] ?? 1));
        $maxUsage = max(1, (int) ($_POST['max_usage'] ?? 500));
        $appType = in_array($_POST['applicable_type'] ?? '', ['all', 'mobil', 'motor', 'hp'], true) ? $_POST['applicable_type'] : 'all';
        if ($code !== '' && $title !== '') {
            $pdo->prepare('INSERT INTO promos (code, title, subtitle, discount_type, discount_value, min_days, applicable_type, max_usage, valid_from, valid_until, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 1)')
                ->execute([$code, $title, $title, $dtype, $dval, $minDays, $appType, $maxUsage]);
            set_flash('success', "Promo {$code} berhasil ditambahkan.");
        }
    } elseif ($action === 'add_location') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $city = trim((string) ($_POST['city'] ?? ''));
        $addr = trim((string) ($_POST['address'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        if ($name !== '' && $city !== '') {
            $pdo->prepare('INSERT INTO locations (name, city, address, phone, open_hours, is_active) VALUES (?, ?, ?, ?, "07:00 - 22:00 WIB", 1)')
                ->execute([$name, $city, $addr, $phone]);
            set_flash('success', "Cabang {$name} berhasil ditambahkan.");
        }
    } elseif ($action === 'add_currency_rate') {
        $curr = in_array($_POST['currency_code'] ?? '', ['USD', 'SGD', 'IDR'], true) ? $_POST['currency_code'] : 'USD';
        $rate = max(1, (float) ($_POST['rate_to_idr'] ?? 15850));
        $from = $_POST['valid_from'] ?? date('Y-m-d');
        $until = $_POST['valid_until'] ?? date('Y-m-d', strtotime('+180 days'));
        $pdo->prepare('INSERT INTO currency_rates (currency_code, rate_to_idr, valid_from, valid_until) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE rate_to_idr = VALUES(rate_to_idr), valid_until = VALUES(valid_until)')
            ->execute([$curr, $rate, $from, $until]);
        set_flash('success', "Kurs {$curr} = Rp " . number_format($rate, 0, ',', '.') . " disimpan.");
    } elseif ($action === 'sync_fx_api') {
        $fx = import_currency_rates_from_api();
        set_flash('success', "Impor kurs eksternal selesai ({$fx['source']}): {$fx['imported']} mata uang diperbarui.");
    } elseif ($action === 'merge_brands') {
        // Merge duplicate brands with FK reassignment & archive (Feature 95)
        $srcId = (int) ($_POST['source_brand_id'] ?? 0);
        $tgtId = (int) ($_POST['target_brand_id'] ?? 0);
        if ($srcId > 0 && $tgtId > 0 && $srcId !== $tgtId) {
            $src = $pdo->prepare('SELECT * FROM brands WHERE id = ? LIMIT 1');
            $src->execute([$srcId]);
            $srcRow = $src->fetch();
            if ($srcRow) {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE rental_items SET brand_id = ? WHERE brand_id = ?')->execute([$tgtId, $srcId]);
                $pdo->prepare('INSERT INTO merged_records_archive (entity_type, source_id, target_id, snapshot_json, merged_by) VALUES ("brands", ?, ?, ?, ?)')
                    ->execute([$srcId, $tgtId, json_encode($srcRow), $uid]);
                $pdo->prepare('UPDATE brands SET deleted_at = NOW() WHERE id = ?')->execute([$srcId]);
                $pdo->commit();
                set_flash('success', "Merek #{$srcId} digabungkan ke #{$tgtId} dan diarsipkan tanpa memutus relasi.");
            }
        }
    } elseif ($action === 'set_cat_parent') {
        $cid = (int) ($_POST['category_id'] ?? 0);
        $pid = (int) ($_POST['parent_id'] ?? 0);
        try {
            $pdo->prepare('UPDATE categories SET parent_id = ? WHERE id = ?')->execute([$pid > 0 ? $pid : null, $cid]);
            set_flash('success', 'Hierarki kategori diperbarui.');
        } catch (PDOException $e) {
            set_flash('error', 'Ditolak basis data: ' . $e->getMessage());
        }
    } elseif ($action === 'save_settings') {
        foreach (['site_name', 'address', 'email', 'phone', 'hero_title', 'hero_highlight'] as $k) {
            if (isset($_POST[$k])) {
                $pdo->prepare('UPDATE app_settings SET setting_value = ? WHERE setting_key = ?')
                    ->execute([trim((string) $_POST[$k]), $k]);
            }
        }
        set_flash('success', 'Pengaturan situs berhasil disimpan.');
    }
    header('Location: ' . base_url('admin/master.php'));
    exit;
}

$pageTitle = 'Data Master, Kurs, Hierarki & Pengaturan';
require_once __DIR__ . '/_header.php';

$promos = $pdo->query('SELECT * FROM promos WHERE deleted_at IS NULL ORDER BY id DESC')->fetchAll();
$locations = $pdo->query('SELECT * FROM locations WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id ASC')->fetchAll();
$brands = $pdo->query('SELECT * FROM brands WHERE deleted_at IS NULL ORDER BY id ASC')->fetchAll();
$rates = $pdo->query('SELECT * FROM currency_rates ORDER BY valid_from DESC')->fetchAll();

// Recursive CTE for Hierarchical Categories (Feature 94)
$catTree = $pdo->query('
    WITH RECURSIVE cat_tree AS (
        SELECT id, parent_id, name, type, 0 AS depth, CAST(name AS CHAR(255)) AS path
        FROM categories WHERE parent_id IS NULL AND deleted_at IS NULL
        UNION ALL
        SELECT c.id, c.parent_id, c.name, c.type, ct.depth + 1, CONCAT(ct.path, " > ", c.name)
        FROM categories c
        JOIN cat_tree ct ON c.parent_id = ct.id
        WHERE c.deleted_at IS NULL
    )
    SELECT * FROM cat_tree ORDER BY path ASC
')->fetchAll();
$settings = get_settings();
?>

<div class="container" style="padding: 28px 0 60px; display:grid; gap:22px;">
    <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 22px;">
        <div class="panel">
            <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 14px;">Kode Promo &amp; Kuota (<?= count($promos) ?>)</h3>
            <table class="data-table" style="margin-bottom: 18px;">
                <thead><tr><th>Kode</th><th>Diskon</th><th>Kuota</th><th>Min. Hari</th></tr></thead>
                <tbody>
                    <?php foreach ($promos as $pr): ?>
                        <tr>
                            <td><strong><?= e($pr['code']) ?></strong><br><small><?= e($pr['title']) ?></small></td>
                            <td><?= $pr['discount_type'] === 'percent' ? (int) $pr['discount_value'] . '%' : e(format_rupiah($pr['discount_value'])) ?></td>
                            <td><?= (int) $pr['used_count'] ?> / <?= (int) $pr['max_usage'] ?></td>
                            <td><?= (int) $pr['min_days'] ?>h</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="add_promo">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <input type="text" name="code" class="form-control" placeholder="KODE" required>
                    <input type="text" name="title" class="form-control" placeholder="Judul Promo" required>
                    <select name="discount_type" class="form-control"><option value="percent">Persen (%)</option><option value="fixed">Nominal (Rp)</option></select>
                    <input type="number" name="discount_value" class="form-control" placeholder="Nilai" required>
                    <select name="applicable_type" class="form-control"><option value="all">Semua</option><option value="mobil">Mobil</option><option value="motor">Motor</option><option value="hp">HP</option></select>
                    <input type="number" name="max_usage" class="form-control" value="500" min="1" placeholder="Batas Pakai">
                </div>
                <button type="submit" class="btn btn-gold btn-sm" style="margin-top:10px;">+ Tambah Promo</button>
            </form>
        </div>

        <div class="panel">
            <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 14px;">Pengaturan Aplikasi (app_settings)</h3>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_settings">
                <div class="filter-group"><label>Nama Brand</label><input type="text" name="site_name" class="form-control" value="<?= e($settings['site_name'] ?? '') ?>"></div>
                <div class="filter-group"><label>Judul Hero</label><input type="text" name="hero_title" class="form-control" value="<?= e($settings['hero_title'] ?? '') ?>"></div>
                <div class="filter-group"><label>Highlight Hero</label><input type="text" name="hero_highlight" class="form-control" value="<?= e($settings['hero_highlight'] ?? '') ?>"></div>
                <div class="filter-group"><label>Alamat Kantor Pusat</label><input type="text" name="address" class="form-control" value="<?= e($settings['address'] ?? '') ?>"></div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <div class="filter-group"><label>Email</label><input type="text" name="email" class="form-control" value="<?= e($settings['email'] ?? '') ?>"></div>
                    <div class="filter-group"><label>Telepon</label><input type="text" name="phone" class="form-control" value="<?= e($settings['phone'] ?? '') ?>"></div>
                </div>
                <button type="submit" class="btn btn-dark">Simpan Pengaturan</button>
            </form>
        </div>
    </div>

    <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 22px;">
        <div class="panel">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; gap:8px; flex-wrap:wrap;">
                <h3 style="font-size:16px; font-weight:800; margin:0;">Kurs Mata Uang Berlaku per Tanggal (Feature 93)</h3>
                <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="sync_fx_api"><button class="btn btn-outline btn-sm">🔄 Sinkron Kurs API Luar</button></form>
            </div>
            <table class="data-table" style="margin-bottom:12px;">
                <thead><tr><th>Mata Uang</th><th>Kurs ke IDR</th><th>Berlaku Dari - Sampai</th></tr></thead>
                <tbody>
                    <?php foreach ($rates as $rt): ?>
                        <tr>
                            <td><strong><?= e($rt['currency_code']) ?></strong></td>
                            <td>Rp <?= number_format((float) $rt['rate_to_idr'], 2, ',', '.') ?></td>
                            <td><?= e($rt['valid_from']) ?> s.d. <?= e($rt['valid_until']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <form method="post" style="display:grid; grid-template-columns:1fr 1fr 1fr 1fr auto; gap:6px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_currency_rate">
                <select name="currency_code" class="form-control"><option value="USD">USD</option><option value="SGD">SGD</option></select>
                <input type="number" name="rate_to_idr" class="form-control" placeholder="Kurs IDR" required>
                <input type="date" name="valid_from" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                <input type="date" name="valid_until" class="form-control" value="<?= e(date('Y-m-d', strtotime('+180 days'))) ?>" required>
                <button class="btn btn-gold btn-sm">Simpan</button>
            </form>
        </div>

        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Kategori Bertingkat (CTE Rekursif) &amp; Merge Merek Ganda</h3>
            <table class="data-table" style="margin-bottom:12px;">
                <thead><tr><th>Jalur Hierarki (<code>WITH RECURSIVE</code>)</th><th>Jenis</th><th>Kedalaman</th></tr></thead>
                <tbody>
                    <?php foreach ($catTree as $ct): ?>
                        <tr><td><?= e($ct['path']) ?></td><td><?= e(strtoupper($ct['type'])) ?></td><td>Level <?= (int) $ct['depth'] ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <form method="post" style="display:flex; gap:6px; margin-bottom:12px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="set_cat_parent">
                <select name="category_id" class="form-control"><?php foreach ($catTree as $ct): ?><option value="<?= (int) $ct['id'] ?>"><?= e($ct['name']) ?></option><?php endforeach; ?></select>
                <select name="parent_id" class="form-control"><option value="0">-- Induk Utama --</option><?php foreach ($catTree as $ct): ?><option value="<?= (int) $ct['id'] ?>">Anak dari: <?= e($ct['name']) ?></option><?php endforeach; ?></select>
                <button class="btn btn-outline btn-sm">Set Induk</button>
            </form>
            <form method="post" style="display:flex; gap:6px;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="merge_brands">
                <select name="source_brand_id" class="form-control"><?php foreach ($brands as $br): ?><option value="<?= (int) $br['id'] ?>">Sumber: <?= e($br['name']) ?></option><?php endforeach; ?></select>
                <select name="target_brand_id" class="form-control"><?php foreach ($brands as $br): ?><option value="<?= (int) $br['id'] ?>">Gabung ke: <?= e($br['name']) ?></option><?php endforeach; ?></select>
                <button class="btn btn-dark btn-sm">Gabung Merek</button>
            </form>
        </div>
    </div>

    <div class="panel">
        <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 14px;">Lokasi Cabang (<?= count($locations) ?>)</h3>
        <div style="display:grid; grid-template-columns: 1.5fr 1fr; gap: 20px;">
            <table class="data-table">
                <thead><tr><th>Cabang</th><th>Kota</th><th>Alamat</th><th>Jam Operasional</th></tr></thead>
                <tbody>
                    <?php foreach ($locations as $loc): ?>
                        <tr><td><strong><?= e($loc['name']) ?></strong></td><td><?= e($loc['city']) ?></td><td><?= e($loc['address']) ?></td><td><?= e($loc['open_hours']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="add_location">
                <div class="filter-group"><input type="text" name="name" class="form-control" placeholder="Nama Hub Cabang" required></div>
                <div class="filter-group"><input type="text" name="city" class="form-control" placeholder="Kota" required></div>
                <div class="filter-group"><input type="text" name="address" class="form-control" placeholder="Alamat Lengkap" required></div>
                <div class="filter-group"><input type="text" name="phone" class="form-control" placeholder="No. Telepon" required></div>
                <button type="submit" class="btn btn-gold btn-sm">+ Tambah Cabang</button>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
