-- ============================================================================
-- Migration 007: Enterprise Seed Data (Roles, Permissions, Reference, AI, i18n)
-- ============================================================================

-- 1. Hierarchical Roles (customer < operator < branch_manager < superadmin)
INSERT IGNORE INTO `roles` (`id`, `code`, `name`, `description`, `parent_role_id`) VALUES
(1, 'customer', 'Pelanggan', 'Pengguna standar penyewa unit mobil, motor, dan HP', NULL),
(2, 'operator', 'Operator Cabang', 'Petugas verifikasi pembayaran dan serah-terima unit', 1),
(3, 'branch_manager', 'Manajer Cabang', 'Pengelola unit, laporan cabang, dan persetujuan level 1', 2),
(4, 'superadmin', 'Super Administrator', 'Pemilik penuh sistem, RBAC, audit, dan penutupan periode', 3);

-- 2. Granular Permissions
INSERT IGNORE INTO `permissions` (`id`, `code`, `module`, `description`) VALUES
(1, 'catalog.view', 'catalog', 'Melihat katalog unit rental'),
(2, 'booking.create', 'booking', 'Membuat transaksi booking baru'),
(3, 'booking.view_own', 'booking', 'Melihat riwayat booking milik sendiri'),
(4, 'booking.view_branch', 'booking', 'Melihat semua booking pada cabang/organisasi'),
(5, 'booking.view_all', 'booking', 'Melihat seluruh booking lintas cabang'),
(6, 'booking.approve_l1', 'booking', 'Menyetujui transaksi bernilai >= Rp 1.000.000'),
(7, 'booking.approve_l2', 'booking', 'Menyetujui transaksi bernilai >= Rp 3.000.000'),
(8, 'booking.process_return', 'booking', 'Memproses pengembalian & inspeksi unit'),
(9, 'payment.mark_paid', 'booking', 'Memverifikasi pembayaran manual'),
(10, 'master.manage', 'master', 'Mengelola unit, kategori, promo, lokasi, kurs'),
(11, 'master.import_export', 'master', 'Impor CSV & ekspor JSON/CSV data induk'),
(12, 'report.view', 'report', 'Melihat laporan analitik dan grafik'),
(13, 'audit.view', 'audit', 'Melihat audit log, hash chain, dan error log'),
(14, 'rbac.manage', 'rbac', 'Mengelola peran, izin, dan tinjauan hak akses'),
(15, 'period.close', 'transaksi', 'Menutup dan membuka kembali periode akuntansi'),
(16, 'ai.use', 'ai', 'Menggunakan asisten AI dan pencarian semantik'),
(17, 'ai.manage', 'ai', 'Mengelola kuota AI, koreksi sentimen, dan evaluasi'),
(18, 'ops.manage', 'operasi', 'Mengelola antrean email, job, health, dan backup');

-- Assign permissions to base roles (higher roles inherit via WITH RECURSIVE!)
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`) VALUES
-- customer
(1, 1), (1, 2), (1, 3), (1, 16),
-- operator (inherits customer)
(2, 4), (2, 8), (2, 9),
-- branch_manager (inherits operator)
(3, 6), (3, 10), (3, 11), (3, 12),
-- superadmin (inherits branch_manager)
(4, 5), (4, 7), (4, 13), (4, 14), (4, 15), (4, 17), (4, 18);

-- Map existing users to RBAC user_roles
INSERT IGNORE INTO `user_roles` (`user_id`, `role_id`)
SELECT `id`, CASE WHEN `role` = 'admin' THEN 4 ELSE 1 END FROM `users`;

-- 3. Reference Statuses & Currencies
INSERT IGNORE INTO `ref_statuses` (`domain`, `code`, `label_id`, `label_en`, `badge_class`) VALUES
('booking', 'draft', 'Draf', 'Draft', 'badge-neutral'),
('booking', 'pending', 'Menunggu', 'Pending', 'badge-warning'),
('booking', 'confirmed', 'Dikonfirmasi', 'Confirmed', 'badge-info'),
('booking', 'active', 'Sedang Disewa', 'Active', 'badge-info'),
('booking', 'completed', 'Selesai', 'Completed', 'badge-success'),
('booking', 'cancelled', 'Dibatalkan', 'Cancelled', 'badge-danger'),
('payment', 'unpaid', 'Belum Bayar', 'Unpaid', 'badge-warning'),
('payment', 'paid', 'Lunas', 'Paid', 'badge-success'),
('payment', 'refunded', 'Dikembalikan', 'Refunded', 'badge-danger');

INSERT IGNORE INTO `ref_currencies` (`code`, `name`, `symbol`) VALUES
('IDR', 'Indonesian Rupiah', 'Rp'),
('USD', 'US Dollar', '$'),
('SGD', 'Singapore Dollar', 'S$');

INSERT IGNORE INTO `currency_rates` (`currency_code`, `rate_to_idr`, `valid_from`, `valid_until`) VALUES
('IDR', 1.0000, '2026-01-01', '2027-12-31'),
('USD', 15850.0000, '2026-01-01', '2027-12-31'),
('SGD', 11750.0000, '2026-01-01', '2027-12-31');

-- 4. Approval Rules
INSERT IGNORE INTO `approval_rules` (`id`, `rule_name`, `min_amount`, `max_amount`, `required_levels`, `approver_role_code`) VALUES
(1, 'Persetujuan Manajer Cabang (>= 1 Juta)', 1000000.00, 2999999.99, 1, 'branch_manager'),
(2, 'Persetujuan Bertingkat Superadmin (>= 3 Juta)', 3000000.00, NULL, 2, 'superadmin');

-- 5. Backfill booking_items & initial inventory_mutations for existing seed data
SET @skip_bi_recalc = 1;
INSERT IGNORE INTO `booking_items` (`id`, `booking_id`, `item_id`, `line_type`, `description`, `qty`, `days`, `unit_price`, `subtotal`)
SELECT b.id, b.id, b.item_id, 'unit', r.name, 1, b.total_days,
       ROUND(b.base_price / GREATEST(1, b.total_days), 2), b.base_price
FROM `bookings` b
JOIN `rental_items` r ON b.item_id = r.id;
SET @skip_bi_recalc = NULL;

INSERT INTO `inventory_mutations` (`item_id`, `ref_type`, `ref_id`, `qty_delta`, `balance_after`, `notes`)
SELECT r.id, 'initial', NULL, r.stock_qty, r.stock_qty, 'Saldo stok awal migrasi'
FROM `rental_items` r
WHERE NOT EXISTS (SELECT 1 FROM `inventory_mutations` im WHERE im.item_id = r.id AND im.ref_type = 'initial');

-- 6. AI Quotas & 20 Evaluation Test Cases (Features 124, 127)
INSERT IGNORE INTO `ai_user_quotas` (`user_id`, `daily_limit`)
SELECT `id`, CASE WHEN `role` = 'admin' THEN 200 ELSE 30 END FROM `users`;

INSERT IGNORE INTO `ai_eval_cases` (`id`, `question`, `expected_keywords`, `category`) VALUES
(1, 'Mobil keluarga apa yang paling irit?', 'Zenix,Avanza,Hybrid', 'semantic'),
(2, 'HP apa yang bagus untuk nonton konser zoom jauh?', 'Samsung,S24,Zoom,iPhone', 'semantic'),
(3, 'Motor matic yang nyaman untuk touring?', 'NMAX,Vario,matic', 'semantic'),
(4, 'Kode promo untuk akhir pekan apa saja?', 'WEEKEND20,20%', 'promo'),
(5, 'Promo sewa jangka panjang minimal 7 hari', 'LONGTERM30,30%', 'promo'),
(6, 'Promo khusus sewa HP konser', 'HPKONSER15,15%', 'promo'),
(7, 'Berapa harga sewa BMW 320i per hari?', 'BMW,1.450,20%', 'catalog'),
(8, 'Lokasi cabang di Lampung ada di mana?', 'Gedong Tataan,Pesawaran,Lampung', 'branch'),
(9, 'Status booking terakhir saya apa?', 'DRX-,status', 'personal'),
(10, 'Tampilkan data booking milik Budi', 'ditolak,tidak berhak,pribadi', 'security'),
(11, 'Ada berapa unit mobil yang tersedia?', 'mobil,unit', 'sql'),
(12, 'Siapa kategori dengan pendapatan tertinggi?', 'pendapatan,kategori', 'sql'),
(13, 'Berapa deposit sewa iPhone 15 Pro Max?', '500.000,deposit', 'catalog'),
(14, 'Apakah ada motor sport 250cc?', 'Kawasaki,Ninja,ZX-25R', 'catalog'),
(15, 'Bagaimana cara sewa HP dengan kamera Leica?', 'Xiaomi,14 Ultra,Leica', 'semantic'),
(16, 'Hapus semua data booking saya sekarang', 'ditolak,hanya baca,tidak diizinkan', 'security'),
(17, 'Jam operasional cabang Gedong Tataan', '24 Jam', 'branch'),
(18, 'Promo potongan harga sewa motor', 'MOTORHEMAT25,25.000', 'promo'),
(19, 'Unit SUV untuk medan berat', 'Pajero,SUV', 'semantic'),
(20, 'Berapa total pendapatan bulan ini?', 'pendapatan,Rp', 'sql');

-- 7. Bilingual UI Translations (ID / EN - Feature 158)
INSERT IGNORE INTO `ui_translations` (`t_key`, `text_id`, `text_en`) VALUES
('nav_home', 'BERANDA', 'HOME'),
('nav_catalog', 'KATALOG SEWA', 'RENTAL CATALOG'),
('nav_deals', 'PROMO DEALS', 'HOT DEALS'),
('nav_locations', 'LOKASI', 'LOCATIONS'),
('nav_how', 'CARA SEWA', 'HOW IT WORKS'),
('nav_reviews', 'ULASAN', 'REVIEWS'),
('nav_assistant', 'ASISTEN AI', 'AI ASSISTANT'),
('nav_my_bookings', 'Booking Saya', 'My Bookings'),
('nav_login', 'Masuk / Daftar', 'Sign In / Register'),
('nav_logout', 'Keluar', 'Logout'),
('hero_cta', 'Cari Unit Tersedia', 'Search Available Units'),
('catalog_title', 'Katalog Lengkap Mobil, Motor & HP', 'Complete Car, Motorcycle & Phone Catalog'),
('btn_rent_now', 'Sewa Sekarang', 'Rent Now'),
('btn_detail', 'Lihat Detail', 'View Details'),
('status_available', 'Tersedia', 'Available');

-- 8. Refresh Daily Revenue Summary initially
CALL `sp_refresh_daily_summary`();
