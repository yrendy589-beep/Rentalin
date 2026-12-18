-- ============================================================================
-- Migration 004: Audit Logs, Hash Chain, Analytics, AI, API, Cache, Partitions, UX
-- Features: 48-62, 74, 103-110, 114-115, 118-139, 151-158, 167
-- ============================================================================

-- 1. Immutable Hash-Chained Audit Logs (Features 54, 58, 109)
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `table_name` VARCHAR(60) NOT NULL,
    `record_id` VARCHAR(60) NOT NULL,
    `action` ENUM('INSERT', 'UPDATE', 'DELETE') NOT NULL,
    `old_values` LONGTEXT NULL,
    `new_values` LONGTEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `prev_hash` CHAR(64) NOT NULL,
    `row_hash` CHAR(64) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_audit_tbl_rec` (`table_name`, `record_id`),
    INDEX `idx_audit_user_time` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Audit Archive (Feature 61 - Retention & Archival)
CREATE TABLE IF NOT EXISTS `audit_logs_archive` (
    `id` BIGINT UNSIGNED PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `table_name` VARCHAR(60) NOT NULL,
    `record_id` VARCHAR(60) NOT NULL,
    `action` ENUM('INSERT', 'UPDATE', 'DELETE') NOT NULL,
    `old_values` LONGTEXT NULL,
    `new_values` LONGTEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `prev_hash` CHAR(64) NOT NULL,
    `row_hash` CHAR(64) NOT NULL,
    `created_at` TIMESTAMP NOT NULL,
    `archived_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_arch_tbl_time` (`table_name`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. User Activity Logs (Features 56, 160)
CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `page` VARCHAR(100) NOT NULL,
    `action` VARCHAR(80) NOT NULL,
    `details` TEXT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_act_user_time` (`user_id`, `created_at`),
    INDEX `idx_act_time` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Structured Error Logs (Features 57, 167)
CREATE TABLE IF NOT EXISTS `error_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `severity` ENUM('INFO', 'WARNING', 'ERROR', 'CRITICAL') NOT NULL DEFAULT 'ERROR',
    `message` TEXT NOT NULL,
    `file_path` VARCHAR(255) NULL,
    `line_no` INT UNSIGNED NULL,
    `context_json` LONGTEXT NULL,
    `user_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_err_sev_time` (`severity`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Suspicious Activity / Security Alerts (Feature 60)
CREATE TABLE IF NOT EXISTS `security_alerts` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `alert_type` VARCHAR(60) NOT NULL,
    `severity` ENUM('low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'medium',
    `user_id` INT UNSIGNED NULL,
    `ip_address` VARCHAR(45) NULL,
    `description` VARCHAR(255) NOT NULL,
    `is_resolved` TINYINT(1) NOT NULL DEFAULT 0,
    `resolved_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Daily Revenue Summary Table (Feature 50 & 68 - Scheduled Event)
CREATE TABLE IF NOT EXISTS `daily_revenue_summary` (
    `summary_date` DATE NOT NULL,
    `item_type` ENUM('mobil', 'motor', 'hp') NOT NULL,
    `total_bookings` INT UNSIGNED NOT NULL DEFAULT 0,
    `total_revenue` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    `avg_booking_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`summary_date`, `item_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Saved Report Filters & Scheduled Reports (Features 104, 105)
CREATE TABLE IF NOT EXISTS `saved_report_filters` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `filter_json` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_srf_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `scheduled_reports` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `report_type` VARCHAR(50) NOT NULL,
    `recipient_email` VARCHAR(120) NOT NULL,
    `frequency` ENUM('daily', 'weekly', 'monthly') NOT NULL DEFAULT 'weekly',
    `last_sent_at` DATETIME NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_sr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Slow Query Log & Query Cache Store (Features 74, 115)
CREATE TABLE IF NOT EXISTS `slow_query_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `query_hash` CHAR(64) NOT NULL,
    `sql_text` TEXT NOT NULL,
    `duration_ms` DECIMAL(10,2) NOT NULL,
    `page` VARCHAR(100) NULL,
    `status` ENUM('open', 'indexed', 'ignored') NOT NULL DEFAULT 'open',
    `resolution_notes` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sql_hash` (`query_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `query_cache_store` (
    `cache_key` VARCHAR(120) PRIMARY KEY,
    `payload_json` LONGTEXT NOT NULL,
    `tag` VARCHAR(40) NOT NULL DEFAULT 'general',
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_qcs_tag` (`tag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Partitioned Large Telemetry Table (Features 72, 114)
-- Note: Partition key must be part of PRIMARY KEY; no FKs allowed on partitioned tables in MariaDB.
CREATE TABLE IF NOT EXISTS `telemetry_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_type` VARCHAR(40) NOT NULL,
    `user_id` INT UNSIGNED NULL,
    `item_id` INT UNSIGNED NULL,
    `duration_ms` INT UNSIGNED NOT NULL DEFAULT 0,
    `meta_json` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`, `created_at`),
    INDEX `idx_tel_type_date` (`event_type`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
PARTITION BY RANGE (YEAR(`created_at`) * 100 + MONTH(`created_at`)) (
    PARTITION p202606 VALUES LESS THAN (202607),
    PARTITION p202612 VALUES LESS THAN (202701),
    PARTITION p202706 VALUES LESS THAN (202707),
    PARTITION pmax VALUES LESS THAN MAXVALUE
);

-- 10. AI Integration Tables (Features 118-128)
CREATE TABLE IF NOT EXISTS `ai_call_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `feature_code` VARCHAR(40) NOT NULL,
    `model_name` VARCHAR(60) NOT NULL DEFAULT 'drivex-local-nlp-v1',
    `prompt_masked` TEXT NOT NULL,
    `response_text` LONGTEXT NULL,
    `tokens_in` INT UNSIGNED NOT NULL DEFAULT 0,
    `tokens_out` INT UNSIGNED NOT NULL DEFAULT 0,
    `estimated_cost_idr` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('success', 'blocked_quota', 'blocked_policy', 'error') NOT NULL DEFAULT 'success',
    `latency_ms` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ai_user_time` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_document_summaries` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `doc_type` VARCHAR(40) NOT NULL,
    `doc_id` INT UNSIGNED NOT NULL,
    `source_hash` CHAR(64) NOT NULL,
    `summary_text` TEXT NOT NULL,
    `model_version` VARCHAR(60) NOT NULL,
    `flagged_inaccurate` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_aisum_doc` (`doc_type`, `doc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_user_quotas` (
    `user_id` INT UNSIGNED PRIMARY KEY,
    `daily_limit` INT UNSIGNED NOT NULL DEFAULT 30,
    `updated_by` INT UNSIGNED NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_aiq_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_action_approvals` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `action_name` VARCHAR(60) NOT NULL,
    `payload_json` TEXT NOT NULL,
    `ai_rationale` TEXT NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `reviewed_by` INT UNSIGNED NULL,
    `review_notes` VARCHAR(255) NULL,
    `reviewed_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_eval_cases` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `question` VARCHAR(255) NOT NULL,
    `expected_keywords` VARCHAR(255) NOT NULL,
    `category` VARCHAR(40) NOT NULL DEFAULT 'general'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_eval_runs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `model_version` VARCHAR(60) NOT NULL,
    `total_cases` INT UNSIGNED NOT NULL,
    `passed_cases` INT UNSIGNED NOT NULL,
    `score_percent` DECIMAL(5,2) NOT NULL,
    `details_json` LONGTEXT NULL,
    `run_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `item_embeddings` (
    `item_id` INT UNSIGNED PRIMARY KEY,
    `model_version` VARCHAR(40) NOT NULL DEFAULT 'tfidf-v1',
    `vector_json` LONGTEXT NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ie_item` FOREIGN KEY (`item_id`) REFERENCES `rental_items`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. REST API Keys, Rate Limiting, Webhooks, Outbox, Cache, Background Jobs (Features 129-139)
CREATE TABLE IF NOT EXISTS `api_keys` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `key_prefix` VARCHAR(12) NOT NULL,
    `key_hash` CHAR(64) NOT NULL UNIQUE,
    `rate_limit_per_min` INT UNSIGNED NOT NULL DEFAULT 60,
    `last_used_at` DATETIME NULL,
    `revoked_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ak_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_rate_limits` (
    `bucket_key` VARCHAR(100) PRIMARY KEY,
    `window_start` DATETIME NOT NULL,
    `request_count` INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhook_subscriptions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `target_url` VARCHAR(255) NOT NULL,
    `secret_key` VARCHAR(120) NOT NULL,
    `event_types` VARCHAR(255) NOT NULL DEFAULT 'booking.created,payment.paid',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhook_deliveries` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `subscription_id` INT UNSIGNED NOT NULL,
    `event_name` VARCHAR(60) NOT NULL,
    `payload_json` LONGTEXT NOT NULL,
    `signature` VARCHAR(128) NOT NULL,
    `http_status` INT NULL,
    `attempt_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 4,
    `status` ENUM('pending', 'delivered', 'retrying', 'failed') NOT NULL DEFAULT 'pending',
    `next_retry_at` DATETIME NULL,
    `last_error` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_wd_sub` FOREIGN KEY (`subscription_id`) REFERENCES `webhook_subscriptions`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_outbox` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `recipient_email` VARCHAR(120) NOT NULL,
    `subject` VARCHAR(180) NOT NULL,
    `body_text` LONGTEXT NOT NULL,
    `status` ENUM('pending', 'sent', 'failed') NOT NULL DEFAULT 'pending',
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `last_error` VARCHAR(255) NULL,
    `sent_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_eo_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `external_api_cache` (
    `cache_key` VARCHAR(100) PRIMARY KEY,
    `provider` VARCHAR(40) NOT NULL,
    `payload_json` LONGTEXT NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `fetched_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `background_jobs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `job_type` VARCHAR(60) NOT NULL,
    `payload_json` LONGTEXT NULL,
    `status` ENUM('pending', 'running', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 3,
    `result_text` TEXT NULL,
    `created_by` INT UNSIGNED NULL,
    `started_at` DATETIME NULL,
    `finished_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_bj_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. In-App Notifications, Preferences & i18n Translations (Features 108, 151, 152, 158)
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `notif_type` ENUM('security', 'booking', 'promo', 'system', 'mention') NOT NULL DEFAULT 'system',
    `title` VARCHAR(140) NOT NULL,
    `message` TEXT NOT NULL,
    `link_url` VARCHAR(255) NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_notif_user_read` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_preferences` (
    `user_id` INT UNSIGNED NOT NULL,
    `notif_type` ENUM('security', 'booking', 'promo', 'system', 'mention') NOT NULL,
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`user_id`, `notif_type`),
    CONSTRAINT `fk_np_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ui_translations` (
    `t_key` VARCHAR(80) PRIMARY KEY,
    `text_id` VARCHAR(255) NOT NULL,
    `text_en` VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
