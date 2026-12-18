-- ============================================================================
-- Migration 002: Enterprise Auth, Sessions, OAuth, RBAC, Multi-Org & Privacy
-- Features: 01-22, 82-92, 143, 148-150
-- ============================================================================

-- 1. Organizations (Multi-Tenant / Unit Kerja Isolation - Features 18, 90)
CREATE TABLE IF NOT EXISTS `organizations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(30) NOT NULL UNIQUE,
    `name` VARCHAR(120) NOT NULL,
    `city` VARCHAR(80) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `organizations` (`id`, `code`, `name`, `city`, `is_active`) VALUES
(1, 'DRX-LPG', 'DriveX Lampung Pusat', 'Bandar Lampung', 1),
(2, 'DRX-JKT', 'DriveX Jabodetabek Hub', 'Jakarta Selatan', 1);

-- 2. Enhance users table for Auth, Lockout, 2FA, Encryption, Privacy, Lang, Multi-Org
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `username` VARCHAR(60) NULL AFTER `name`,
    ADD COLUMN IF NOT EXISTS `organization_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `role`,
    ADD COLUMN IF NOT EXISTS `branch_id` INT UNSIGNED NULL AFTER `organization_id`,
    ADD COLUMN IF NOT EXISTS `account_status` ENUM('pending_verification', 'active', 'locked', 'disabled', 'anonymized') NOT NULL DEFAULT 'active' AFTER `is_active`,
    ADD COLUMN IF NOT EXISTS `email_verified_at` DATETIME NULL AFTER `account_status`,
    ADD COLUMN IF NOT EXISTS `failed_login_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `email_verified_at`,
    ADD COLUMN IF NOT EXISTS `locked_until` DATETIME NULL AFTER `failed_login_attempts`,
    ADD COLUMN IF NOT EXISTS `two_factor_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `locked_until`,
    ADD COLUMN IF NOT EXISTS `ktp_encrypted` TEXT NULL AFTER `ktp_number`,
    ADD COLUMN IF NOT EXISTS `sim_encrypted` TEXT NULL AFTER `sim_number`,
    ADD COLUMN IF NOT EXISTS `encryption_key_version` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `sim_encrypted`,
    ADD COLUMN IF NOT EXISTS `preferred_lang` ENUM('id', 'en') NOT NULL DEFAULT 'id' AFTER `avatar`,
    ADD COLUMN IF NOT EXISTS `last_login_at` DATETIME NULL AFTER `preferred_lang`,
    ADD COLUMN IF NOT EXISTS `storage_quota_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 10485760 AFTER `last_login_at`,
    ADD COLUMN IF NOT EXISTS `deleted_at` DATETIME NULL AFTER `storage_quota_bytes`;

-- Backfill usernames cleanly for existing users
UPDATE `users` SET `username` = CONCAT('user_', `id`), `email_verified_at` = COALESCE(`email_verified_at`, NOW()) WHERE `username` IS NULL;
ALTER TABLE `users` ADD UNIQUE INDEX IF NOT EXISTS `uq_users_username` (`username`);
ALTER TABLE `users` ADD INDEX IF NOT EXISTS `idx_users_org` (`organization_id`);

-- 3. Login History (Feature 06)
CREATE TABLE IF NOT EXISTS `login_history` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `identifier` VARCHAR(120) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `user_agent` VARCHAR(255) NOT NULL,
    `device_label` VARCHAR(100) NOT NULL DEFAULT 'Web Browser',
    `login_method` VARCHAR(30) NOT NULL DEFAULT 'password',
    `success` TINYINT(1) NOT NULL DEFAULT 0,
    `failure_reason` VARCHAR(120) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_login_user_time` (`user_id`, `created_at`),
    INDEX `idx_login_ip_time` (`ip_address`, `created_at`),
    CONSTRAINT `fk_login_history_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Password Reset Tokens (Feature 07 - Hashed, Single-Use, Expiring)
CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL UNIQUE,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_pwd_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Magic Login Tokens (Feature 87 - Passwordless)
CREATE TABLE IF NOT EXISTS `magic_login_tokens` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL UNIQUE,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_magic_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Email Verification Tokens (Feature 89)
CREATE TABLE IF NOT EXISTS `email_verification_tokens` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL UNIQUE,
    `expires_at` DATETIME NOT NULL,
    `verified_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_verify_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Two-Factor OTP Codes (Feature 10)
CREATE TABLE IF NOT EXISTS `two_factor_codes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `code_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_2fa_user` (`user_id`, `expires_at`),
    CONSTRAINT `fk_2fa_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. User Sessions & Trusted Devices (Features 09, 88)
CREATE TABLE IF NOT EXISTS `user_sessions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `session_token_hash` CHAR(64) NOT NULL UNIQUE,
    `device_name` VARCHAR(100) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `user_agent` VARCHAR(255) NOT NULL,
    `is_trusted` TINYINT(1) NOT NULL DEFAULT 0,
    `last_activity_at` DATETIME NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `revoked_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sess_user_active` (`user_id`, `revoked_at`, `expires_at`),
    CONSTRAINT `fk_sess_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. External OAuth Identities (Features 82, 83, 84, 85, 86)
CREATE TABLE IF NOT EXISTS `user_external_identities` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `provider` ENUM('google', 'facebook', 'x') NOT NULL,
    `provider_user_id` VARCHAR(120) NOT NULL,
    `provider_email` VARCHAR(120) NULL,
    `display_name` VARCHAR(120) NULL,
    `linked_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ext_provider_uid` (`provider`, `provider_user_id`),
    INDEX `idx_ext_user` (`user_id`),
    CONSTRAINT `fk_ext_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Account Status Change Logs (Feature 11)
CREATE TABLE IF NOT EXISTS `account_status_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `target_user_id` INT UNSIGNED NOT NULL,
    `actor_user_id` INT UNSIGNED NULL,
    `old_status` VARCHAR(30) NOT NULL,
    `new_status` VARCHAR(30) NOT NULL,
    `reason` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_acc_log_target` FOREIGN KEY (`target_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_acc_log_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. RBAC Roles (Hierarchical with parent_role_id - Features 13, 17)
CREATE TABLE IF NOT EXISTS `roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(40) NOT NULL UNIQUE,
    `name` VARCHAR(80) NOT NULL,
    `description` VARCHAR(255) NULL,
    `parent_role_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_roles_parent` FOREIGN KEY (`parent_role_id`) REFERENCES `roles`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. RBAC Permissions (Feature 13)
CREATE TABLE IF NOT EXISTS `permissions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(60) NOT NULL UNIQUE,
    `module` VARCHAR(40) NOT NULL,
    `description` VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Role-Permissions Matrix (Feature 13)
CREATE TABLE IF NOT EXISTS `role_permissions` (
    `role_id` INT UNSIGNED NOT NULL,
    `permission_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`role_id`, `permission_id`),
    CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. User-Roles Assignment with Temporary Expiry (Features 14, 21)
CREATE TABLE IF NOT EXISTS `user_roles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `role_id` INT UNSIGNED NOT NULL,
    `assigned_by` INT UNSIGNED NULL,
    `expires_at` DATETIME NULL COMMENT 'NULL = permanen; terisi = hak sementara',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_user_role` (`user_id`, `role_id`),
    CONSTRAINT `fk_ur_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ur_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ur_assigner` FOREIGN KEY (`assigned_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Role Change Approval Requests (Features 22, 92 - Dual Control / SoD)
CREATE TABLE IF NOT EXISTS `role_change_requests` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `target_user_id` INT UNSIGNED NOT NULL,
    `role_id` INT UNSIGNED NOT NULL,
    `action_type` ENUM('grant', 'revoke', 'grant_temp') NOT NULL,
    `expires_at` DATETIME NULL,
    `reason` VARCHAR(255) NOT NULL,
    `requested_by` INT UNSIGNED NOT NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `approved_by` INT UNSIGNED NULL,
    `decision_notes` VARCHAR(255) NULL,
    `decided_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_rcr_target` FOREIGN KEY (`target_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rcr_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rcr_req` FOREIGN KEY (`requested_by`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_rcr_app` FOREIGN KEY (`approved_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Periodic Access Reviews (Feature 91)
CREATE TABLE IF NOT EXISTS `access_reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `target_user_id` INT UNSIGNED NOT NULL,
    `role_id` INT UNSIGNED NOT NULL,
    `reviewer_id` INT UNSIGNED NOT NULL,
    `decision` ENUM('retain', 'revoke') NOT NULL,
    `notes` VARCHAR(255) NOT NULL,
    `reviewed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ar_target` FOREIGN KEY (`target_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ar_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ar_rev` FOREIGN KEY (`reviewer_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Privacy Consents & Deletion Requests (Features 113, 148)
CREATE TABLE IF NOT EXISTS `privacy_consents` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `policy_version` VARCHAR(20) NOT NULL DEFAULT 'v2.0',
    `ip_address` VARCHAR(45) NOT NULL,
    `consented_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_pc_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `privacy_deletion_requests` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `reason` VARCHAR(255) NOT NULL,
    `status` ENUM('pending', 'completed', 'rejected') NOT NULL DEFAULT 'pending',
    `due_date` DATE NOT NULL,
    `processed_by` INT UNSIGNED NULL,
    `processed_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_pdr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
