-- =========================================================================
-- Mobile Cover Printing E-commerce Website - Phase 1 Seed Data
-- Database: mobile_cover_store
-- Table: products
-- =========================================================================

USE `mobile_cover_store`;

-- -------------------------------------------------------------------------
-- Initial Placeholder Products: Cover 1 to Cover 4
-- NOTE: These are starter placeholder records for development and testing.
-- Final pricing, product descriptions, and technical specifications
-- should be configured by the shop administrator before production launch.
-- -------------------------------------------------------------------------
INSERT INTO `products` (`id`, `product_name`, `slug`, `description`, `specifications`, `price`, `status`)
VALUES
(
    1,
    'Cover 1',
    'cover-1',
    '[SAMPLE DATA] Classic snap-on slim hard shell cover. Precision fit with edge protection and high-resolution photo print surface.',
    'Material: Impact-resistant Polycarbonate\nFinish: Premium Matte\nThickness: 1.2 mm\nWeight: ~20g\nSample Record: Yes',
    299.00,
    'active'
),
(
    2,
    'Cover 2',
    'cover-2',
    '[SAMPLE DATA] Soft flexible silicone TPU cover with all-around bumper shock absorption and vibrant fade-resistant UV printing.',
    'Material: Flexible Thermoplastic Polyurethane (TPU)\nFinish: Semi-Gloss with Clear Grip Edges\nThickness: 1.5 mm\nWeight: ~25g\nSample Record: Yes',
    349.00,
    'active'
),
(
    3,
    'Cover 3',
    'cover-3',
    '[SAMPLE DATA] Luxury 9H tempered glass back cover with soft shockproof TPU border. Ultra-glossy photo depth and scratch resistance.',
    'Material: 9H Toughened Glass + Soft TPU Frame\nFinish: Ultra High-Gloss Mirror Finish\nThickness: 2.0 mm\nWeight: ~35g\nSample Record: Yes',
    449.00,
    'active'
),
(
    4,
    'Cover 4',
    'cover-4',
    '[SAMPLE DATA] Heavy-duty rugged hybrid armor case with dual-layer shock dispersion and reinforced corners for maximum durability.',
    'Material: Polycarbonate Outer Shell + Shock-Absorbing Inner Core\nFinish: Textured Armor Grip\nThickness: 2.5 mm\nWeight: ~42g\nSample Record: Yes',
    499.00,
    'active'
)
ON DUPLICATE KEY UPDATE
    `product_name` = VALUES(`product_name`),
    `description` = VALUES(`description`),
    `specifications` = VALUES(`specifications`),
    `price` = VALUES(`price`),
    `status` = VALUES(`status`);

-- -------------------------------------------------------------------------
-- Gallery Images for Products: Cover 1 to Cover 4
-- -------------------------------------------------------------------------
INSERT INTO `product_images` (`product_id`, `image_path`, `alt_text`, `is_primary`, `display_order`)
VALUES
(1, 'assets/images/products/cover-1-front.svg', 'Cover 1 - Classic Snap-on Slim Hard Case Front View', 1, 1),
(1, 'assets/images/products/cover-1-angle.svg', 'Cover 1 - Slim Profile Angle View', 0, 2),
(1, 'assets/images/products/cover-1-detail.svg', 'Cover 1 - Matte Polycarbonate Texture Detail', 0, 3),

(2, 'assets/images/products/cover-2-front.svg', 'Cover 2 - Flexible Silicone TPU Shockproof Case Front View', 1, 1),
(2, 'assets/images/products/cover-2-angle.svg', 'Cover 2 - Air-Cushion Bumper Corner Angle View', 0, 2),
(2, 'assets/images/products/cover-2-detail.svg', 'Cover 2 - Non-Slip Hex Grip Texture Detail', 0, 3),

(3, 'assets/images/products/cover-3-front.svg', 'Cover 3 - Luxury 9H Tempered Glass Back Case Front View', 1, 1),
(3, 'assets/images/products/cover-3-angle.svg', 'Cover 3 - High-Gloss Reflection Angle View', 0, 2),
(3, 'assets/images/products/cover-3-detail.svg', 'Cover 3 - Oleophobic Scratch-Proof Glass Detail', 0, 3),

(4, 'assets/images/products/cover-4-front.svg', 'Cover 4 - Heavy-Duty Rugged Dual-Layer Armor Case Front View', 1, 1),
(4, 'assets/images/products/cover-4-angle.svg', 'Cover 4 - Reinforced Corner Drop Armor Angle View', 0, 2),
(4, 'assets/images/products/cover-4-detail.svg', 'Cover 4 - Tactical Armor Core Grip Detail', 0, 3)
ON DUPLICATE KEY UPDATE
    `image_path` = VALUES(`image_path`),
    `alt_text` = VALUES(`alt_text`),
    `is_primary` = VALUES(`is_primary`),
    `display_order` = VALUES(`display_order`);

