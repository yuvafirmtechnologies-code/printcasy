# CoverCraft — Mobile Cover Printing E-commerce Website (Phase 1 & Phase 2)

A responsive, mobile-first e-commerce web platform for custom mobile phone back cover printing.

This repository contains both:
- **Phase 1**: Architecture, phone catalogue validation (7,641 models), database design, and security baseline.
- **Phase 2**: Complete customer-facing storefront, shopping homepage, individual product detail pages (`product.php`), multi-image gallery, search bar, and Amazon-style responsive UI.

---

## 1. Project Overview & Requirements

- **PHP Version**: PHP 8.2+ (tested on PHP 8.4)
- **Database**: MySQL / MariaDB 10.4+ with InnoDB engine and `utf8mb4_unicode_ci`
- **Frontend**: Responsive HTML5, modern CSS3, and vanilla JavaScript (zero heavy framework dependencies)
- **Local Server**: XAMPP on Windows (or PHP built-in server)
- **Catalogue Storage**: Validated JSON source of truth (`data/brands.json` and `data/models.json`)
- **Product Gallery**: Dynamic multi-image SVG gallery storage via `product_images` relational table
- **Security Baseline**: CSRF tokens, strict session hardening, output escaping (`htmlspecialchars`), prepared SQL statements, script execution protection in storage folders

---

## 2. Project Folder Structure

```
mobile-cover-store/
│
├── index.php                 # Customer storefront homepage (Cover 1–4, hero, search bar, product cards)
├── product.php               # Dedicated product detail page (interactive image gallery, specs, 404 guard)
├── .env.example              # Safe environment configuration template
├── .env                      # Local environment configuration (git-ignored)
├── .htaccess                 # Root Apache security rules, header hardening & mime-type protection
├── .gitignore                # Git exclusions (ignores credentials, customer uploads, logs)
├── README.md                 # Project documentation and setup guide
│
├── config/
│   ├── .htaccess             # Denies direct browser access to configuration files
│   ├── config.php            # Core environment constants, storage paths & secure session initializer
│   └── database.php          # Reusable PDO singleton with auto-port fallback & sanitized error handling
│
├── includes/
│   ├── functions.php         # Catalogue loader, CSRF helpers, output escaping, validator & password hasher
│   ├── header.php            # Semantic HTML5 header, search bar, mobile navigation drawer & cart placeholder
│   └── footer.php            # Global footer with dynamic copyright, value props, toast alert & scripts
│
├── data/
│   ├── devices.json          # Untouched original Android device dataset (44,000+ certified entries)
│   ├── brands.json           # Filtered phone brand catalogue (38 major phone brands)
│   └── models.json           # Filtered phone models (7,641 models; non-phones excluded; Apple included)
│
├── database/
│   ├── .htaccess             # Denies direct browser access to SQL files
│   ├── schema.sql            # Normalized 8-table InnoDB database schema (with product_images)
│   └── seed.sql              # Seed data for Cover 1–4 and 12 gallery image relationships
│
├── assets/
│   ├── css/
│   │   └── style.css         # Clean, modern, responsive Amazon-style CSS (mobile-first, 360px to 1366px+)
│   ├── js/
│   │   └── app.js            # Image gallery switching, mobile navigation drawer, card clicks, toast alerts
│   └── images/
│       ├── products/         # 12 high-resolution product SVGs (front, angle profile, and material detail)
│       └── screenshots/      # Desktop, mobile, and product detail verification screenshots
│
└── storage/
    ├── .htaccess             # Hardened security: disables PHP/script execution in storage directories
    ├── uploads/              # Destination for customer photo uploads (Phase 3)
    └── print-ready/          # Destination for processed print-ready cover graphics (Phase 3)
```
│
├── assets/
│   ├── css/
│   │   └── style.css         # Complete mobile-first styles, layout, animations & buttons
│   ├── js/
│   │   └── app.js            # Frontend state, catalogue loading, dynamic dropdowns & photo preview
│   └── images/
│       └── .gitkeep          # Assets image directory
│
└── storage/
    ├── .htaccess             # Hardened security: disables PHP/script execution in storage directories
    ├── uploads/              # Destination for customer photo uploads (Phase 2+)
    │   └── .gitkeep
    └── print-ready/          # Destination for processed print-ready cover graphics (Phase 2+)
        └── .gitkeep
```

---

## 3. Database Architecture & Design

Database Name: `mobile_cover_store`

The database schema is normalized, follows InnoDB standards with strict foreign keys, uses `DECIMAL(10,2)` for financial fields, and preserves historical data even when the product catalogue evolves.

### Tables Overview

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| **`customers`** | Registered user accounts | `id`, `full_name`, `email` (unique), `phone`, `password_hash`, `created_at`, `updated_at` |
| **`products`** | Mobile cover catalog | `id`, `product_name`, `slug` (unique), `description`, `specifications`, `price`, `status`, timestamps |
| **`cart_items`** | Shopping cart line items | `id`, `session_id`, `customer_id`, `product_id`, `phone_brand`, `phone_model`, `quantity`, timestamps |
| **`orders`** | Customer orders (guest & user) | `id`, `order_number` (unique), `customer_id` (nullable for guest), `customer_name`, `phone`, `email`, `delivery_address`, `subtotal`, `shipping_charge`, `total_amount`, `payment_status`, `order_status`, timestamps |
| **`order_items`** | Immutable order snapshots | `id`, `order_id`, `product_id`, `product_name_snapshot`, `unit_price`, `quantity`, `phone_brand_snapshot`, `phone_model_snapshot`, `created_at` |
| **`custom_designs`**| Uploaded photo files | `id`, `order_item_id`, `cart_item_id` (for cart staging), `original_filename`, `stored_filename`, `file_path`, `mime_type`, `file_size`, `created_at` |
| **`payments`** | Gateway audit trail (Cashfree) | `id`, `order_id`, `gateway`, `gateway_order_id`, `gateway_payment_id`, `amount`, `payment_status`, timestamps |

### Key Architectural Decisions
- **Immutable Historical Snapshots**: `order_items` records `product_name_snapshot`, `unit_price`, `phone_brand_snapshot`, and `phone_model_snapshot`. If a product price changes or a phone model is deprecated, past receipts and fulfillment records remain 100% accurate.
- **Cart Pre-staging for Uploads**: `custom_designs` supports `cart_item_id` in addition to `order_item_id`, allowing customers to customize multiple covers, see them in their cart, and link them to the final order upon checkout.
- **Guest Checkout Ready**: `orders.customer_id` is nullable with `ON DELETE SET NULL`, enabling guest orders without requiring account creation.

---

## 4. XAMPP Setup & Database Installation

### Step A: Configure XAMPP Port
1. Open the **XAMPP Control Panel**.
2. Start the **Apache** and **MySQL** modules.
3. Note your MySQL port:
   - Default XAMPP MySQL port is **3306**.
   - If another MySQL instance is already running on port 3306, XAMPP typically runs on port **3307**.
4. Check or create your `.env` file in the project root:
   ```ini
   DB_HOST=127.0.0.1
   DB_PORT=3307
   DB_NAME=mobile_cover_store
   DB_USER=root
   DB_PASS=
   ```
   > **Note**: `config/database.php` automatically attempts connection fallback between port `3307` and `3306` if one is unreachable.

### Step B: Database Creation via phpMyAdmin
1. Open your browser and navigate to `http://localhost/phpmyadmin/` (or `http://localhost:8080/phpmyadmin/` if using custom Apache ports).
2. Click **New** in the left sidebar to create a database.
3. Database name: `mobile_cover_store`
4. Collation: `utf8mb4_unicode_ci`
5. Click **Create**.

### Step C: Import Schema & Seed Data
1. Select `mobile_cover_store` from the database list in phpMyAdmin.
2. Click the **Import** tab at the top.
3. Click **Choose File** and select `database/schema.sql` from this project folder.
4. Click **Import** (or **Go**) at the bottom.
5. Repeat the import step for `database/seed.sql` to populate the 4 starter cover products (`Cover 1` to `Cover 4`).

*(Alternatively, run via MySQL CLI):*
```bash
mysql -u root -P 3307 < database/schema.sql
mysql -u root -P 3307 < database/seed.sql
```

---

## 5. Running the Application

### Option 1: Via XAMPP Web Root (Apache)
1. Copy or symlink this folder into `C:\xampp\htdocs\mobile_cover_store_starter`.
2. Start **Apache** and **MySQL** in XAMPP.
3. Visit: `http://localhost/mobile_cover_store_starter/`

### Option 2: Via PHP Built-in Server
Open PowerShell / Terminal in this project directory:
```bash
php -S localhost:8000
```
Then open: `http://localhost:8000`

---

## 6. Phone Catalogue Management

### Catalogue JSON Files
- **`data/devices.json`**: The original Google Play certification raw dataset (44,080 records). **Do not edit or delete.**
- **`data/brands.json`**: JSON array of supported phone brand names.
- **`data/models.json`**: JSON object mapping brand names to arrays of supported phone models.

### JSON Format Specification
`data/brands.json`:
```json
[
  "Apple",
  "Samsung",
  "Google",
  "OnePlus",
  "Xiaomi"
]
```

`data/models.json`:
```json
{
  "Apple": [
    "iPhone 15",
    "iPhone 15 Plus",
    "iPhone 15 Pro",
    "iPhone 15 Pro Max"
  ],
  "OnePlus": [
    "OnePlus 12",
    "OnePlus 12R",
    "OnePlus Nord 4"
  ]
}
```

### Adding or Removing Brands & Models
1. **To add a new brand**:
   - Add the brand name string to `data/brands.json`.
   - Add a corresponding key in `data/models.json` with an array of models: `"BrandName": ["Model 1", "Model 2"]`.
2. **To add a phone model**:
   - Locate the brand key in `data/models.json`.
   - Append the exact phone model name to the array.
3. **To remove a brand or model**:
   - Remove the entry from `data/brands.json` and/or `data/models.json`.

### Exclusion Rules for Non-Phones
The catalogue has been cleansed and filtered to exclude:
- Tablets (`Tab`, `Tablet`, `MediaPad`, `Eee Pad`, `MeMO Pad`, `Fonepad`)
- Televisions & Displays (`Bravia`, `Smart TV`, `Interactive Display`)
- Streaming Sticks, Boxes, & Hubs (`Streaming Box`, `Streaming Stick`, `5G Hub`, `Nexus Player`)
- Wearables (`Smartwatch`, `Wear OS`, `Galaxy Gear`)

`includes/functions.php` continuously enforces this filter during runtime `load_phone_catalogue()` calls.

### Troubleshooting Catalogue Issues
- **Brand dropdown says "Catalogue unavailable"**: Check browser developer console (F12) for network errors. Ensure `data/brands.json` and `data/models.json` have valid JSON syntax and are readable.
- **Brand shows "No models available for this brand"**: Ensure the brand name in `brands.json` matches the exact case-sensitive key in `models.json`.
- **Changes not showing in browser**: Hard refresh with `Ctrl + F5` to clear browser cache.

---

## 7. Managing Products

The shop's available cover styles are stored in the `products` table in MySQL.

### Adding a New Product via SQL:
```sql
INSERT INTO `products` (`product_name`, `slug`, `description`, `specifications`, `price`, `status`)
VALUES (
    'Cover 5 - Leather Grip',
    'cover-5-leather-grip',
    'Vegan leather luxury back cover with embossed texture and metal camera ring.',
    'Material: PU Leather + TPU Frame\nFinish: Embossed Grain\nWeight: ~30g',
    599.00,
    'active'
);
```

To deactivate a product without deleting order history, update its status:
```sql
UPDATE `products` SET `status` = 'inactive' WHERE `slug` = 'cover-1';
```

---

## 8. Security Foundations Implemented

1. **Prepared Statements**: All SQL queries in `config/database.php` and `includes/functions.php` strictly utilize PDO prepared statements with parameter binding to prevent SQL injection.
2. **Output Escaping**: The `e($string)` helper enforces `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` to prevent Cross-Site Scripting (XSS).
3. **CSRF Protection**: Token generation (`csrf_token()`), form injection (`csrf_field()`), and verification (`verify_csrf_token()`) are ready for Phase 2 forms.
4. **Session Hardening**: Sessions configure `use_strict_mode = 1`, `use_only_cookies = 1`, `httponly = true`, and `samesite = Lax`.
5. **Direct Script Execution Prevention**: Dedicated `.htaccess` files in `/config`, `/database`, and `/storage` prevent browsers from directly browsing or running scripts inside these directories.
6. **Password Security**: Provided `hash_password()` uses `password_hash(..., PASSWORD_DEFAULT)` with cost factor 12. Plaintext passwords are never accepted or stored.

---

## 9. Current Phase 1 Limitations

- **Checkout & Payment**: The "Continue to order" button displays an informative toast confirmation and logs the customization selection to the browser console. Online payments via Cashfree, order persistence to MySQL, and payment webhooks will be implemented in Phase 2.
- **Server-side Photo Storing**: Client-side photo upload and direct preview (JPG, PNG, WEBP up to 10 MB) are functional; physical disk persistence to `storage/uploads/` will be activated in Phase 2 with order submission.
- **Admin Panel**: Product catalog, order status tracking, and cover printing fulfillment will be managed via the Phase 3 administrative dashboard.
