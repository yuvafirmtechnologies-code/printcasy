-- =========================================================================
-- Phase 4 Database Migration: Razorpay Integration & Order Finalization
-- Database: mobile_cover_store
-- Safe and idempotent migration script
-- =========================================================================

-- 1. Ensure foreign key on custom_designs.cart_item_id uses ON DELETE SET NULL
-- This prevents deleting customer design uploads when cart_items are cleared after order placement.
ALTER TABLE `custom_designs` DROP FOREIGN KEY `fk_custom_designs_cart_item`;

ALTER TABLE `custom_designs`
  ADD CONSTRAINT `fk_custom_designs_cart_item`
  FOREIGN KEY (`cart_item_id`) REFERENCES `cart_items` (`id`)
  ON DELETE SET NULL
  ON UPDATE CASCADE;

-- 2. Enhance payments table with Razorpay signature, payment method, and currency tracking
ALTER TABLE `payments`
  ADD COLUMN `gateway_signature` VARCHAR(255) NULL AFTER `gateway_payment_id`,
  ADD COLUMN `currency` VARCHAR(10) NOT NULL DEFAULT 'INR' AFTER `amount`,
  ADD COLUMN `payment_method` VARCHAR(50) NULL AFTER `currency`,
  ADD COLUMN `raw_response` TEXT NULL AFTER `payment_status`;

