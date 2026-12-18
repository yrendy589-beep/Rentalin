-- ============================================================================
-- DriveX RentAll - Multi-Category Rental Platform (Mobil, Motor & HP)
-- Database: rentall_db (12 Tables)
-- Engine: InnoDB | Charset: utf8mb4_unicode_ci
-- ============================================================================

DROP DATABASE IF EXISTS `rentall_db`;
CREATE DATABASE `rentall_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `rentall_db`;

-- 1. Tabel Pengguna (Customers & Admins)
CREATE TABLE `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(120) NOT NULL UNIQUE,
    `phone` VARCHAR(25) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
    `address` TEXT NULL,
    `ktp_number` VARCHAR(32) NULL,
    `sim_number` VARCHAR(32) NULL,
    `avatar` VARCHAR(255) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Tabel Kategori Rental (Mobil, Motor, HP)
CREATE TABLE `categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `type` ENUM('mobil', 'motor', 'hp') NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `slug` VARCHAR(90) NOT NULL UNIQUE,
    `description` VARCHAR(255) NULL,
    `icon` VARCHAR(50) NOT NULL DEFAULT 'car',
    `image` VARCHAR(255) NOT NULL,
    `starting_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `spec_primary_label` VARCHAR(60) NOT NULL DEFAULT '',
    `spec_secondary_label` VARCHAR(60) NOT NULL DEFAULT '',
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. Tabel Lokasi Cabang / Pengambilan & Pengembalian
CREATE TABLE `locations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `city` VARCHAR(80) NOT NULL,
    `address` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `open_hours` VARCHAR(60) NOT NULL DEFAULT '07:00 - 22:00 WIB',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 4. Tabel Merek / Brand (Mobil, Motor, HP)
CREATE TABLE `brands` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(80) NOT NULL,
    `type` ENUM('mobil', 'motor', 'hp', 'all') NOT NULL DEFAULT 'all',
    `country` VARCHAR(60) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 5. Tabel Unit Rental (Mobil, Motor, dan Smartphone/HP)
CREATE TABLE `rental_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT UNSIGNED NOT NULL,
    `brand_id` INT UNSIGNED NOT NULL,
    `location_id` INT UNSIGNED NOT NULL,
    `item_type` ENUM('mobil', 'motor', 'hp') NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(140) NOT NULL UNIQUE,
    `plate_or_imei` VARCHAR(50) NOT NULL,
    `year` SMALLINT UNSIGNED NOT NULL,
    `color` VARCHAR(40) NOT NULL,
    `spec_one` VARCHAR(60) NOT NULL COMMENT 'Misal: 5 Kursi / 160cc / 256GB',
    `spec_two` VARCHAR(60) NOT NULL COMMENT 'Misal: Automatic / Matic / 5G OLED',
    `daily_price` DECIMAL(12,2) NOT NULL,
    `discount_percent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `deposit_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('available', 'rented', 'maintenance') NOT NULL DEFAULT 'available',
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `is_top_deal` TINYINT(1) NOT NULL DEFAULT 0,
    `image` VARCHAR(255) NOT NULL,
    `description` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_items_category` FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_items_brand` FOREIGN KEY (`brand_id`) REFERENCES `brands`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_items_location` FOREIGN KEY (`location_id`) REFERENCES `locations`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 6. Tabel Spesifikasi Detail Unit (Key-Value per Unit)
CREATE TABLE `item_specifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `item_id` INT UNSIGNED NOT NULL,
    `spec_key` VARCHAR(80) NOT NULL,
    `spec_value` VARCHAR(120) NOT NULL,
    CONSTRAINT `fk_specs_item` FOREIGN KEY (`item_id`) REFERENCES `rental_items`(`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7. Tabel Kode Promo & Penawaran Khusus
CREATE TABLE `promos` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(30) NOT NULL UNIQUE,
    `title` VARCHAR(100) NOT NULL,
    `subtitle` VARCHAR(160) NULL,
    `discount_type` ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
    `discount_value` DECIMAL(12,2) NOT NULL,
    `min_days` INT UNSIGNED NOT NULL DEFAULT 1,
    `applicable_type` ENUM('all', 'mobil', 'motor', 'hp') NOT NULL DEFAULT 'all',
    `valid_from` DATE NOT NULL,
    `valid_until` DATE NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 8. Tabel Pemesanan / Booking
CREATE TABLE `bookings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_code` VARCHAR(30) NOT NULL UNIQUE,
    `user_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `pickup_location_id` INT UNSIGNED NOT NULL,
    `dropoff_location_id` INT UNSIGNED NOT NULL,
    `promo_id` INT UNSIGNED NULL,
    `rental_mode` ENUM('harian', 'one_way', 'jangka_panjang') NOT NULL DEFAULT 'harian',
    `pickup_date` DATE NOT NULL,
    `pickup_time` TIME NOT NULL DEFAULT '09:00:00',
    `dropoff_date` DATE NOT NULL,
    `dropoff_time` TIME NOT NULL DEFAULT '09:00:00',
    `total_days` INT UNSIGNED NOT NULL DEFAULT 1,
    `base_price` DECIMAL(12,2) NOT NULL,
    `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `deposit_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `total_price` DECIMAL(12,2) NOT NULL,
    `notes` TEXT NULL,
    `status` ENUM('pending', 'confirmed', 'active', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_bookings_item` FOREIGN KEY (`item_id`) REFERENCES `rental_items`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_bookings_pickup_loc` FOREIGN KEY (`pickup_location_id`) REFERENCES `locations`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_bookings_dropoff_loc` FOREIGN KEY (`dropoff_location_id`) REFERENCES `locations`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_bookings_promo` FOREIGN KEY (`promo_id`) REFERENCES `promos`(`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- 9. Tabel Pembayaran
CREATE TABLE `payments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `payment_method` ENUM('qris', 'bca_va', 'mandiri_va', 'gopay', 'ovo', 'credit_card', 'cash') NOT NULL DEFAULT 'qris',
    `amount` DECIMAL(12,2) NOT NULL,
    `payment_status` ENUM('unpaid', 'paid', 'refunded') NOT NULL DEFAULT 'unpaid',
    `transaction_ref` VARCHAR(60) NULL,
    `paid_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_payments_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- 10. Tabel Pengembalian & Inspeksi Unit
CREATE TABLE `rental_returns` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL UNIQUE,
    `returned_at` DATETIME NOT NULL,
    `condition_status` ENUM('good', 'minor_damage', 'major_damage') NOT NULL DEFAULT 'good',
    `late_hours` INT UNSIGNED NOT NULL DEFAULT 0,
    `late_fee` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `damage_fee` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `deposit_refunded` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `inspector_notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_returns_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- 11. Tabel Ulasan & Testimoni Pelanggan
CREATE TABLE `reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `comment` TEXT NOT NULL,
    `is_featured` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_reviews_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_reviews_item` FOREIGN KEY (`item_id`) REFERENCES `rental_items`(`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- 12. Tabel Pengaturan Aplikasi & Profil Bisnis
CREATE TABLE `app_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `setting_key` VARCHAR(80) NOT NULL UNIQUE,
    `setting_value` TEXT NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;


-- ============================================================================
-- SEED DATA
-- ============================================================================

-- 1. Users (admin123 / user123)
INSERT INTO `users` (`name`, `email`, `phone`, `password_hash`, `role`, `address`, `ktp_number`, `sim_number`, `avatar`) VALUES
('Admin DriveX', 'admin@drivexrent.id', '0811-2233-4455', '$2y$10$HBs/63O9.CUkwirDrSFpC./Y36VHRQsrZcN0ri5D3WtrrOjp2no8W', 'admin', 'Jl. Jend. Sudirman No. 123, Jakarta Selatan', '3174011200010001', '123456789012', 'assets/images/avatars/avatar-1.png'),
('Budi Santoso', 'budi@gmail.com', '0812-8899-1122', '$2y$10$qoaX3zn8Jkx/3MnRZMcRFeB8s4DnJ9.osb0teXIHFyIt6vtvEv3Wq', 'customer', 'Jl. Kemang Raya No. 45, Jakarta Selatan', '3174021503980002', '987654321001', 'assets/images/avatars/avatar-1.png'),
('Siti Rahmawati', 'siti.rahma@gmail.com', '0813-7766-5544', '$2y$10$qoaX3zn8Jkx/3MnRZMcRFeB8s4DnJ9.osb0teXIHFyIt6vtvEv3Wq', 'customer', 'Jl. Dago Atas No. 18, Bandung', '3273014507990003', '987654321002', 'assets/images/avatars/avatar-2.png'),
('Rizky Pratama', 'rizky.pratama@gmail.com', '0856-9988-7766', '$2y$10$qoaX3zn8Jkx/3MnRZMcRFeB8s4DnJ9.osb0teXIHFyIt6vtvEv3Wq', 'customer', 'Jl. Kaliurang KM 6, Yogyakarta', '3404012205970004', '987654321003', 'assets/images/avatars/avatar-3.png');

-- 2. Categories (Mobil, Motor, HP)
INSERT INTO `categories` (`type`, `name`, `slug`, `description`, `icon`, `image`, `starting_price`, `spec_primary_label`, `spec_secondary_label`, `sort_order`) VALUES
('mobil', 'City Car & MPV', 'city-car-mpv', 'Irit BBM dan nyaman untuk keluarga & dalam kota', 'car', 'assets/images/items/car-city.png', 290000.00, '7 Kursi', '3 Bagasi', 1),
('mobil', 'Sedan & Luxury', 'sedan-luxury', 'Elegan untuk eksekutif, wedding, dan perjalanan bisnis', 'car', 'assets/images/items/car-sedan.png', 450000.00, '4 Kursi', '3 Bagasi', 2),
('mobil', 'SUV Tangguh', 'suv-tangguh', 'Performa tinggi untuk segala medan & luar kota', 'car', 'assets/images/items/car-suv.png', 650000.00, '7 Kursi', '4 Bagasi', 3),
('motor', 'Skutik & Matic', 'skutik-matic', 'Lincah menembus kemacetan dan hemat bahan bakar', 'bike', 'assets/images/items/motor-matic.png', 85000.00, '160 cc', 'Matic', 4),
('motor', 'Motor Sport & Touring', 'motor-sport', 'Desain agresif dan bertenaga untuk touring & gaya', 'bike', 'assets/images/items/motor-sport.png', 185000.00, '250 cc', '6-Speed', 5),
('hp', 'iPhone Flagship', 'iphone-flagship', 'Kamera ProRAW, konser, konten kreator & bisnis', 'smartphone', 'assets/images/items/hp-iphone.png', 120000.00, '256 GB', 'Pro Camera', 6),
('hp', 'Android Flagship', 'android-flagship', 'Zoom 100x untuk konser, gaming & produktivitas', 'smartphone', 'assets/images/items/hp-samsung.png', 110000.00, '512 GB', '100x Zoom', 7);

-- 3. Locations
INSERT INTO `locations` (`name`, `city`, `address`, `phone`, `open_hours`) VALUES
('Hub Gedong Tataan', 'Gedong Tataan, Pesawaran, Lampung', 'Gedong Tataan, Kabupaten Pesawaran, Lampung', '(021) 555-7890', '24 Jam'),
('Hub Bandara Soekarno-Hatta', 'Tangerang', 'Terminal 3 Kedatangan Domestik, Gate 4', '(021) 555-7891', '24 Jam'),
('Hub Dago Bandung', 'Bandung', 'Jl. Ir. H. Juanda No. 88, Dago', '(022) 420-8811', '07:00 - 22:00 WIB'),
('Hub Malioboro Yogyakarta', 'Yogyakarta', 'Jl. Pasar Kembang No. 21, Dekat Stasiun Tugu', '(0274) 556-712', '07:00 - 22:00 WIB'),
('Hub Sunset Road Bali', 'Denpasar', 'Jl. Sunset Road No. 105, Kuta', '(0361) 755-900', '24 Jam');

UPDATE `locations` SET `is_active` = (`id` = 1);

-- 4. Brands
INSERT INTO `brands` (`name`, `type`, `country`) VALUES
('Toyota', 'mobil', 'Jepang'),
('Honda', 'all', 'Jepang'),
('BMW', 'mobil', 'Jerman'),
('Mitsubishi', 'mobil', 'Jepang'),
('Yamaha', 'motor', 'Jepang'),
('Vespa', 'motor', 'Italia'),
('Kawasaki', 'motor', 'Jepang'),
('Apple', 'hp', 'Amerika Serikat'),
('Samsung', 'hp', 'Korea Selatan'),
('Xiaomi', 'hp', 'Tiongkok');

-- 5. Rental Items (Mobil, Motor, HP)
INSERT INTO `rental_items` (`category_id`, `brand_id`, `location_id`, `item_type`, `name`, `slug`, `plate_or_imei`, `year`, `color`, `spec_one`, `spec_two`, `daily_price`, `discount_percent`, `deposit_amount`, `status`, `is_featured`, `is_top_deal`, `image`, `description`) VALUES
-- MOBIL
(1, 1, 1, 'mobil', 'Toyota Avanza Veloz 1.5 Q', 'toyota-avanza-veloz', 'B 1945 DRX', 2024, 'Putih Mutiara', '7 Kursi', 'CVT Automatic', 350000.00, 15, 500000.00, 'available', 1, 1, 'assets/images/items/car-city.png', 'MPV modern nyaman untuk keluarga dan perjalanan dalam maupun luar kota dengan fitur Toyota Safety Sense lengkap.'),
(1, 2, 3, 'mobil', 'Honda Brio RS Urbanite', 'honda-brio-rs', 'D 1120 DRX', 2024, 'Putih', '5 Kursi', 'CVT Automatic', 290000.00, 0, 400000.00, 'available', 1, 0, 'assets/images/items/car-brio.png', 'City car kompak super irit BBM, lincah untuk jalanan perkotaan dan mudah parkir di mana saja.'),
(2, 3, 1, 'mobil', 'BMW 320i M Sport', 'bmw-320i-m-sport', 'B 320 DRX', 2024, 'Abu-Abu Metalik', '5 Kursi', '8-Speed Steptronic', 1450000.00, 20, 2000000.00, 'available', 1, 1, 'assets/images/items/car-sedan.png', 'Sedan premium dengan performa sporty dan kabin mewah, ideal untuk acara VIP, wedding, atau perjalanan bisnis.'),
(3, 4, 5, 'mobil', 'Mitsubishi Pajero Sport Dakar', 'mitsubishi-pajero-dakar', 'DK 8890 DRX', 2024, 'Hitam Mika', '7 Kursi', '8-Speed AT Diesel', 850000.00, 10, 1000000.00, 'available', 1, 0, 'assets/images/items/car-suv.png', 'SUV bertenaga diesel turbo 2.4L dengan ground clearance tinggi, tangguh untuk wisata alam dan perjalanan jauh.'),
(1, 1, 2, 'mobil', 'Toyota Innova Zenix Hybrid', 'toyota-innova-zenix', 'B 2025 ZNX', 2025, 'Silver Metalik', '7 Kursi', 'Hybrid e-CVT', 680000.00, 15, 750000.00, 'available', 1, 1, 'assets/images/items/car-zenix.png', 'MPV Hybrid generasi terbaru dengan kabin captain seat super lega, sunyi, dan sangat hemat bahan bakar.'),

-- MOTOR
(4, 2, 1, 'motor', 'Honda Vario 160 ABS', 'honda-vario-160-abs', 'B 4512 VRX', 2024, 'Hitam Doff', '160 cc', 'Matic SmartKey', 95000.00, 10, 150000.00, 'available', 1, 1, 'assets/images/items/motor-matic.png', 'Skutik 160cc bertenaga dengan rem ABS, bagasi luas, dan USB charger untuk mobilitas harian yang gesit.'),
(4, 5, 5, 'motor', 'Yamaha NMAX Turbo Tech Max', 'yamaha-nmax-turbo', 'DK 5521 NMX', 2025, 'Dark Magma', '155 cc YECVT', 'Matic Turbo', 145000.00, 15, 250000.00, 'available', 1, 1, 'assets/images/items/motor-nmax.png', 'Skutik premium dengan teknologi YECVT Turbo, posisi berkendara sangat nyaman untuk perjalanan jarak jauh.'),
(4, 6, 3, 'motor', 'Vespa Sprint S 150 i-Get', 'vespa-sprint-150', 'D 3309 VSP', 2024, 'Kuning Sole', '150 cc', 'Matic Classic', 175000.00, 0, 300000.00, 'available', 1, 0, 'assets/images/items/motor-vespa.png', 'Skuter ikonik bergaya Italia untuk keliling kota Bandung, photoshoot, dan gaya hidup stylish.'),
(5, 7, 4, 'motor', 'Kawasaki Ninja ZX-25R SE', 'kawasaki-zx25r', 'AB 2500 KWK', 2024, 'Lime Green', '250 cc 4-Silinder', 'Quick Shifter', 350000.00, 10, 750000.00, 'available', 1, 0, 'assets/images/items/motor-sport.png', 'Motor sport 250cc 4-silinder dengan suara merdu, mode berkendara lengkap, dan suspensi upside-down.'),

-- HP (SMARTPHONE)
(6, 8, 1, 'hp', 'iPhone 15 Pro Max 256GB', 'iphone-15-pro-max', '358912090112345', 2024, 'Natural Titanium', '256 GB', '5x Telephoto ProRAW', 165000.00, 20, 500000.00, 'available', 1, 1, 'assets/images/items/hp-iphone.png', 'Pilihan favorit untuk nonton konser, bikin konten TikTok/Reels, dan fotografi profesional dengan lensa tetraprism 5x.'),
(7, 9, 1, 'hp', 'Samsung Galaxy S24 Ultra 512GB', 'samsung-s24-ultra', '356721080223456', 2024, 'Titanium Gray', '512 GB', '100x Space Zoom', 155000.00, 20, 500000.00, 'available', 1, 1, 'assets/images/items/hp-samsung.png', 'Raja kamera konser! Zoom optik & Space Zoom 100x jernih dari tribun terjauh, lengkap dengan S-Pen & Galaxy AI.'),
(6, 8, 3, 'hp', 'iPhone 14 Pro 256GB', 'iphone-14-pro', '354490120334567', 2023, 'Deep Purple', '256 GB', '48MP ProMotion 120Hz', 120000.00, 10, 350000.00, 'available', 0, 0, 'assets/images/items/hp-iphone14.png', 'Smartphone kompak bertenaga A16 Bionic, layar Super Retina XDR 120Hz, cocok untuk konten event & backup kerja.'),
(7, 10, 4, 'hp', 'Xiaomi 14 Ultra Leica Edition', 'xiaomi-14-ultra', '867123050445678', 2024, 'Vegan Leather Black', '512 GB', 'Lensa Leica Summilux', 135000.00, 15, 400000.00, 'available', 1, 0, 'assets/images/items/hp-xiaomi.png', 'Sensor kamera 1-inci Leica dengan variable aperture untuk hasil foto malam dan potret setara kamera mirrorless.');

UPDATE `rental_items` SET `location_id` = 1;

-- 6. Item Specifications
INSERT INTO `item_specifications` (`item_id`, `spec_key`, `spec_value`) VALUES
(1, 'Kapasitas Penumpang', '7 Orang'),
(1, 'Transmisi', 'CVT Automatic'),
(1, 'Bahan Bakar', 'Bensin (1.5L Dual VVT-i)'),
(1, 'Fitur Keselamatan', '6 Airbags, Toyota Safety Sense, Kamera 360'),
(3, 'Mesin', '2.0L TwinPower Turbo 184 HP'),
(3, 'Transmisi', '8-Speed Steptronic Sport'),
(3, 'Interior', 'Vernasca Leather + Ambient Light'),
(6, 'Kapasitas Mesin', '160 cc eSP+ 4-Valve'),
(6, 'Kapasitas Tangki', '5.5 Liter (SmartKey + ABS)'),
(7, 'Teknologi Mesin', '155 cc Blue Core VVA + YECVT Turbo'),
(7, 'Fitur', 'TFT Navigation, Traction Control, Dual ABS'),
(10, 'Chipset & Layar', 'Apple A17 Pro · 6.7" Super Retina XDR 120Hz'),
(10, 'Kamera Utama', '48MP + 12MP Ultrawide + 12MP 5x Optical Zoom'),
(10, 'Kelengkapan Sewa', 'Unit HP, Case MagSafe, Kabel USB-C, Powerbank 10.000mAh'),
(11, 'Chipset & Layar', 'Snapdragon 8 Gen 3 · 6.8" QHD+ Dynamic AMOLED 2X'),
(11, 'Kamera Utama', '200MP Wide + 50MP 5x Periscope (100x Space Zoom)'),
(11, 'Kelengkapan Sewa', 'Unit HP, S-Pen, Case Pelindung, Charger 45W & Powerbank');

-- 7. Promos
INSERT INTO `promos` (`code`, `title`, `subtitle`, `discount_type`, `discount_value`, `min_days`, `applicable_type`, `valid_from`, `valid_until`, `is_active`) VALUES
('WEEKEND20', 'Weekend Special 20% OFF', 'Diskon 20% untuk semua sewa Mobil, Motor & HP di akhir pekan', 'percent', 20.00, 1, 'all', '2026-01-01', '2027-12-31', 1),
('LONGTERM30', 'Sewa Jangka Panjang Hemat 30%', 'Potongan 30% otomatis untuk penyewaan minimal 7 hari', 'percent', 30.00, 7, 'all', '2026-01-01', '2027-12-31', 1),
('HPKONSER15', 'Promo Sewa HP Konser 15%', 'Khusus penyewaan iPhone & Samsung Galaxy Ultra untuk event/konser', 'percent', 15.00, 1, 'hp', '2026-01-01', '2027-12-31', 1),
('MOTORHEMAT25', 'Potongan Sewa Motor Rp 25rb', 'Langsung hemat Rp 25.000 untuk penyewaan motor minimal 2 hari', 'fixed', 25000.00, 2, 'motor', '2026-01-01', '2027-12-31', 1);

-- 8. Bookings
INSERT INTO `bookings` (`booking_code`, `user_id`, `item_id`, `pickup_location_id`, `dropoff_location_id`, `promo_id`, `rental_mode`, `pickup_date`, `pickup_time`, `dropoff_date`, `dropoff_time`, `total_days`, `base_price`, `discount_amount`, `deposit_amount`, `total_price`, `notes`, `status`) VALUES
('DRX-20261201-001', 2, 1, 1, 1, 1, 'harian', '2026-12-01', '09:00:00', '2026-12-03', '09:00:00', 2, 700000.00, 140000.00, 500000.00, 560000.00, 'Mohon disiapkan e-Toll saldo terisi', 'completed'),
('DRX-20261205-002', 3, 10, 1, 1, 3, 'harian', '2026-12-05', '13:00:00', '2026-12-07', '13:00:00', 2, 330000.00, 49500.00, 500000.00, 280500.00, 'Untuk liputan konser di GBK', 'completed'),
('DRX-20261209-003', 4, 7, 5, 5, NULL, 'harian', '2026-12-09', '10:00:00', '2026-12-12', '10:00:00', 3, 435000.00, 65250.00, 250000.00, 369750.00, 'Sertakan 2 helm SNI ukuran L dan M', 'active'),
('DRX-20261210-004', 2, 11, 1, 1, NULL, 'harian', '2026-12-12', '11:00:00', '2026-12-14', '11:00:00', 2, 310000.00, 62000.00, 500000.00, 248000.00, 'Sekalian pinjam tripod mini jika ada', 'confirmed');

-- 9. Payments
INSERT INTO `payments` (`booking_id`, `payment_method`, `amount`, `payment_status`, `transaction_ref`, `paid_at`) VALUES
(1, 'bca_va', 1060000.00, 'paid', 'BCA-VA-202612018812', '2026-12-01 08:15:00'),
(2, 'qris', 780500.00, 'paid', 'QRIS-202612059921', '2026-12-05 11:40:00'),
(3, 'gopay', 619750.00, 'paid', 'GOPAY-202612097743', '2026-12-09 09:20:00'),
(4, 'qris', 748000.00, 'unpaid', 'QRIS-PENDING-004', NULL);

-- 10. Rental Returns
INSERT INTO `rental_returns` (`booking_id`, `returned_at`, `condition_status`, `late_hours`, `late_fee`, `damage_fee`, `deposit_refunded`, `inspector_notes`) VALUES
(1, '2026-12-03 08:50:00', 'good', 0, 0.00, 0.00, 500000.00, 'Mobil bersih, bensin penuh sesuai awal, tidak ada lecet.'),
(2, '2026-12-07 12:45:00', 'good', 0, 0.00, 0.00, 500000.00, 'iPhone 15 Pro Max mulus 100%, baterai sehat, powerbank & kabel lengkap.');

-- 11. Reviews
INSERT INTO `reviews` (`booking_id`, `user_id`, `item_id`, `rating`, `comment`, `is_featured`) VALUES
(1, 2, 1, 5, 'Pelayanan luar biasa dan harga transparan! Mobil sangat bersih, wangi, dan dalam kondisi prima. Pasti sewa di sini lagi.', 1),
(2, 3, 10, 5, 'Proses booking gampang dan stafnya ramah. Sewa iPhone 15 Pro Max buat konser hasilnya jernih banget, lengkap dapat powerbank!', 1),
(NULL, 4, 7, 5, 'Motor NMAX Turbo kondisinya seperti baru, helmnya wangi dan bersih. Sangat direkomendasikan untuk jalan-jalan di kota.', 1);

-- 12. App Settings
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES
('site_name', 'DriveX RentAll'),
('site_tagline', 'MOBIL · MOTOR · HP RENTAL'),
('address', 'Gedong Tataan, Kabupaten Pesawaran, Lampung'),
('email', 'support@drivexrent.id'),
('phone', '(021) 555-7890'),
('whatsapp', '6281122334455'),
('support_hours', '24/7 Customer Support'),
('hero_title', 'Sewa Mobil, Motor & HP'),
('hero_highlight', 'Lebih Mudah.');
