-- =========================================================================
-- Phase 6: 25% Prepaid + 75% COD Split Payment Support
-- Database: mobile_cover_store
-- Safe and idempotent migration (preserves all existing order records)
-- =========================================================================

ALTER TABLE `orders`
    MODIFY COLUMN `payment_status` ENUM('pending', 'partially_paid', 'paid', 'failed', 'refunded') NOT NULL DEFAULT 'pending';

ALTER TABLE `orders`
    ADD COLUMN IF NOT EXISTS `payment_option` ENUM('full_prepaid', 'partial_cod_25') NOT NULL DEFAULT 'full_prepaid' AFTER `total_amount`,
    ADD COLUMN IF NOT EXISTS `advance_paid` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `payment_option`,
    ADD COLUMN IF NOT EXISTS `cod_balance` DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER `advance_paid`,
    ADD COLUMN IF NOT EXISTS `delivery_payment_status` ENUM('not_applicable', 'cod_pending', 'cod_collected') NOT NULL DEFAULT 'not_applicable' AFTER `cod_balance`;
