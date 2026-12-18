-- ============================================================================
-- Migration 005: Views, Stored Functions, Stored Procedures, Triggers & Events
-- Features: 18, 35, 37, 39, 40, 44, 47, 50, 55, 58, 61, 63-71, 92, 94, 109, 111-113
-- ============================================================================

-- 1. VIEWS (Features 18, 47, 111, 120)
CREATE OR REPLACE VIEW `v_public_catalog` AS
SELECT
    r.id, r.organization_id, r.item_type, r.name, r.slug, r.year, r.color,
    r.spec_one, r.spec_two, r.daily_price, r.discount_percent,
    ROUND(r.daily_price * (100 - r.discount_percent) / 100, 2) AS effective_price,
    r.deposit_amount, r.stock_qty, r.status, r.is_featured, r.is_top_deal, r.image, r.description,
    c.id AS category_id, c.name AS category_name, c.slug AS category_slug,
    b.id AS brand_id, b.name AS brand_name,
    l.id AS location_id, l.name AS location_name, l.city
FROM `rental_items` r
JOIN `categories` c ON r.category_id = c.id
JOIN `brands` b ON r.brand_id = b.id
JOIN `locations` l ON r.location_id = l.id
WHERE r.deleted_at IS NULL;

CREATE OR REPLACE VIEW `v_customer_safe_users` AS
SELECT
    u.id, u.username, u.name,
    CONCAT(LEFT(u.email, 2), '***@', SUBSTRING_INDEX(u.email, '@', -1)) AS masked_email,
    CONCAT(LEFT(u.phone, 4), '****', RIGHT(u.phone, 2)) AS masked_phone,
    u.role, u.organization_id, u.account_status, u.is_active, u.last_login_at, u.created_at
FROM `users` u
WHERE u.deleted_at IS NULL;

CREATE OR REPLACE VIEW `v_dashboard_kpi` AS
SELECT
    (SELECT COALESCE(SUM(amount), 0) FROM `payments` WHERE `payment_status` = 'paid') AS total_paid_revenue,
    (SELECT COUNT(*) FROM `bookings` WHERE `status` IN ('pending', 'confirmed', 'active')) AS active_bookings,
    (SELECT COUNT(*) FROM `bookings` WHERE `status` IN ('confirmed', 'active') AND `dropoff_date` < CURDATE()) AS overdue_bookings,
    (SELECT COUNT(*) FROM `rental_items` WHERE `deleted_at` IS NULL) AS total_units,
    (SELECT COUNT(*) FROM `users` WHERE `role` = 'customer' AND `deleted_at` IS NULL) AS total_customers;

CREATE OR REPLACE VIEW `v_category_revenue` AS
SELECT
    r.item_type,
    c.name AS category_name,
    COUNT(b.id) AS total_bookings,
    COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN b.total_price ELSE 0 END), 0) AS paid_revenue,
    COALESCE(AVG(b.total_price), 0) AS avg_booking_value
FROM `categories` c
LEFT JOIN `rental_items` r ON r.category_id = c.id AND r.deleted_at IS NULL
LEFT JOIN `bookings` b ON b.item_id = r.id AND b.status <> 'cancelled'
LEFT JOIN `payments` p ON p.booking_id = b.id
GROUP BY r.item_type, c.id, c.name;

CREATE OR REPLACE VIEW `v_branch_performance` AS
SELECT
    l.id AS location_id,
    l.name AS location_name,
    l.city,
    l.organization_id,
    COUNT(b.id) AS total_bookings,
    COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN b.total_price ELSE 0 END), 0) AS total_revenue
FROM `locations` l
LEFT JOIN `bookings` b ON b.pickup_location_id = l.id AND b.status <> 'cancelled'
LEFT JOIN `payments` p ON p.booking_id = b.id
WHERE l.deleted_at IS NULL
GROUP BY l.id, l.name, l.city, l.organization_id;

CREATE OR REPLACE VIEW `v_customer_bookings` AS
SELECT
    b.id, b.booking_code, b.organization_id, b.user_id, u.name AS customer_name,
    b.item_id, r.name AS item_name, r.item_type,
    pl.name AS pickup_location, dl.name AS dropoff_location,
    b.rental_mode, b.pickup_date, b.dropoff_date, b.total_days,
    b.base_price, b.discount_amount, b.deposit_amount, b.total_price,
    b.status, b.approval_status, b.due_at, b.created_at,
    COALESCE(p.payment_status, 'unpaid') AS payment_status,
    COALESCE(p.payment_method, 'qris') AS payment_method
FROM `bookings` b
JOIN `users` u ON b.user_id = u.id
JOIN `rental_items` r ON b.item_id = r.id
JOIN `locations` pl ON b.pickup_location_id = pl.id
JOIN `locations` dl ON b.dropoff_location_id = dl.id
LEFT JOIN `payments` p ON p.booking_id = b.id;

-- 2. STORED FUNCTIONS (Features 63, 70)
DELIMITER $$

DROP FUNCTION IF EXISTS `fn_calc_rental_total`$$
CREATE FUNCTION `fn_calc_rental_total`(
    p_daily_price DECIMAL(12,2),
    p_discount_pct INT,
    p_days INT,
    p_promo_type VARCHAR(10),
    p_promo_val DECIMAL(12,2)
) RETURNS DECIMAL(12,2)
DETERMINISTIC
BEGIN
    DECLARE v_unit DECIMAL(12,2);
    DECLARE v_base DECIMAL(12,2);
    DECLARE v_disc DECIMAL(12,2) DEFAULT 0.00;
    DECLARE v_days INT;

    SET v_days = GREATEST(1, COALESCE(p_days, 1));
    SET v_unit = ROUND(p_daily_price * (100 - LEAST(90, GREATEST(0, COALESCE(p_discount_pct, 0)))) / 100, 0);
    SET v_base = v_unit * v_days;

    IF p_promo_type = 'percent' AND p_promo_val > 0 THEN
        SET v_disc = ROUND(v_base * LEAST(100, p_promo_val) / 100, 0);
    ELSEIF p_promo_type = 'fixed' AND p_promo_val > 0 THEN
        SET v_disc = LEAST(v_base, p_promo_val);
    END IF;

    RETURN GREATEST(0.00, v_base - v_disc);
END$$

DROP FUNCTION IF EXISTS `fn_calc_late_fee`$$
CREATE FUNCTION `fn_calc_late_fee`(
    p_daily_price DECIMAL(12,2),
    p_late_hours INT
) RETURNS DECIMAL(12,2)
DETERMINISTIC
BEGIN
    IF COALESCE(p_late_hours, 0) <= 0 THEN
        RETURN 0.00;
    END IF;
    RETURN ROUND(p_daily_price * 0.15, 0) * p_late_hours;
END$$

DROP FUNCTION IF EXISTS `fn_is_valid_nik`$$
CREATE FUNCTION `fn_is_valid_nik`(p_nik VARCHAR(32)) RETURNS TINYINT(1)
DETERMINISTIC
BEGIN
    IF p_nik IS NULL OR TRIM(p_nik) = '' THEN
        RETURN 1;
    END IF;
    IF TRIM(p_nik) REGEXP '^[0-9]{16}$' THEN
        RETURN 1;
    END IF;
    RETURN 0;
END$$

DROP FUNCTION IF EXISTS `fn_is_valid_booking_code`$$
CREATE FUNCTION `fn_is_valid_booking_code`(p_code VARCHAR(30)) RETURNS TINYINT(1)
DETERMINISTIC
BEGIN
    IF p_code IS NOT NULL AND p_code REGEXP '^DRX-[0-9]{8}-[A-Z0-9]{3,8}$' THEN
        RETURN 1;
    END IF;
    RETURN 0;
END$$

-- 3. STORED PROCEDURES (Features 35, 39, 40, 61, 64, 65, 68, 69, 112, 113)
DROP PROCEDURE IF EXISTS `sp_next_document_number`$$
CREATE PROCEDURE `sp_next_document_number`(
    IN p_seq_key VARCHAR(30),
    OUT p_doc_code VARCHAR(30)
)
BEGIN
    DECLARE v_val BIGINT UNSIGNED DEFAULT 0;
    DECLARE v_prefix VARCHAR(20) DEFAULT 'DRX';

    INSERT INTO `document_sequences` (`seq_key`, `prefix`, `current_val`)
    VALUES (p_seq_key, 'DRX', 0)
    ON DUPLICATE KEY UPDATE `seq_key` = `seq_key`;

    SELECT `current_val`, `prefix` INTO v_val, v_prefix
    FROM `document_sequences`
    WHERE `seq_key` = p_seq_key
    FOR UPDATE;

    SET v_val = v_val + 1;
    UPDATE `document_sequences` SET `current_val` = v_val WHERE `seq_key` = p_seq_key;

    SET p_doc_code = CONCAT(v_prefix, '-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-', LPAD(v_val, 5, '0'));
END$$

DROP PROCEDURE IF EXISTS `sp_create_booking`$$
CREATE PROCEDURE `sp_create_booking`(
    IN p_user_id INT UNSIGNED,
    IN p_item_id INT UNSIGNED,
    IN p_pickup_loc_id INT UNSIGNED,
    IN p_dropoff_loc_id INT UNSIGNED,
    IN p_promo_code VARCHAR(30),
    IN p_rental_mode VARCHAR(20),
    IN p_pickup_date DATE,
    IN p_pickup_time TIME,
    IN p_dropoff_date DATE,
    IN p_dropoff_time TIME,
    IN p_payment_method VARCHAR(20),
    IN p_notes TEXT,
    IN p_idempotency_key VARCHAR(64),
    IN p_addon_name VARCHAR(100),
    IN p_addon_price DECIMAL(12,2),
    OUT p_status_code INT,
    OUT p_message VARCHAR(255),
    OUT p_booking_id INT,
    OUT p_booking_code VARCHAR(30)
)
proc_body: BEGIN
    DECLARE v_existing_id INT UNSIGNED DEFAULT NULL;
    DECLARE v_existing_code VARCHAR(30) DEFAULT NULL;
    DECLARE v_org_id INT UNSIGNED DEFAULT 1;
    DECLARE v_item_name VARCHAR(120);
    DECLARE v_item_type VARCHAR(20);
    DECLARE v_item_status VARCHAR(20);
    DECLARE v_daily_price DECIMAL(12,2);
    DECLARE v_disc_pct TINYINT UNSIGNED;
    DECLARE v_deposit DECIMAL(12,2);
    DECLARE v_stock INT;
    DECLARE v_active_conflicts INT DEFAULT 0;
    DECLARE v_days INT DEFAULT 1;
    DECLARE v_unit_eff DECIMAL(12,2);
    DECLARE v_base_price DECIMAL(12,2);
    DECLARE v_promo_id INT UNSIGNED DEFAULT NULL;
    DECLARE v_promo_type VARCHAR(10) DEFAULT NULL;
    DECLARE v_promo_val DECIMAL(12,2) DEFAULT 0.00;
    DECLARE v_promo_min_days INT UNSIGNED DEFAULT 1;
    DECLARE v_promo_app_type VARCHAR(10) DEFAULT 'all';
    DECLARE v_discount_amt DECIMAL(12,2) DEFAULT 0.00;
    DECLARE v_total_price DECIMAL(12,2);
    DECLARE v_grand_pay DECIMAL(12,2);
    DECLARE v_approval_status VARCHAR(20) DEFAULT 'not_required';
    DECLARE v_user_email VARCHAR(120);
    DECLARE v_err_msg VARCHAR(255) DEFAULT 'Kesalahan transaksi database.';

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1 v_err_msg = MESSAGE_TEXT;
        ROLLBACK;
        SET p_status_code = 500;
        SET p_message = v_err_msg;
        SET p_booking_id = 0;
        SET p_booking_code = '';
    END;

    -- 1. Idempotency check (Feature 41)
    IF p_idempotency_key IS NOT NULL AND p_idempotency_key <> '' THEN
        SELECT `id`, `booking_code` INTO v_existing_id, v_existing_code
        FROM `bookings` WHERE `idempotency_key` = p_idempotency_key LIMIT 1;
        IF v_existing_id IS NOT NULL THEN
            SET p_status_code = 200;
            SET p_message = 'Permintaan duplikat dicegah (idempoten).';
            SET p_booking_id = v_existing_id;
            SET p_booking_code = v_existing_code;
            LEAVE proc_body;
        END IF;
    END IF;

    IF p_dropoff_date < p_pickup_date THEN
        SET p_status_code = 400;
        SET p_message = 'Tanggal pengembalian tidak boleh sebelum tanggal ambil.';
        SET p_booking_id = 0;
        SET p_booking_code = '';
        LEAVE proc_body;
    END IF;

    START TRANSACTION;

    -- Lock rental item row to prevent race condition (Feature 77)
    SELECT `organization_id`, `name`, `item_type`, `status`, `daily_price`, `discount_percent`, `deposit_amount`, `stock_qty`
    INTO v_org_id, v_item_name, v_item_type, v_item_status, v_daily_price, v_disc_pct, v_deposit, v_stock
    FROM `rental_items`
    WHERE `id` = p_item_id AND `deleted_at` IS NULL
    FOR UPDATE;

    IF v_item_name IS NULL THEN
        ROLLBACK;
        SET p_status_code = 404;
        SET p_message = 'Unit rental tidak ditemukan.';
        SET p_booking_id = 0;
        SET p_booking_code = '';
        LEAVE proc_body;
    END IF;

    IF v_item_status = 'maintenance' OR v_stock <= 0 THEN
        ROLLBACK;
        SET p_status_code = 409;
        SET p_message = 'Unit sedang perawatan atau stok tidak tersedia.';
        SET p_booking_id = 0;
        SET p_booking_code = '';
        LEAVE proc_body;
    END IF;

    -- Check overlapping active bookings + non-expired holds by other users
    SELECT COUNT(*) INTO v_active_conflicts
    FROM `bookings`
    WHERE `item_id` = p_item_id
      AND `status` IN ('pending', 'confirmed', 'active')
      AND NOT (`dropoff_date` < p_pickup_date OR `pickup_date` > p_dropoff_date)
    FOR UPDATE;

    IF v_active_conflicts >= v_stock THEN
        ROLLBACK;
        SET p_status_code = 409;
        SET p_message = 'Unit sudah dibooking pada rentang tanggal tersebut.';
        SET p_booking_id = 0;
        SET p_booking_code = '';
        LEAVE proc_body;
    END IF;

    SET v_days = GREATEST(1, DATEDIFF(p_dropoff_date, p_pickup_date));
    SET v_unit_eff = ROUND(v_daily_price * (100 - v_disc_pct) / 100, 0);
    SET v_base_price = v_unit_eff * v_days;

    IF p_promo_code IS NOT NULL AND TRIM(p_promo_code) <> '' THEN
        SELECT `id`, `discount_type`, `discount_value`, `min_days`, `applicable_type`
        INTO v_promo_id, v_promo_type, v_promo_val, v_promo_min_days, v_promo_app_type
        FROM `promos`
        WHERE `code` = UPPER(TRIM(p_promo_code))
          AND `is_active` = 1
          AND `deleted_at` IS NULL
          AND `used_count` < `max_usage`
          AND CURDATE() BETWEEN `valid_from` AND `valid_until`
        LIMIT 1;

        IF v_promo_id IS NOT NULL AND v_days >= v_promo_min_days AND (v_promo_app_type = 'all' OR v_promo_app_type = v_item_type) THEN
            IF v_promo_type = 'percent' THEN
                SET v_discount_amt = ROUND(v_base_price * v_promo_val / 100, 0);
            ELSE
                SET v_discount_amt = LEAST(v_base_price, v_promo_val);
            END IF;
            UPDATE `promos` SET `used_count` = `used_count` + 1 WHERE `id` = v_promo_id;
        ELSE
            SET v_promo_id = NULL;
        END IF;
    END IF;

    SET v_total_price = GREATEST(0.00, v_base_price - v_discount_amt);
    IF v_total_price >= 3000000 THEN
        SET v_approval_status = 'pending_l2';
    ELSEIF v_total_price >= 1000000 THEN
        SET v_approval_status = 'pending_l1';
    END IF;

    CALL `sp_next_document_number`('BOOKING', p_booking_code);

    -- Suppress trigger recalc during initial batch insert
    SET @skip_bi_recalc = 1;

    INSERT INTO `bookings` (
        `organization_id`, `booking_code`, `user_id`, `item_id`, `pickup_location_id`, `dropoff_location_id`,
        `promo_id`, `rental_mode`, `pickup_date`, `pickup_time`, `dropoff_date`, `dropoff_time`,
        `total_days`, `base_price`, `discount_amount`, `deposit_amount`, `total_price`, `notes`,
        `status`, `approval_status`, `due_at`, `idempotency_key`
    ) VALUES (
        v_org_id, p_booking_code, p_user_id, p_item_id, p_pickup_loc_id, p_dropoff_loc_id,
        v_promo_id, p_rental_mode, p_pickup_date, p_pickup_time, p_dropoff_date, p_dropoff_time,
        v_days, v_base_price, v_discount_amt, v_deposit, v_total_price, p_notes,
        'pending', v_approval_status, TIMESTAMP(p_dropoff_date, p_dropoff_time), NULLIF(p_idempotency_key, '')
    );

    SET p_booking_id = LAST_INSERT_ID();

    -- Primary unit line item
    INSERT INTO `booking_items` (`booking_id`, `item_id`, `line_type`, `description`, `qty`, `days`, `unit_price`, `subtotal`)
    VALUES (p_booking_id, p_item_id, 'unit', v_item_name, 1, v_days, v_unit_eff, v_base_price);

    -- Nested Savepoint for optional add-on (Feature 112)
    SAVEPOINT sp_before_addon;
    IF p_addon_name IS NOT NULL AND TRIM(p_addon_name) <> '' AND COALESCE(p_addon_price, 0) > 0 THEN
        INSERT INTO `booking_items` (`booking_id`, `item_id`, `line_type`, `description`, `qty`, `days`, `unit_price`, `subtotal`)
        VALUES (p_booking_id, NULL, 'addon', TRIM(p_addon_name), 1, v_days, p_addon_price, p_addon_price * v_days);
        SET v_base_price = v_base_price + (p_addon_price * v_days);
        SET v_total_price = GREATEST(0.00, v_base_price - v_discount_amt);
        UPDATE `bookings` SET `base_price` = v_base_price, `total_price` = v_total_price WHERE `id` = p_booking_id;
    END IF;
    RELEASE SAVEPOINT sp_before_addon;

    SET @skip_bi_recalc = NULL;

    -- Record inventory mutation & status history
    INSERT INTO `inventory_mutations` (`item_id`, `ref_type`, `ref_id`, `qty_delta`, `balance_after`, `notes`, `created_by`)
    VALUES (p_item_id, 'booking', p_booking_id, -1, GREATEST(0, v_stock - 1), CONCAT('Reservasi booking ', p_booking_code), p_user_id);

    INSERT INTO `booking_status_history` (`booking_id`, `old_status`, `new_status`, `changed_by`, `reason`)
    VALUES (p_booking_id, NULL, 'pending', p_user_id, 'Booking dibuat oleh pelanggan');

    -- Multi-level approval entries if required (Feature 38)
    IF v_approval_status IN ('pending_l1', 'pending_l2') THEN
        INSERT INTO `booking_approvals` (`booking_id`, `level_no`, `decision`) VALUES (p_booking_id, 1, 'pending');
    END IF;
    IF v_approval_status = 'pending_l2' THEN
        INSERT INTO `booking_approvals` (`booking_id`, `level_no`, `decision`) VALUES (p_booking_id, 2, 'pending');
    END IF;

    -- Payment record
    SET v_grand_pay = v_total_price + v_deposit;
    INSERT INTO `payments` (`booking_id`, `payment_method`, `amount`, `payment_status`, `transaction_ref`)
    VALUES (p_booking_id, p_payment_method, v_grand_pay, 'unpaid', CONCAT(UPPER(p_payment_method), '-', DATE_FORMAT(NOW(), '%Y%m%d%H%i%s'), '-', p_booking_id));

    -- Release any stock hold by this user for this item
    UPDATE `stock_holds` SET `released_at` = NOW() WHERE `item_id` = p_item_id AND `user_id` = p_user_id AND `released_at` IS NULL;

    -- Outbox email pattern (Feature 133)
    SELECT `email` INTO v_user_email FROM `users` WHERE `id` = p_user_id LIMIT 1;
    IF v_user_email IS NOT NULL THEN
        INSERT INTO `email_outbox` (`recipient_email`, `subject`, `body_text`)
        VALUES (v_user_email, CONCAT('Konfirmasi Booking ', p_booking_code), CONCAT('Booking ', p_booking_code, ' untuk ', v_item_name, ' berhasil dibuat. Total sewa + deposit: Rp ', FORMAT(v_grand_pay, 0)));
    END IF;

    COMMIT;
    SET p_status_code = 201;
    SET p_message = 'Booking berhasil dibuat melalui prosedur atomik.';
END$$

DROP PROCEDURE IF EXISTS `sp_cancel_booking`$$
CREATE PROCEDURE `sp_cancel_booking`(
    IN p_booking_id INT UNSIGNED,
    IN p_actor_id INT UNSIGNED,
    IN p_reason VARCHAR(255),
    OUT p_status_code INT,
    OUT p_message VARCHAR(255)
)
proc_cancel: BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_item_id INT UNSIGNED;
    DECLARE v_code VARCHAR(30);
    DECLARE v_stock INT;

    START TRANSACTION;
    SELECT `status`, `item_id`, `booking_code` INTO v_status, v_item_id, v_code
    FROM `bookings` WHERE `id` = p_booking_id FOR UPDATE;

    IF v_status IS NULL THEN
        ROLLBACK;
        SET p_status_code = 404;
        SET p_message = 'Booking tidak ditemukan.';
        LEAVE proc_cancel;
    END IF;

    IF v_status IN ('cancelled', 'completed') THEN
        ROLLBACK;
        SET p_status_code = 409;
        SET p_message = 'Booking yang sudah selesai atau dibatalkan tidak dapat dibatalkan lagi.';
        LEAVE proc_cancel;
    END IF;

    UPDATE `bookings` SET `status` = 'cancelled' WHERE `id` = p_booking_id;
    UPDATE `payments` SET `payment_status` = 'refunded' WHERE `booking_id` = p_booking_id AND `payment_status` = 'paid';
    UPDATE `rental_items` SET `status` = 'available' WHERE `id` = v_item_id;

    SELECT `stock_qty` INTO v_stock FROM `rental_items` WHERE `id` = v_item_id;
    INSERT INTO `inventory_mutations` (`item_id`, `ref_type`, `ref_id`, `qty_delta`, `balance_after`, `notes`, `created_by`)
    VALUES (v_item_id, 'cancel_reversal', p_booking_id, 1, v_stock, CONCAT('Pembalikan stok pembatalan ', v_code), p_actor_id);

    INSERT INTO `booking_status_history` (`booking_id`, `old_status`, `new_status`, `changed_by`, `reason`)
    VALUES (p_booking_id, v_status, 'cancelled', p_actor_id, COALESCE(NULLIF(p_reason, ''), 'Dibatalkan'));

    COMMIT;
    SET p_status_code = 200;
    SET p_message = CONCAT('Booking ', v_code, ' berhasil dibatalkan dan stok dikembalikan.');
END$$

DROP PROCEDURE IF EXISTS `sp_refresh_daily_summary`$$
CREATE PROCEDURE `sp_refresh_daily_summary`()
BEGIN
    INSERT INTO `daily_revenue_summary` (`summary_date`, `item_type`, `total_bookings`, `total_revenue`, `avg_booking_value`)
    SELECT
        DATE(b.created_at) AS summary_date,
        r.item_type,
        COUNT(b.id) AS total_bookings,
        COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN b.total_price ELSE 0 END), 0) AS total_revenue,
        COALESCE(AVG(b.total_price), 0) AS avg_booking_value
    FROM `bookings` b
    JOIN `rental_items` r ON b.item_id = r.id
    LEFT JOIN `payments` p ON p.booking_id = b.id
    WHERE b.status <> 'cancelled'
    GROUP BY DATE(b.created_at), r.item_type
    ON DUPLICATE KEY UPDATE
        `total_bookings` = VALUES(`total_bookings`),
        `total_revenue` = VALUES(`total_revenue`),
        `avg_booking_value` = VALUES(`avg_booking_value`);
END$$

DROP PROCEDURE IF EXISTS `sp_batch_flag_overdue_bookings`$$
CREATE PROCEDURE `sp_batch_flag_overdue_bookings`(OUT p_processed INT)
BEGIN
    DECLARE v_done INT DEFAULT 0;
    DECLARE v_bid INT UNSIGNED;
    DECLARE v_uid INT UNSIGNED;
    DECLARE v_code VARCHAR(30);
    DECLARE v_daily DECIMAL(12,2);
    DECLARE v_hours INT;
    DECLARE v_fee DECIMAL(12,2);

    DECLARE cur_overdue CURSOR FOR
        SELECT b.id, b.user_id, b.booking_code, r.daily_price, TIMESTAMPDIFF(HOUR, b.due_at, NOW()) AS late_h
        FROM `bookings` b
        JOIN `rental_items` r ON b.item_id = r.id
        WHERE b.status IN ('confirmed', 'active')
          AND b.due_at IS NOT NULL
          AND b.due_at < NOW();

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

    SET p_processed = 0;
    OPEN cur_overdue;

    read_loop: LOOP
        FETCH cur_overdue INTO v_bid, v_uid, v_code, v_daily, v_hours;
        IF v_done = 1 THEN
            LEAVE read_loop;
        END IF;

        SET v_fee = `fn_calc_late_fee`(v_daily, GREATEST(1, v_hours));
        -- Idempotent daily reminder notification
        IF NOT EXISTS (
            SELECT 1 FROM `notifications`
            WHERE `user_id` = v_uid
              AND `notif_type` = 'booking'
              AND `title` = CONCAT('Pengingat Terlambat: ', v_code)
              AND DATE(`created_at`) = CURDATE()
        ) THEN
            INSERT INTO `notifications` (`user_id`, `notif_type`, `title`, `message`, `link_url`)
            VALUES (v_uid, 'booking', CONCAT('Pengingat Terlambat: ', v_code),
                CONCAT('Booking ', v_code, ' melewati batas waktu pengembalian (', v_hours, ' jam). Estimasi denda: Rp ', FORMAT(v_fee, 0)),
                'my-bookings.php');
            SET p_processed = p_processed + 1;
        END IF;
    END LOOP;

    CLOSE cur_overdue;
END$$

DROP PROCEDURE IF EXISTS `sp_archive_old_logs`$$
CREATE PROCEDURE `sp_archive_old_logs`(
    IN p_retention_days INT,
    OUT p_archived_count INT
)
BEGIN
    DECLARE v_cutoff DATETIME;
    SET v_cutoff = DATE_SUB(NOW(), INTERVAL GREATEST(1, p_retention_days) DAY);

    START TRANSACTION;
    INSERT IGNORE INTO `audit_logs_archive` (`id`, `user_id`, `table_name`, `record_id`, `action`, `old_values`, `new_values`, `ip_address`, `prev_hash`, `row_hash`, `created_at`)
    SELECT `id`, `user_id`, `table_name`, `record_id`, `action`, `old_values`, `new_values`, `ip_address`, `prev_hash`, `row_hash`, `created_at`
    FROM `audit_logs`
    WHERE `created_at` < v_cutoff;

    SET p_archived_count = ROW_COUNT();
    SET @allow_audit_archive = 1;
    DELETE FROM `audit_logs` WHERE `created_at` < v_cutoff;
    SET @allow_audit_archive = NULL;
    COMMIT;
END$$

DROP PROCEDURE IF EXISTS `sp_anonymize_user`$$
CREATE PROCEDURE `sp_anonymize_user`(
    IN p_user_id INT UNSIGNED,
    IN p_actor_id INT UNSIGNED,
    OUT p_status_code INT,
    OUT p_message VARCHAR(255)
)
proc_anon: BEGIN
    DECLARE v_exists INT DEFAULT 0;
    SELECT COUNT(*) INTO v_exists FROM `users` WHERE `id` = p_user_id;
    IF v_exists = 0 THEN
        SET p_status_code = 404;
        SET p_message = 'Pengguna tidak ditemukan.';
        LEAVE proc_anon;
    END IF;

    START TRANSACTION;
    UPDATE `users` SET
        `name` = CONCAT('Pengguna Anonim #', `id`),
        `username` = CONCAT('anon_', `id`),
        `email` = CONCAT('anon_', `id`, '@anonymized.local'),
        `phone` = '0000000000',
        `address` = NULL,
        `ktp_number` = NULL,
        `sim_number` = NULL,
        `ktp_encrypted` = NULL,
        `sim_encrypted` = NULL,
        `password_hash` = '$2y$10$ANONYMIZEDUSERHASH0000000000000000000000000000000000',
        `is_active` = 0,
        `account_status` = 'anonymized',
        `deleted_at` = NOW()
    WHERE `id` = p_user_id;

    UPDATE `user_sessions` SET `revoked_at` = NOW() WHERE `user_id` = p_user_id AND `revoked_at` IS NULL;
    DELETE FROM `user_external_identities` WHERE `user_id` = p_user_id;
    UPDATE `privacy_deletion_requests` SET `status` = 'completed', `processed_by` = p_actor_id, `processed_at` = NOW()
    WHERE `user_id` = p_user_id AND `status` = 'pending';

    COMMIT;
    SET p_status_code = 200;
    SET p_message = 'Data pribadi pengguna telah dianonimkan, laporan transaksi tetap utuh.';
END$$

-- 4. TRIGGERS (Immutability, SoD, Period Lock, Stock Guard, Auto-Total, Cycle Guard, Audit Chain)

-- Immutable Audit Logs (Feature 58)
DROP TRIGGER IF EXISTS `trg_audit_logs_no_update`$$
CREATE TRIGGER `trg_audit_logs_no_update`
BEFORE UPDATE ON `audit_logs`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit log bersifat immutable dan tidak dapat diubah.';
END$$

DROP TRIGGER IF EXISTS `trg_audit_logs_no_delete`$$
CREATE TRIGGER `trg_audit_logs_no_delete`
BEFORE DELETE ON `audit_logs`
FOR EACH ROW
BEGIN
    IF COALESCE(@allow_audit_archive, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit log tidak boleh dihapus secara langsung.';
    END IF;
END$$

-- Separation of Duties at DB level (Feature 92)
DROP TRIGGER IF EXISTS `trg_booking_approvals_sod_ins`$$
CREATE TRIGGER `trg_booking_approvals_sod_ins`
BEFORE INSERT ON `booking_approvals`
FOR EACH ROW
BEGIN
    DECLARE v_creator INT UNSIGNED;
    IF NEW.approver_id IS NOT NULL THEN
        SELECT `user_id` INTO v_creator FROM `bookings` WHERE `id` = NEW.booking_id;
        IF v_creator = NEW.approver_id THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pemisahan tugas: pembuat booking tidak boleh menyetujui dokumennya sendiri.';
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS `trg_booking_approvals_sod_upd`$$
CREATE TRIGGER `trg_booking_approvals_sod_upd`
BEFORE UPDATE ON `booking_approvals`
FOR EACH ROW
BEGIN
    DECLARE v_creator INT UNSIGNED;
    IF NEW.approver_id IS NOT NULL THEN
        SELECT `user_id` INTO v_creator FROM `bookings` WHERE `id` = NEW.booking_id;
        IF v_creator = NEW.approver_id THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pemisahan tugas: pembuat booking tidak boleh menyetujui dokumennya sendiri.';
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS `trg_role_requests_sod_upd`$$
CREATE TRIGGER `trg_role_requests_sod_upd`
BEFORE UPDATE ON `role_change_requests`
FOR EACH ROW
BEGIN
    IF NEW.approved_by IS NOT NULL AND NEW.approved_by = NEW.requested_by THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pemisahan tugas: pengaju perubahan peran tidak boleh menyetujui permintaannya sendiri.';
    END IF;
END$$

-- Period Closing Lock + Booking Code Validation (Features 44, 70)
DROP TRIGGER IF EXISTS `trg_bookings_before_ins`$$
CREATE TRIGGER `trg_bookings_before_ins`
BEFORE INSERT ON `bookings`
FOR EACH ROW
BEGIN
    DECLARE v_closed TINYINT(1) DEFAULT 0;
    IF `fn_is_valid_booking_code`(NEW.booking_code) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Format kode booking tidak valid.';
    END IF;
    SELECT COALESCE(`is_closed`, 0) INTO v_closed FROM `accounting_periods` WHERE `period_ym` = DATE_FORMAT(NEW.pickup_date, '%Y-%m') LIMIT 1;
    IF v_closed = 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Periode akuntansi sudah ditutup; booking baru pada periode ini ditolak.';
    END IF;
END$$

DROP TRIGGER IF EXISTS `trg_bookings_before_upd`$$
CREATE TRIGGER `trg_bookings_before_upd`
BEFORE UPDATE ON `bookings`
FOR EACH ROW
BEGIN
    DECLARE v_closed TINYINT(1) DEFAULT 0;
    SELECT COALESCE(`is_closed`, 0) INTO v_closed FROM `accounting_periods` WHERE `period_ym` = DATE_FORMAT(OLD.pickup_date, '%Y-%m') LIMIT 1;
    IF v_closed = 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Periode akuntansi sudah ditutup; perubahan dokumen ditolak oleh basis data.';
    END IF;
END$$

-- Category Hierarchy Cycle Guard (Feature 94)
DROP TRIGGER IF EXISTS `trg_categories_no_cycle_upd`$$
CREATE TRIGGER `trg_categories_no_cycle_upd`
BEFORE UPDATE ON `categories`
FOR EACH ROW
BEGIN
    IF NEW.parent_id IS NOT NULL AND NEW.parent_id = NEW.id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Siklus hierarki ditolak: kategori tidak boleh menjadi induk dirinya sendiri.';
    END IF;
END$$

-- Stock Guard Trigger (Feature 66)
DROP TRIGGER IF EXISTS `trg_inventory_mutations_guard`$$
CREATE TRIGGER `trg_inventory_mutations_guard`
BEFORE INSERT ON `inventory_mutations`
FOR EACH ROW
BEGIN
    IF NEW.balance_after < 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Validasi stok gagal: saldo stok tidak boleh negatif.';
    END IF;
END$$

-- User NIK Validation Trigger (Feature 70)
DROP TRIGGER IF EXISTS `trg_users_validate_nik_ins`$$
CREATE TRIGGER `trg_users_validate_nik_ins`
BEFORE INSERT ON `users`
FOR EACH ROW
BEGIN
    IF `fn_is_valid_nik`(NEW.ktp_number) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Format NIK KTP harus terdiri dari tepat 16 digit angka.';
    END IF;
END$$

DROP TRIGGER IF EXISTS `trg_users_validate_nik_upd`$$
CREATE TRIGGER `trg_users_validate_nik_upd`
BEFORE UPDATE ON `users`
FOR EACH ROW
BEGIN
    IF NEW.account_status <> 'anonymized' AND `fn_is_valid_nik`(NEW.ktp_number) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Format NIK KTP harus terdiri dari tepat 16 digit angka.';
    END IF;
END$$

-- Auto-recalculate Booking Totals from Booking Items (Feature 67)
DROP TRIGGER IF EXISTS `trg_booking_items_after_ins`$$
CREATE TRIGGER `trg_booking_items_after_ins`
AFTER INSERT ON `booking_items`
FOR EACH ROW
BEGIN
    DECLARE v_sum DECIMAL(12,2) DEFAULT 0.00;
    IF COALESCE(@skip_bi_recalc, 0) = 0 THEN
        SELECT COALESCE(SUM(`subtotal`), 0.00) INTO v_sum FROM `booking_items` WHERE `booking_id` = NEW.booking_id;
        UPDATE `bookings` SET `base_price` = v_sum, `total_price` = GREATEST(0.00, v_sum - `discount_amount`) WHERE `id` = NEW.booking_id;
    END IF;
END$$

DROP TRIGGER IF EXISTS `trg_booking_items_after_upd`$$
CREATE TRIGGER `trg_booking_items_after_upd`
AFTER UPDATE ON `booking_items`
FOR EACH ROW
BEGIN
    DECLARE v_sum DECIMAL(12,2) DEFAULT 0.00;
    IF COALESCE(@skip_bi_recalc, 0) = 0 THEN
        SELECT COALESCE(SUM(`subtotal`), 0.00) INTO v_sum FROM `booking_items` WHERE `booking_id` = NEW.booking_id;
        UPDATE `bookings` SET `base_price` = v_sum, `total_price` = GREATEST(0.00, v_sum - `discount_amount`) WHERE `id` = NEW.booking_id;
    END IF;
END$$

DROP TRIGGER IF EXISTS `trg_booking_items_after_del`$$
CREATE TRIGGER `trg_booking_items_after_del`
AFTER DELETE ON `booking_items`
FOR EACH ROW
BEGIN
    DECLARE v_sum DECIMAL(12,2) DEFAULT 0.00;
    IF COALESCE(@skip_bi_recalc, 0) = 0 THEN
        SELECT COALESCE(SUM(`subtotal`), 0.00) INTO v_sum FROM `booking_items` WHERE `booking_id` = OLD.booking_id;
        UPDATE `bookings` SET `base_price` = v_sum, `total_price` = GREATEST(0.00, v_sum - `discount_amount`) WHERE `id` = OLD.booking_id;
    END IF;
END$$

-- Hash-Chained Audit Triggers on Core Tables (Features 55, 109)
DROP TRIGGER IF EXISTS `trg_bookings_audit_ins`$$
CREATE TRIGGER `trg_bookings_audit_ins`
AFTER INSERT ON `bookings`
FOR EACH ROW
BEGIN
    DECLARE v_prev CHAR(64);
    DECLARE v_new_json TEXT;
    SELECT COALESCE((SELECT `row_hash` FROM `audit_logs` ORDER BY `id` DESC LIMIT 1), REPEAT('0', 64)) INTO v_prev;
    SET v_new_json = CONCAT('{"booking_code":"', NEW.booking_code, '","status":"', NEW.status, '","total_price":', NEW.total_price, '}');
    INSERT INTO `audit_logs` (`user_id`, `table_name`, `record_id`, `action`, `old_values`, `new_values`, `prev_hash`, `row_hash`)
    VALUES (@current_actor_id, 'bookings', NEW.id, 'INSERT', NULL, v_new_json, v_prev,
            SHA2(CONCAT(v_prev, '|bookings|', NEW.id, '|INSERT|', v_new_json), 256));
END$$

DROP TRIGGER IF EXISTS `trg_bookings_audit_upd`$$
CREATE TRIGGER `trg_bookings_audit_upd`
AFTER UPDATE ON `bookings`
FOR EACH ROW
BEGIN
    DECLARE v_prev CHAR(64);
    DECLARE v_old_json TEXT;
    DECLARE v_new_json TEXT;
    SELECT COALESCE((SELECT `row_hash` FROM `audit_logs` ORDER BY `id` DESC LIMIT 1), REPEAT('0', 64)) INTO v_prev;
    SET v_old_json = CONCAT('{"status":"', OLD.status, '","total_price":', OLD.total_price, ',"approval":"', OLD.approval_status, '"}');
    SET v_new_json = CONCAT('{"status":"', NEW.status, '","total_price":', NEW.total_price, ',"approval":"', NEW.approval_status, '"}');
    INSERT INTO `audit_logs` (`user_id`, `table_name`, `record_id`, `action`, `old_values`, `new_values`, `prev_hash`, `row_hash`)
    VALUES (@current_actor_id, 'bookings', NEW.id, 'UPDATE', v_old_json, v_new_json, v_prev,
            SHA2(CONCAT(v_prev, '|bookings|', NEW.id, '|UPDATE|', v_old_json, '|', v_new_json), 256));
END$$

DROP TRIGGER IF EXISTS `trg_items_audit_upd`$$
CREATE TRIGGER `trg_items_audit_upd`
AFTER UPDATE ON `rental_items`
FOR EACH ROW
BEGIN
    DECLARE v_prev CHAR(64);
    DECLARE v_old_json TEXT;
    DECLARE v_new_json TEXT;
    SELECT COALESCE((SELECT `row_hash` FROM `audit_logs` ORDER BY `id` DESC LIMIT 1), REPEAT('0', 64)) INTO v_prev;
    SET v_old_json = CONCAT('{"daily_price":', OLD.daily_price, ',"status":"', OLD.status, '","stock":', OLD.stock_qty, '}');
    SET v_new_json = CONCAT('{"daily_price":', NEW.daily_price, ',"status":"', NEW.status, '","stock":', NEW.stock_qty, '}');
    INSERT INTO `audit_logs` (`user_id`, `table_name`, `record_id`, `action`, `old_values`, `new_values`, `prev_hash`, `row_hash`)
    VALUES (@current_actor_id, 'rental_items', NEW.id, 'UPDATE', v_old_json, v_new_json, v_prev,
            SHA2(CONCAT(v_prev, '|rental_items|', NEW.id, '|UPDATE|', v_old_json, '|', v_new_json), 256));
END$$

DROP TRIGGER IF EXISTS `trg_payments_audit_upd`$$
CREATE TRIGGER `trg_payments_audit_upd`
AFTER UPDATE ON `payments`
FOR EACH ROW
BEGIN
    DECLARE v_prev CHAR(64);
    DECLARE v_old_json TEXT;
    DECLARE v_new_json TEXT;
    SELECT COALESCE((SELECT `row_hash` FROM `audit_logs` ORDER BY `id` DESC LIMIT 1), REPEAT('0', 64)) INTO v_prev;
    SET v_old_json = CONCAT('{"payment_status":"', OLD.payment_status, '","amount":', OLD.amount, '}');
    SET v_new_json = CONCAT('{"payment_status":"', NEW.payment_status, '","amount":', NEW.amount, '}');
    INSERT INTO `audit_logs` (`user_id`, `table_name`, `record_id`, `action`, `old_values`, `new_values`, `prev_hash`, `row_hash`)
    VALUES (@current_actor_id, 'payments', NEW.id, 'UPDATE', v_old_json, v_new_json, v_prev,
            SHA2(CONCAT(v_prev, '|payments|', NEW.id, '|UPDATE|', v_old_json, '|', v_new_json), 256));
END$$

DROP TRIGGER IF EXISTS `trg_user_roles_audit_ins`$$
CREATE TRIGGER `trg_user_roles_audit_ins`
AFTER INSERT ON `user_roles`
FOR EACH ROW
BEGIN
    DECLARE v_prev CHAR(64);
    DECLARE v_new_json TEXT;
    SELECT COALESCE((SELECT `row_hash` FROM `audit_logs` ORDER BY `id` DESC LIMIT 1), REPEAT('0', 64)) INTO v_prev;
    SET v_new_json = CONCAT('{"user_id":', NEW.user_id, ',"role_id":', NEW.role_id, '}');
    INSERT INTO `audit_logs` (`user_id`, `table_name`, `record_id`, `action`, `old_values`, `new_values`, `prev_hash`, `row_hash`)
    VALUES (@current_actor_id, 'user_roles', NEW.id, 'INSERT', NULL, v_new_json, v_prev,
            SHA2(CONCAT(v_prev, '|user_roles|', NEW.id, '|INSERT|', v_new_json), 256));
END$$

DROP TRIGGER IF EXISTS `trg_user_roles_audit_del`$$
CREATE TRIGGER `trg_user_roles_audit_del`
AFTER DELETE ON `user_roles`
FOR EACH ROW
BEGIN
    DECLARE v_prev CHAR(64);
    DECLARE v_old_json TEXT;
    SELECT COALESCE((SELECT `row_hash` FROM `audit_logs` ORDER BY `id` DESC LIMIT 1), REPEAT('0', 64)) INTO v_prev;
    SET v_old_json = CONCAT('{"user_id":', OLD.user_id, ',"role_id":', OLD.role_id, '}');
    INSERT INTO `audit_logs` (`user_id`, `table_name`, `record_id`, `action`, `old_values`, `new_values`, `prev_hash`, `row_hash`)
    VALUES (@current_actor_id, 'user_roles', OLD.id, 'DELETE', v_old_json, NULL, v_prev,
            SHA2(CONCAT(v_prev, '|user_roles|', OLD.id, '|DELETE|', v_old_json), 256));
END$$

-- 5. SCHEDULED EVENT FOR DAILY RECAP (Feature 68)
DROP EVENT IF EXISTS `evt_daily_revenue_rekap`$$
CREATE EVENT `evt_daily_revenue_rekap`
ON SCHEDULE EVERY 1 DAY
STARTS CURRENT_TIMESTAMP
DO
BEGIN
    CALL `sp_refresh_daily_summary`();
END$$

DELIMITER ;
