-- =========================================================================
-- Model-wise Back-Cover Type Compatibility Migration
-- Database: mobile_cover_store
-- Safe and idempotent migration script
-- =========================================================================

-- 1. Create phone_brands table if not exists
CREATE TABLE IF NOT EXISTS `phone_brands` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_phone_brands_name` (`name`),
    UNIQUE KEY `uk_phone_brands_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Create phone_models table if not exists
CREATE TABLE IF NOT EXISTS `phone_models` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `brand_id` INT UNSIGNED DEFAULT NULL,
    `brand_name` VARCHAR(100) NOT NULL,
    `model_name` VARCHAR(150) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_brand_model` (`brand_name`, `model_name`),
    INDEX `idx_pm_brand_id` (`brand_id`),
    INDEX `idx_pm_brand_name` (`brand_name`),
    INDEX `idx_pm_model_name` (`model_name`),
    CONSTRAINT `fk_pm_brand` FOREIGN KEY (`brand_id`) REFERENCES `phone_brands` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Create model_cover_compatibility mapping table
CREATE TABLE IF NOT EXISTS `model_cover_compatibility` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `model_id` INT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `cover_type_code` VARCHAR(10) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_model_product` (`model_id`, `product_id`),
    INDEX `idx_mcc_model_id` (`model_id`),
    INDEX `idx_mcc_product_id` (`product_id`),
    INDEX `idx_mcc_cover_type_code` (`cover_type_code`),
    CONSTRAINT `fk_mcc_model` FOREIGN KEY (`model_id`) REFERENCES `phone_models` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_mcc_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
