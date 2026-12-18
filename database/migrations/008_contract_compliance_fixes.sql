-- ============================================================================
-- Migration 008: Contract Compliance Refinements
-- Fixes: Feature 85 (has_password for OAuth unlink guard),
--        Feature 94 (multi-hop category cycle guard),
--        Feature 101 (stock_holds conflict enforcement in sp_create_booking)
-- ============================================================================

ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `has_password` TINYINT(1) NOT NULL DEFAULT 1 AFTER `password_hash`;

DELIMITER $$

DROP TRIGGER IF EXISTS `trg_categories_no_cycle_upd`$$
CREATE TRIGGER `trg_categories_no_cycle_upd`
BEFORE UPDATE ON `categories`
FOR EACH ROW
BEGIN
    DECLARE v_ancestor INT UNSIGNED DEFAULT NULL;
    DECLARE v_hops INT DEFAULT 0;

    IF NEW.parent_id IS NOT NULL THEN
        IF NEW.parent_id = NEW.id THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Siklus hierarki ditolak: kategori tidak boleh menjadi induk dirinya sendiri.';
        END IF;

        SET v_ancestor = NEW.parent_id;
        WHILE v_ancestor IS NOT NULL AND v_hops < 15 DO
            IF v_ancestor = NEW.id THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Siklus hierarki ditolak: kategori turunan tidak boleh menjadi induk leluhurnya.';
            END IF;
            SELECT `parent_id` INTO v_ancestor FROM `categories` WHERE `id` = v_ancestor LIMIT 1;
            SET v_hops = v_hops + 1;
        END WHILE;
    END IF;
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
    DECLARE v_hold_conflicts INT DEFAULT 0;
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

    -- Check overlapping active bookings + non-expired holds by other users (Features 77, 101)
    SELECT COUNT(*) INTO v_active_conflicts
    FROM `bookings`
    WHERE `item_id` = p_item_id
      AND `status` IN ('pending', 'confirmed', 'active')
      AND NOT (`dropoff_date` < p_pickup_date OR `pickup_date` > p_dropoff_date)
    FOR UPDATE;

    SELECT COALESCE(SUM(`qty`), 0) INTO v_hold_conflicts
    FROM `stock_holds`
    WHERE `item_id` = p_item_id
      AND `user_id` <> p_user_id
      AND `released_at` IS NULL
      AND `expires_at` > NOW()
      AND NOT (`dropoff_date` < p_pickup_date OR `pickup_date` > p_dropoff_date)
    FOR UPDATE;

    IF (v_active_conflicts + v_hold_conflicts) >= v_stock THEN
        ROLLBACK;
        SET p_status_code = 409;
        SET p_message = IF(v_hold_conflicts > 0,
            'Unit sedang ditahan sementara oleh pengguna lain pada tanggal tersebut.',
            'Unit sudah dibooking pada rentang tanggal tersebut.');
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

    INSERT INTO `booking_items` (`booking_id`, `item_id`, `line_type`, `description`, `qty`, `days`, `unit_price`, `subtotal`)
    VALUES (p_booking_id, p_item_id, 'unit', v_item_name, 1, v_days, v_unit_eff, v_base_price);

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

    INSERT INTO `inventory_mutations` (`item_id`, `ref_type`, `ref_id`, `qty_delta`, `balance_after`, `notes`, `created_by`)
    VALUES (p_item_id, 'booking', p_booking_id, -1, GREATEST(0, v_stock - 1), CONCAT('Reservasi booking ', p_booking_code), p_user_id);

    INSERT INTO `booking_status_history` (`booking_id`, `old_status`, `new_status`, `changed_by`, `reason`)
    VALUES (p_booking_id, NULL, 'pending', p_user_id, 'Booking dibuat oleh pelanggan');

    IF v_approval_status IN ('pending_l1', 'pending_l2') THEN
        INSERT INTO `booking_approvals` (`booking_id`, `level_no`, `decision`) VALUES (p_booking_id, 1, 'pending');
    END IF;
    IF v_approval_status = 'pending_l2' THEN
        INSERT INTO `booking_approvals` (`booking_id`, `level_no`, `decision`) VALUES (p_booking_id, 2, 'pending');
    END IF;

    SET v_grand_pay = v_total_price + v_deposit;
    INSERT INTO `payments` (`booking_id`, `payment_method`, `amount`, `payment_status`, `transaction_ref`)
    VALUES (p_booking_id, p_payment_method, v_grand_pay, 'unpaid', CONCAT(UPPER(p_payment_method), '-', DATE_FORMAT(NOW(), '%Y%m%d%H%i%s'), '-', p_booking_id));

    UPDATE `stock_holds` SET `released_at` = NOW() WHERE `item_id` = p_item_id AND `user_id` = p_user_id AND `released_at` IS NULL;

    SELECT `email` INTO v_user_email FROM `users` WHERE `id` = p_user_id LIMIT 1;
    IF v_user_email IS NOT NULL THEN
        INSERT INTO `email_outbox` (`recipient_email`, `subject`, `body_text`)
        VALUES (v_user_email, CONCAT('Konfirmasi Booking ', p_booking_code), CONCAT('Booking ', p_booking_code, ' untuk ', v_item_name, ' berhasil dibuat. Total sewa + deposit: Rp ', FORMAT(v_grand_pay, 0)));
    END IF;

    COMMIT;
    SET p_status_code = 201;
    SET p_message = 'Booking berhasil dibuat melalui prosedur atomik.';
END$$

DELIMITER ;
