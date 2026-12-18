-- ============================================================================
-- Migration 003: Master Data Enhancements, Reference Tables, Transactions & Workflow
-- Features: 26-44, 93-102, 153-155, 159
-- ============================================================================

-- 1. Reference Tables (Feature 29 - Replacing free text with FK references)
CREATE TABLE IF NOT EXISTS `ref_statuses` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `domain` VARCHAR(30) NOT NULL,
    `code` VARCHAR(30) NOT NULL,
    `label_id` VARCHAR(60) NOT NULL,
    `label_en` VARCHAR(60) NOT NULL,
    `badge_class` VARCHAR(30) NOT NULL DEFAULT 'badge-neutral',
    UNIQUE KEY `uq_ref_status` (`domain`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ref_currencies` (
    `code` CHAR(3) PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL,
    `symbol` VARCHAR(8) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Currency Rates Effective Per Date (Feature 93)
CREATE TABLE IF NOT EXISTS `currency_rates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `currency_code` CHAR(3) NOT NULL,
    `rate_to_idr` DECIMAL(14,4) NOT NULL,
    `valid_from` DATE NOT NULL,
    `valid_until` DATE NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_curr_period` (`currency_code`, `valid_from`),
    CONSTRAINT `chk_rate_pos` CHECK (`rate_to_idr` > 0),
    CONSTRAINT `chk_rate_dates` CHECK (`valid_until` >= `valid_from`),
    CONSTRAINT `fk_curr_ref` FOREIGN KEY (`currency_code`) REFERENCES `ref_currencies`(`code`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Enhance Master Tables (Soft Delete, Hierarchy, Multi-Org, Stock, Constraints, FULLTEXT)
ALTER TABLE `categories`
    ADD COLUMN IF NOT EXISTS `parent_id` INT UNSIGNED NULL AFTER `id`,
    ADD COLUMN IF NOT EXISTS `deleted_at` DATETIME NULL AFTER `sort_order`;
ALTER TABLE `categories` ADD INDEX IF NOT EXISTS `idx_cat_parent` (`parent_id`);

ALTER TABLE `locations`
    ADD COLUMN IF NOT EXISTS `organization_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`,
    ADD COLUMN IF NOT EXISTS `deleted_at` DATETIME NULL AFTER `is_active`;

ALTER TABLE `brands`
    ADD COLUMN IF NOT EXISTS `deleted_at` DATETIME NULL AFTER `country`;

ALTER TABLE `rental_items`
    ADD COLUMN IF NOT EXISTS `organization_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`,
    ADD COLUMN IF NOT EXISTS `stock_qty` INT NOT NULL DEFAULT 1 AFTER `deposit_amount`,
    ADD COLUMN IF NOT EXISTS `deleted_at` DATETIME NULL AFTER `description`,
    ADD COLUMN IF NOT EXISTS `version_no` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `deleted_at`;

ALTER TABLE `rental_items`
    ADD CONSTRAINT `chk_item_price_pos` CHECK (`daily_price` > 0),
    ADD CONSTRAINT `chk_item_disc_range` CHECK (`discount_percent` <= 90),
    ADD CONSTRAINT `chk_item_stock_nonneg` CHECK (`stock_qty` >= 0);

-- FULLTEXT index for feature 153
ALTER TABLE `rental_items`
    ADD FULLTEXT INDEX IF NOT EXISTS `ft_rental_items_search` (`name`, `description`, `spec_one`, `spec_two`);

ALTER TABLE `promos`
    ADD COLUMN IF NOT EXISTS `organization_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`,
    ADD COLUMN IF NOT EXISTS `max_usage` INT UNSIGNED NOT NULL DEFAULT 1000 AFTER `applicable_type`,
    ADD COLUMN IF NOT EXISTS `used_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `max_usage`,
    ADD COLUMN IF NOT EXISTS `deleted_at` DATETIME NULL AFTER `is_active`;

-- 4. Master Data Version History (Feature 32)
CREATE TABLE IF NOT EXISTS `master_versions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_type` VARCHAR(40) NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `version_no` INT UNSIGNED NOT NULL,
    `snapshot_json` LONGTEXT NOT NULL,
    `changed_by` INT UNSIGNED NULL,
    `change_reason` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_mv_entity` (`entity_type`, `entity_id`, `version_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Merged Duplicate Records Archive (Feature 95)
CREATE TABLE IF NOT EXISTS `merged_records_archive` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_type` VARCHAR(40) NOT NULL,
    `source_id` INT UNSIGNED NOT NULL,
    `target_id` INT UNSIGNED NOT NULL,
    `snapshot_json` LONGTEXT NOT NULL,
    `merged_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Document Number Sequences (Feature 35 - Atomic Concurrency-Safe Numbering)
CREATE TABLE IF NOT EXISTS `document_sequences` (
    `seq_key` VARCHAR(30) PRIMARY KEY,
    `prefix` VARCHAR(20) NOT NULL,
    `current_val` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Enhance Bookings Table (Multi-Org, Approval Level, Currency, Period, Due Date)
ALTER TABLE `bookings`
    MODIFY COLUMN `status` ENUM('draft', 'pending', 'confirmed', 'active', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS `organization_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`,
    ADD COLUMN IF NOT EXISTS `currency_code` CHAR(3) NOT NULL DEFAULT 'IDR' AFTER `total_price`,
    ADD COLUMN IF NOT EXISTS `exchange_rate` DECIMAL(14,4) NOT NULL DEFAULT 1.0000 AFTER `currency_code`,
    ADD COLUMN IF NOT EXISTS `approval_status` ENUM('not_required', 'pending_l1', 'pending_l2', 'approved', 'rejected') NOT NULL DEFAULT 'not_required' AFTER `status`,
    ADD COLUMN IF NOT EXISTS `due_at` DATETIME NULL AFTER `dropoff_time`,
    ADD COLUMN IF NOT EXISTS `idempotency_key` VARCHAR(64) NULL AFTER `notes`;

ALTER TABLE `bookings` ADD UNIQUE INDEX IF NOT EXISTS `uq_bookings_idempotency` (`idempotency_key`);
ALTER TABLE `bookings` ADD INDEX IF NOT EXISTS `idx_bookings_avail` (`item_id`, `status`, `pickup_date`, `dropoff_date`);
ALTER TABLE `bookings` ADD INDEX IF NOT EXISTS `idx_bookings_org_date` (`organization_id`, `created_at`);

-- 8. Booking Items Detail Table (Feature 34 - Header + Detail 1:N)
CREATE TABLE IF NOT EXISTS `booking_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NULL,
    `line_type` ENUM('unit', 'addon', 'insurance', 'driver') NOT NULL DEFAULT 'unit',
    `description` VARCHAR(140) NOT NULL,
    `qty` INT UNSIGNED NOT NULL DEFAULT 1,
    `days` INT UNSIGNED NOT NULL DEFAULT 1,
    `unit_price` DECIMAL(12,2) NOT NULL,
    `subtotal` DECIMAL(12,2) NOT NULL,
    `returned_qty` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `chk_bi_qty_pos` CHECK (`qty` >= 1),
    CONSTRAINT `chk_bi_price_nonneg` CHECK (`unit_price` >= 0),
    CONSTRAINT `fk_bi_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bi_item` FOREIGN KEY (`item_id`) REFERENCES `rental_items`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Inventory / Stock Mutations Ledger (Features 36, 39, 66)
CREATE TABLE IF NOT EXISTS `inventory_mutations` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `item_id` INT UNSIGNED NOT NULL,
    `ref_type` ENUM('initial', 'booking', 'cancel_reversal', 'return', 'partial_return', 'adjustment') NOT NULL,
    `ref_id` INT UNSIGNED NULL,
    `qty_delta` INT NOT NULL,
    `balance_after` INT NOT NULL,
    `notes` VARCHAR(255) NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_im_item_time` (`item_id`, `created_at`),
    CONSTRAINT `fk_im_item` FOREIGN KEY (`item_id`) REFERENCES `rental_items`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Booking Status Transition History (Feature 37)
CREATE TABLE IF NOT EXISTS `booking_status_history` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `old_status` VARCHAR(30) NULL,
    `new_status` VARCHAR(30) NOT NULL,
    `changed_by` INT UNSIGNED NULL,
    `reason` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_bsh_booking` (`booking_id`, `created_at`),
    CONSTRAINT `fk_bsh_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Multi-Level Approval Rules & Decision Trail (Features 38, 62, 92)
CREATE TABLE IF NOT EXISTS `approval_rules` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `rule_name` VARCHAR(80) NOT NULL,
    `min_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `max_amount` DECIMAL(12,2) NULL,
    `required_levels` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `approver_role_code` VARCHAR(40) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `booking_approvals` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `level_no` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `approver_id` INT UNSIGNED NULL,
    `decision` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `reason` VARCHAR(255) NULL,
    `decided_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ba_level` (`booking_id`, `level_no`),
    CONSTRAINT `fk_ba_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ba_approver` FOREIGN KEY (`approver_id`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Idempotency Keys (Feature 41)
CREATE TABLE IF NOT EXISTS `idempotency_keys` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `idem_key` VARCHAR(64) NOT NULL UNIQUE,
    `user_id` INT UNSIGNED NULL,
    `endpoint` VARCHAR(100) NOT NULL,
    `response_json` LONGTEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Transaction Attachments & File Versioning (Features 42, 144, 155)
CREATE TABLE IF NOT EXISTS `booking_attachments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `uploaded_by` INT UNSIGNED NOT NULL,
    `original_name` VARCHAR(180) NOT NULL,
    `stored_name` VARCHAR(120) NOT NULL,
    `mime_type` VARCHAR(80) NOT NULL,
    `file_size` INT UNSIGNED NOT NULL,
    `current_version` INT UNSIGNED NOT NULL DEFAULT 1,
    `is_archived` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_att_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_att_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `file_versions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `attachment_id` INT UNSIGNED NOT NULL,
    `version_no` INT UNSIGNED NOT NULL,
    `stored_name` VARCHAR(120) NOT NULL,
    `file_size` INT UNSIGNED NOT NULL,
    `uploaded_by` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_fv_ver` (`attachment_id`, `version_no`),
    CONSTRAINT `fk_fv_att` FOREIGN KEY (`attachment_id`) REFERENCES `booking_attachments`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Accounting Periods Closing / Locking (Feature 44)
CREATE TABLE IF NOT EXISTS `accounting_periods` (
    `period_ym` CHAR(7) PRIMARY KEY COMMENT 'Format YYYY-MM',
    `is_closed` TINYINT(1) NOT NULL DEFAULT 0,
    `closed_by` INT UNSIGNED NULL,
    `closed_at` DATETIME NULL,
    `reopen_reason` VARCHAR(255) NULL,
    `reopened_by` INT UNSIGNED NULL,
    `reopened_at` DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Payment Provider Webhook Events & Refunds (Features 98, 99)
ALTER TABLE `payments`
    MODIFY COLUMN `payment_status` ENUM('unpaid', 'pending', 'paid', 'failed', 'expired', 'refunded', 'partial_refund') NOT NULL DEFAULT 'unpaid';

CREATE TABLE IF NOT EXISTS `webhook_events` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_id` VARCHAR(80) NOT NULL UNIQUE,
    `provider` VARCHAR(40) NOT NULL DEFAULT 'midtrans_sim',
    `booking_code` VARCHAR(30) NOT NULL,
    `status` VARCHAR(30) NOT NULL,
    `payload_json` LONGTEXT NOT NULL,
    `signature` VARCHAR(128) NOT NULL,
    `processed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `booking_refund_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `booking_item_id` INT UNSIGNED NOT NULL,
    `refund_qty` INT UNSIGNED NOT NULL,
    `refund_amount` DECIMAL(12,2) NOT NULL,
    `reason` VARCHAR(255) NOT NULL,
    `processed_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_bri_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bri_item` FOREIGN KEY (`booking_item_id`) REFERENCES `booking_items`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Recurring Bookings (Feature 100)
CREATE TABLE IF NOT EXISTS `recurring_bookings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `item_id` INT UNSIGNED NOT NULL,
    `location_id` INT UNSIGNED NOT NULL,
    `interval_days` INT UNSIGNED NOT NULL DEFAULT 30,
    `duration_days` INT UNSIGNED NOT NULL DEFAULT 7,
    `next_run_date` DATE NOT NULL,
    `last_run_period` VARCHAR(20) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_rb_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rb_item` FOREIGN KEY (`item_id`) REFERENCES `rental_items`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Temporary Stock Holds (Feature 101)
CREATE TABLE IF NOT EXISTS `stock_holds` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `item_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `pickup_date` DATE NOT NULL,
    `dropoff_date` DATE NOT NULL,
    `qty` INT UNSIGNED NOT NULL DEFAULT 1,
    `expires_at` DATETIME NOT NULL,
    `released_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sh_item_exp` (`item_id`, `expires_at`, `released_at`),
    CONSTRAINT `fk_sh_item` FOREIGN KEY (`item_id`) REFERENCES `rental_items`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_sh_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Document Comments with @Mentions (Feature 159)
CREATE TABLE IF NOT EXISTS `booking_comments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `comment_text` TEXT NOT NULL,
    `mentioned_user_ids` VARCHAR(255) NULL,
    `deleted_at` DATETIME NULL,
    `deleted_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_bc_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bc_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Enhance Reviews for AI Sentiment + Human Correction (Feature 122) & CHECK Constraint (Feature 27)
ALTER TABLE `reviews`
    ADD COLUMN IF NOT EXISTS `ai_sentiment` ENUM('positif', 'netral', 'negatif') NULL AFTER `comment`,
    ADD COLUMN IF NOT EXISTS `ai_topic` VARCHAR(60) NULL AFTER `ai_sentiment`,
    ADD COLUMN IF NOT EXISTS `final_sentiment` ENUM('positif', 'netral', 'negatif') NULL AFTER `ai_topic`,
    ADD COLUMN IF NOT EXISTS `reviewed_by` INT UNSIGNED NULL AFTER `final_sentiment`,
    ADD COLUMN IF NOT EXISTS `reviewed_at` DATETIME NULL AFTER `reviewed_by`;

ALTER TABLE `reviews`
    ADD CONSTRAINT `chk_review_rating` CHECK (`rating` BETWEEN 1 AND 5);
