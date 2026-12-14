-- =========================================================================
-- Phase 5 Database Migration: CoverCraft Admin Dashboard & Fulfillment
-- Database: mobile_cover_store
-- =========================================================================

-- 1. Admins Table
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `role` ENUM('admin', 'super_admin') NOT NULL DEFAULT 'admin',
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `last_login_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_admin_username` (`username`),
  INDEX `idx_admin_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Admin Login Attempts Table (Brute-Force Attack Throttling)
CREATE TABLE IF NOT EXISTS `admin_login_attempts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `username` VARCHAR(100) NOT NULL,
  `attempted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_ip_attempt` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Enhance orders table with shipping fulfillment tracking
ALTER TABLE `orders`
  ADD COLUMN `courier_name` VARCHAR(100) NULL AFTER `order_status`,
  ADD COLUMN `tracking_number` VARCHAR(100) NULL AFTER `courier_name`,
  ADD COLUMN `dispatched_at` TIMESTAMP NULL DEFAULT NULL AFTER `tracking_number`,
  ADD COLUMN `delivered_at` TIMESTAMP NULL DEFAULT NULL AFTER `dispatched_at`;

-- 4. Order Status History Table (Fulfillment Audit Trail)
CREATE TABLE IF NOT EXISTS `order_status_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `previous_status` VARCHAR(50) NULL,
  `new_status` VARCHAR(50) NOT NULL,
  `comment` TEXT NULL,
  `courier_name` VARCHAR(100) NULL,
  `tracking_number` VARCHAR(100) NULL,
  `created_by` VARCHAR(100) NOT NULL DEFAULT 'admin',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_history_order` (`order_id`),
  CONSTRAINT `fk_history_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Store Settings Table (Dynamic Configuration)
CREATE TABLE IF NOT EXISTS `store_settings` (
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default store settings if empty
INSERT IGNORE INTO `store_settings` (`setting_key`, `setting_value`) VALUES
('store_name', 'CoverCraft'),
('store_tagline', 'Custom Mobile Covers & Phone Cases'),
('contact_email', 'support@covercraft.local'),
('contact_phone', '+91 98765 43210'),
('store_address', 'Indiranagar, Bengaluru, Karnataka, India - 560038'),
('shipping_charge', '49.00'),
('free_shipping_threshold', '499.00'),
('print_turnaround_info', 'Custom UV prints are prepared within 24–48 business hours.');

