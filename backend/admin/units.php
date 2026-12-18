<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$adminUser = require_permission('master.manage');
$pdo = db();
$uid = (int) $adminUser['id'];
$isSuper = has_permission('booking.view_all', $adminUser);
$orgId = (int) ($adminUser['organization_id'] ?? 1);
$orgFilter = $isSuper ? '' : ' AND r.organization_id = ' . $orgId;

// Export CSV / JSON (Feature 96)
if (isset($_GET['export']) && in_array($_GET['export'], ['csv', 'json'], true)) {
    require_permission('master.import_export');
        $rows = $pdo->query("
        SELECT r.id, r.item_type, r.name, r.slug, r.plate_or_imei, r.year, r.color,
               r.daily_price, r.discount_percent, r.deposit_amount, r.stock_qty, r.status,
               c.name AS category_name, b.name AS brand_name, l.name AS location_name
        FROM rental_items r
        JOIN categories c ON c.id = r.category_id
        JOIN brands b ON b.id = r.brand_id
        JOIN locations l ON l.id = r.location_id
        WHERE r.deleted_at IS NULL {$orgFilter}
        ORDER BY r.id ASC
    ")->fetchAll();

    log_activity($uid, 'admin/units.php', 'export_' . $_GET['export'], 'Ekspor ' . count($rows) . ' unit');
    if ($_GET['export'] === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="rental_items_export.json"');
        echo json_encode(['count' => count($rows), 'items' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rental_items_export.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    if (!empty($rows)) {
        fputcsv($out, array_keys($rows[0]));
        foreach ($rows as $r) {
            fputcsv($out, $r);
        }
    }
    fclose($out);
    exit;
}

$importReport = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';
    if ($action === 'add_unit') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $type = in_array($_POST['item_type'] ?? '', ['mobil', 'motor', 'hp'], true) ? $_POST['item_type'] : 'mobil';
        $catId = (int) ($_POST['category_id'] ?? 1);
        $brandId = (int) ($_POST['brand_id'] ?? 1);
        $locId = (int) ($_POST['location_id'] ?? 1);
        $plate = trim((string) ($_POST['plate_or_imei'] ?? ''));
        $year = (int) ($_POST['year'] ?? date('Y'));
        $color = trim((string) ($_POST['color'] ?? 'Hitam'));
        $specOne = trim((string) ($_POST['spec_one'] ?? ''));
        $specTwo = trim((string) ($_POST['spec_two'] ?? ''));
        $price = (float) ($_POST['daily_price'] ?? 0);
        $discount = max(0, min(90, (int) ($_POST['discount_percent'] ?? 0)));
        $deposit = (float) ($_POST['deposit_amount'] ?? 0);
        $desc = trim((string) ($_POST['description'] ?? ''));
        $defaultImg = match ($type) {
            'motor' => 'assets/images/items/motor-matic.png',
            'hp' => 'assets/images/items/hp-iphone.png',
            default => 'assets/images/items/car-city.png',
        };
        $image = trim((string) ($_POST['image'] ?? '')) ?: $defaultImg;
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name)) . '-' . substr(bin2hex(random_bytes(2)), 0, 4);

        if ($name !== '' && $price > 0) {
            $pdo->prepare('
                INSERT INTO rental_items (
                    organization_id, category_id, brand_id, location_id, item_type, name, slug, plate_or_imei,
                    year, color, spec_one, spec_two, daily_price, discount_percent, deposit_amount,
                    stock_qty, status, is_featured, is_top_deal, image, description
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, "available", 1, ?, ?, ?)
            ')->execute([
                $orgId, $catId, $brandId, $locId, $type, $name, $slug, $plate,
                $year, $color, $specOne, $specTwo, $price, $discount, $deposit,
                $discount > 0 ? 1 : 0, $image, $desc,
            ]);
            $newId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO inventory_mutations (item_id, ref_type, qty_delta, balance_after, notes, created_by) VALUES (?, "initial", 1, 1, "Stok unit baru", ?)')
                ->execute([$newId, $uid]);
            $vec = ai_tokenize($type . ' ' . $name . ' ' . $specOne . ' ' . $specTwo . ' ' . $desc);
            $pdo->prepare('INSERT INTO item_embeddings (item_id, vector_json) VALUES (?, ?) ON DUPLICATE KEY UPDATE vector_json = VALUES(vector_json)')
                ->execute([$newId, json_encode($vec)]);
            cache_invalidate_tag('dashboard');
            set_flash('success', "Unit {$name} berhasil ditambahkan!");
        }
    } elseif ($action === 'edit_unit') {
        $id = (int) ($_POST['item_id'] ?? 0);
        $oldStmt = $pdo->prepare('SELECT * FROM rental_items WHERE id = ? LIMIT 1');
        $oldStmt->execute([$id]);
        $old = $oldStmt->fetch();
        if ($old) {
            // Save snapshot to master_versions (Feature 32)
            $pdo->prepare('INSERT INTO master_versions (entity_type, entity_id, version_no, snapshot_json, changed_by, change_reason) VALUES ("rental_items", ?, ?, ?, ?, ?)')
                ->execute([$id, (int) $old['version_no'], json_encode($old), $uid, trim((string) ($_POST['change_reason'] ?? 'Pembaruan admin'))]);

            $name = trim((string) ($_POST['name'] ?? $old['name']));
            $price = max(1, (float) ($_POST['daily_price'] ?? $old['daily_price']));
            $disc = max(0, min(90, (int) ($_POST['discount_percent'] ?? $old['discount_percent'])));
            $pdo->prepare('UPDATE rental_items SET name = ?, daily_price = ?, discount_percent = ?, version_no = version_no + 1 WHERE id = ?')
                ->execute([$name, $price, $disc, $id]);
            cache_invalidate_tag('dashboard');
            set_flash('success', "Unit {$name} diperbarui (versi sebelumnya disimpan).");
        }
    } elseif ($action === 'restore_version') {
        $mvId = (int) ($_POST['version_id'] ?? 0);
        $mvStmt = $pdo->prepare('SELECT * FROM master_versions WHERE id = ? LIMIT 1');
        $mvStmt->execute([$mvId]);
        $mv = $mvStmt->fetch();
        if ($mv) {
            $snap = json_decode($mv['snapshot_json'], true);
            if (is_array($snap)) {
                $pdo->prepare('UPDATE rental_items SET name = ?, daily_price = ?, discount_percent = ?, version_no = version_no + 1 WHERE id = ?')
                    ->execute([$snap['name'], $snap['daily_price'], $snap['discount_percent'], $mv['entity_id']]);
                set_flash('success', "Versi v{$mv['version_no']} berhasil dipulihkan!");
            }
        }
    } elseif ($action === 'update_status') {
        $id = (int) ($_POST['item_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['available', 'rented', 'maintenance'], true) ? $_POST['status'] : 'available';
        $pdo->prepare('UPDATE rental_items SET status = ? WHERE id = ?')->execute([$status, $id]);
        set_flash('success', 'Status unit diperbarui.');
    } elseif ($action === 'soft_delete') {
        $id = (int) ($_POST['item_id'] ?? 0);
        $pdo->prepare('UPDATE rental_items SET deleted_at = NOW() WHERE id = ?')->execute([$id]);
        set_flash('info', 'Unit dihapus lembut (soft delete) dan dapat dipulihkan.');
    } elseif ($action === 'restore_soft') {
        $id = (int) ($_POST['item_id'] ?? 0);
        $pdo->prepare('UPDATE rental_items SET deleted_at = NULL WHERE id = ?')->execute([$id]);
        set_flash('success', 'Unit berhasil dipulihkan!');
    } elseif ($action === 'bulk_import_csv' && isset($_FILES['csv_file'])) {
        require_permission('master.import_export');
        $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
        $imported = 0;
        $skipped = 0;
        $errors = [];
        $rowNo = 0;
        if ($handle) {
            $header = fgetcsv($handle);
            while (($row = fgetcsv($handle)) !== false) {
                $rowNo++;
                if (count($row) < 5) {
                    $errors[] = "Baris {$rowNo}: kolom kurang (minimal item_type,name,slug,plate_or_imei,daily_price).";
                    continue;
                }
                [$type, $name, $slug, $plate, $price] = array_map('trim', array_slice($row, 0, 5));
                if (!in_array($type, ['mobil', 'motor', 'hp'], true) || $name === '' || $slug === '' || (float) $price <= 0) {
                    $errors[] = "Baris {$rowNo} ({$name}): tipe tidak valid atau harga <= 0.";
                    continue;
                }
                // Idempotent duplicate slug check (Feature 33)
                $dup = $pdo->prepare('SELECT id FROM rental_items WHERE slug = ? LIMIT 1');
                $dup->execute([$slug]);
                if ($dup->fetch()) {
                    $skipped++;
                    continue;
                }
                $catId = $type === 'mobil' ? 1 : ($type === 'motor' ? 4 : 6);
                $defaultImg = $type === 'motor' ? 'assets/images/items/motor-matic.png' : ($type === 'hp' ? 'assets/images/items/hp-iphone.png' : 'assets/images/items/car-city.png');
                $pdo->prepare('INSERT INTO rental_items (category_id, brand_id, location_id, item_type, name, slug, plate_or_imei, year, color, spec_one, spec_two, daily_price, deposit_amount, stock_qty, image, description) VALUES (?, 1, 1, ?, ?, ?, ?, 2025, "Hitam", "Standar", "Otomatis", ?, 300000, 1, ?, ?)')
                    ->execute([$catId, $type, $name, $slug, $plate, (float) $price, $defaultImg, "Unit impor {$name}"]);
                $imported++;
            }
            fclose($handle);
        }
        $importReport = ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
    }

    if ($importReport === null) {
        header('Location: ' . base_url('admin/units.php'));
        exit;
    }
}

$pageTitle = 'Kelola Unit & Data Induk';
require_once __DIR__ . '/_header.php';

$q = trim((string) ($_GET['q'] ?? ''));
$showDeleted = isset($_GET['deleted']) && $_GET['deleted'] === '1';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$where = [$showDeleted ? 'r.deleted_at IS NOT NULL' : 'r.deleted_at IS NULL'];
$params = [];
if (!$isSuper) {
    $where[] = 'r.organization_id = ?';
    $params[] = $orgId;
}
if ($q !== '') {
    $where[] = '(r.name LIKE ? OR r.plate_or_imei LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}

$cStmt = $pdo->prepare('SELECT COUNT(*) FROM rental_items r WHERE ' . implode(' AND ', $where));
$cStmt->execute($params);
$totalRows = (int) $cStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));

$iStmt = $pdo->prepare('
    SELECT r.*, c.name AS category_name, b.name AS brand_name, l.city
    FROM rental_items r
    JOIN categories c ON r.category_id = c.id
    JOIN brands b ON r.brand_id = b.id
    JOIN locations l ON r.location_id = l.id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY r.id DESC
    LIMIT ? OFFSET ?
');
$iStmt->execute([...$params, $perPage, $offset]);
$items = $iStmt->fetchAll();

$versions = $pdo->query("SELECT mv.*, r.name AS current_name FROM master_versions mv LEFT JOIN rental_items r ON r.id = mv.entity_id WHERE mv.entity_type = 'rental_items' ORDER BY mv.id DESC LIMIT 8")->fetchAll();
$categories = $pdo->query('SELECT * FROM categories WHERE deleted_at IS NULL ORDER BY sort_order ASC')->fetchAll();
$brands = $pdo->query('SELECT * FROM brands WHERE deleted_at IS NULL ORDER BY name ASC')->fetchAll();
$locations = $pdo->query('SELECT * FROM locations WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id ASC')->fetchAll();
?>

<div class="container" style="padding: 28px 0 60px; display:grid; gap:22px;">
    <?php if ($importReport !== null): ?>
        <div class="alert alert-info">
            <strong>Laporan Impor CSV:</strong> Berhasil masuk: <strong><?= $importReport['imported'] ?></strong>, Duplikat dilewati (idempoten): <strong><?= $importReport['skipped'] ?></strong>, Error: <strong><?= count($importReport['errors']) ?></strong>
            <?php if (!empty($importReport['errors'])): ?>
                <ul style="margin:6px 0 0 18px;"><?php foreach ($importReport['errors'] as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div style="display:grid; grid-template-columns: 340px 1fr; gap: 22px; align-items:start;">
        <div style="display:grid; gap:18px;">
            <div class="panel">
                <h3 style="font-size: 16px; font-weight: 800; margin-bottom: 14px;">+ Tambah Unit Baru</h3>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="add_unit">
                    <div class="filter-group"><label>Jenis</label><select name="item_type" class="form-control"><option value="mobil">Mobil</option><option value="motor">Motor</option><option value="hp">HP</option></select></div>
                    <div class="filter-group"><label>Nama Unit</label><input type="text" name="name" class="form-control" required></div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                        <div class="filter-group"><label>Kategori</label><select name="category_id" class="form-control"><?php foreach ($categories as $cat): ?><option value="<?= (int) $cat['id'] ?>"><?= e($cat['name']) ?></option><?php endforeach; ?></select></div>
                        <div class="filter-group"><label>Merek</label><select name="brand_id" class="form-control"><?php foreach ($brands as $br): ?><option value="<?= (int) $br['id'] ?>"><?= e($br['name']) ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                        <div class="filter-group"><label>Cabang</label><select name="location_id" class="form-control"><?php foreach ($locations as $loc): ?><option value="<?= (int) $loc['id'] ?>"><?= e($loc['city']) ?></option><?php endforeach; ?></select></div>
                        <div class="filter-group"><label>Plat / IMEI</label><input type="text" name="plate_or_imei" class="form-control" required></div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                        <div class="filter-group"><label>Spek 1</label><input type="text" name="spec_one" class="form-control" required></div>
                        <div class="filter-group"><label>Spek 2</label><input type="text" name="spec_two" class="form-control" required></div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                        <div class="filter-group"><label>Tarif/Hari</label><input type="number" name="daily_price" class="form-control" min="1000" required></div>
                        <div class="filter-group"><label>Diskon (%)</label><input type="number" name="discount_percent" class="form-control" value="0" min="0" max="90"></div>
                    </div>
                    <div class="filter-group"><label>Deposit</label><input type="number" name="deposit_amount" class="form-control" value="300000" min="0"></div>
                    <div class="filter-group"><label>Deskripsi</label><textarea name="description" rows="2" class="form-control" required></textarea></div>
                    <button type="submit" class="btn btn-gold" style="width:100%;">Simpan Unit</button>
                </form>
            </div>

            <div class="panel">
                <h3 style="font-size: 15px; font-weight: 800; margin-bottom: 8px;">Impor Massal CSV (Validasi per Baris)</h3>
                <p style="font-size:12px; color:var(--text-muted); margin-bottom:8px;">Format kolom: <code>item_type,name,slug,plate_or_imei,daily_price</code></p>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="bulk_import_csv">
                    <input type="file" name="csv_file" accept=".csv" class="form-control" required style="margin-bottom:8px;">
                    <button type="submit" class="btn btn-dark btn-sm" style="width:100%;">Impor CSV</button>
                </form>
            </div>
        </div>

        <div style="display:grid; gap:18px;">
            <div class="panel data-table-wrap">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                    <h3 style="font-size:16px; font-weight:800;">Daftar Unit (<?= $totalRows ?>)</h3>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <form method="get" style="display:flex; gap:6px;">
                            <input type="text" name="q" class="form-control" placeholder="Cari nama / plat..." value="<?= e($q) ?>" style="width:170px;">
                            <button type="submit" class="btn btn-outline btn-sm">Cari</button>
                        </form>
                        <a href="<?= e(base_url('admin/units.php?deleted=' . ($showDeleted ? '0' : '1'))) ?>" class="btn btn-outline btn-sm"><?= $showDeleted ? 'Lihat Aktif' : 'Sampah (Soft Delete)' ?></a>
                        <a href="<?= e(base_url('admin/units.php?export=csv')) ?>" class="btn btn-outline btn-sm">📥 CSV</a>
                        <a href="<?= e(base_url('admin/units.php?export=json')) ?>" class="btn btn-outline btn-sm">📥 JSON</a>
                    </div>
                </div>

                <table class="data-table">
                    <thead><tr><th>Unit</th><th>Jenis</th><th>Harga / Diskon</th><th>Versi</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($items as $it): ?>
                            <tr>
                                <td><strong><?= e($it['name']) ?></strong><br><small><?= e($it['brand_name']) ?> · <?= e($it['plate_or_imei']) ?></small></td>
                                <td><span class="badge badge-info"><?= e(strtoupper($it['item_type'])) ?></span></td>
                                <td><?= e(format_rupiah($it['daily_price'])) ?> <small>(Disc <?= (int) $it['discount_percent'] ?>%)</small></td>
                                <td>v<?= (int) ($it['version_no'] ?? 1) ?></td>
                                <td>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_status"><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                                        <select name="status" class="form-control" style="font-size:12px; padding:4px;" onchange="this.form.submit()">
                                            <?php foreach (['available', 'rented', 'maintenance'] as $st): ?>
                                                <option value="<?= $st ?>" <?= $it['status'] === $st ? 'selected' : '' ?>><?= strtoupper($st) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </td>
                                <td style="display:flex; gap:6px;">
                                    <?php if ($showDeleted): ?>
                                        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="restore_soft"><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>"><button class="btn btn-gold btn-sm">Pulihkan</button></form>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-outline btn-sm" onclick="openEditUnit(<?= (int) $it['id'] ?>, '<?= e(addslashes($it['name'])) ?>', <?= (float) $it['daily_price'] ?>, <?= (int) $it['discount_percent'] ?>)">Ubah</button>
                                        <form method="post" onsubmit="return confirm('Hapus lembut unit ini?');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="soft_delete"><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
                                            <button class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ($totalPages > 1): ?>
                    <div style="display:flex; gap:6px; margin-top:14px;">
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <a href="<?= e(base_url('admin/units.php?page=' . $p . '&q=' . urlencode($q) . '&deleted=' . ($showDeleted ? '1' : '0'))) ?>" class="btn btn-sm <?= $p === $page ? 'btn-gold' : 'btn-outline' ?>"><?= $p ?></a>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="panel data-table-wrap">
                <h3 style="font-size:15px; font-weight:800; margin-bottom:10px;">Riwayat Versi Data Induk (Feature 32)</h3>
                <table class="data-table">
                    <thead><tr><th>Unit</th><th>Versi Lama</th><th>Alasan</th><th>Waktu</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($versions as $v): ?>
                            <tr>
                                <td><?= e($v['current_name'] ?? ('ID #' . $v['entity_id'])) ?></td>
                                <td>v<?= (int) $v['version_no'] ?></td>
                                <td><?= e($v['change_reason'] ?? '-') ?></td>
                                <td><?= e($v['created_at']) ?></td>
                                <td>
                                    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="restore_version"><input type="hidden" name="version_id" value="<?= (int) $v['id'] ?>"><button class="btn btn-outline btn-sm">Pulihkan Versi Ini</button></form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal-backdrop" id="editUnitModal">
    <div class="modal-box">
        <h3 style="font-size:18px; font-weight:800; margin-bottom:12px;">Ubah Unit (Simpan Riwayat Versi)</h3>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="edit_unit">
            <input type="hidden" name="item_id" id="euId">
            <div class="filter-group"><label>Nama Unit</label><input type="text" name="name" id="euName" class="form-control" required></div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                <div class="filter-group"><label>Tarif Harian</label><input type="number" name="daily_price" id="euPrice" class="form-control" required></div>
                <div class="filter-group"><label>Diskon (%)</label><input type="number" name="discount_percent" id="euDisc" class="form-control" min="0" max="90"></div>
            </div>
            <div class="filter-group"><label>Alasan Perubahan</label><input type="text" name="change_reason" class="form-control" value="Penyesuaian tarif" required></div>
            <div style="display:flex; gap:8px; justify-content:flex-end;">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('editUnitModal').classList.remove('open')">Batal</button>
                <button type="submit" class="btn btn-gold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
<script>
function openEditUnit(id, name, price, disc) {
    document.getElementById('euId').value = id;
    document.getElementById('euName').value = name;
    document.getElementById('euPrice').value = price;
    document.getElementById('euDisc').value = disc;
    document.getElementById('editUnitModal').classList.add('open');
}
</script>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
