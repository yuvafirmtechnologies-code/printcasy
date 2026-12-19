-- =========================================================================
-- Phase 7: Admin Control Center Safe & Idempotent Migration
-- Database: mobile_cover_store
-- Preserves all existing records and uses safe defaults.
-- =========================================================================

ALTER TABLE `products`
    ADD COLUMN IF NOT EXISTS `sku` VARCHAR(64) DEFAULT NULL AFTER `slug`,
    ADD COLUMN IF NOT EXISTS `is_featured` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`,
    ADD COLUMN IF NOT EXISTS `display_order` INT NOT NULL DEFAULT 0 AFTER `is_featured`,
    ADD COLUMN IF NOT EXISTS `low_stock_threshold` INT UNSIGNED NOT NULL DEFAULT 10 AFTER `stock_qty`;

ALTER TABLE `phone_brands`
    ADD COLUMN IF NOT EXISTS `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `slug`,
    ADD COLUMN IF NOT EXISTS `display_order` INT NOT NULL DEFAULT 0 AFTER `is_active`;

ALTER TABLE `phone_models`
    ADD COLUMN IF NOT EXISTS `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `compatibility_configured`,
    ADD COLUMN IF NOT EXISTS `display_order` INT NOT NULL DEFAULT 0 AFTER `is_active`;

ALTER TABLE `customers`
    ADD COLUMN IF NOT EXISTS `status` ENUM('active', 'disabled') NOT NULL DEFAULT 'active' AFTER `password_hash`,
    ADD COLUMN IF NOT EXISTS `admin_notes` TEXT DEFAULT NULL AFTER `status`;

ALTER TABLE `admins`
    MODIFY COLUMN `role` ENUM('super_admin', 'admin', 'order_manager', 'product_manager', 'customer_support') NOT NULL DEFAULT 'admin';

CREATE TABLE IF NOT EXISTS `notification_logs` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `channel` ENUM('email', 'sms', 'whatsapp') NOT NULL,
    `recipient` VARCHAR(150) NOT NULL,
    `subject_or_template` VARCHAR(200) DEFAULT NULL,
    `status` VARCHAR(50) NOT NULL DEFAULT 'not_configured',
    `details` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_nl_channel` (`channel`),
    INDEX `idx_nl_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
