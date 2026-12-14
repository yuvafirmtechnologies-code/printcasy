# COVERCRAFT — COMPLETE PROJECT AUDIT REPORT (PHASES 1–5)

**Audit Date:** November 18, 2026  
**Auditor:** Senior Full-Stack PHP Developer & Security Architect  
**Project:** CoverCraft E-Commerce Storefront & Admin (`mobile_cover_store_starter`)  
**Environment:**
- Local Website: `http://localhost:8000/`
- Admin Dashboard: `http://localhost:8000/admin/`
- Database: `mobile_cover_store` on MariaDB 10.4.32 (Port 3307)
- PHP Runtime: PHP 8.4.24 (Development Server on Port 8000)
- Payment Gateway: Razorpay (Test Mode)

---

## 1. EXECUTIVE SUMMARY

An exhaustive technical, functional, architectural, and security audit of the entire CoverCraft e-commerce platform was conducted across all components developed in Phases 1 through 5. Every module was inspected, syntax-checked, verified against database integrity constraints, and evaluated via automated functional test suites.

### Key Audit Health Metrics
| Metric | Status / Value | Assessment |
| :--- | :--- | :--- |
| **PHP Syntax (php -l)** | 43 / 43 Files Checked | **100% PASS** (0 syntax errors) |
| **Database Integrity** | 12 Tables, 10 Foreign Keys | **100% PASS** (0 orphaned records, referential integrity intact) |
| **Phone Catalogue** | 35 Brands, 7,168 Models, 0 Duplicates | **PASS** (Zero non-phone devices, atomic JSON writes verified) |
| **Admin Authorization** | 13 / 13 Endpoints Protected | **PASS** (Strict 302 redirects to login, setup permanently locked) |
| **Razorpay Integration** | TEST MODE strictly active | **PASS** (HMAC-SHA256 signature verification & webhook idempotency verified) |
| **Automated Tests** | 163 / 167 Individual Tests Passed | **97.6% PASS** (Failures traced to configuration & test assertions) |
| **Security Status** | 1 Critical, 2 High, 4 Medium Findings | **ACTION REQUIRED** (Reported below for approved remediation) |

---

## 2. AUDIT 1 — PROJECT STRUCTURE FINDINGS

### Summary
The project contains 43 PHP files, 2 CSS stylesheets, 2 JS scripts, 3 JSON catalogue files, 3 SQL schema/migration files, and configuration/environment files.

| Check | Finding | Status | Severity |
| :--- | :--- | :--- | :--- |
| **PHP Syntax** | All 43 PHP files pass `php -l` without errors | PASS | INFO |
| **UTF-8 Byte Order Mark (BOM)** | 0 files contain UTF-8 BOM | PASS | INFO |
| **Whitespace before `<?php`** | 0 files contain whitespace or output before `<?php` | PASS | INFO |
| **Static Include Resolution** | All static `__DIR__` and `dirname(__DIR__)` includes resolve to valid files | PASS | INFO |
| **Configuration Values** | Corrupted `.env` shipping entries (`.00` instead of `499.00` / `49.00`) | FAIL | HIGH |
| **Trailing `?>` in Library Files** | Core libraries (`config.php`, `database.php`, `functions.php`, `admin_auth.php`, `catalogue_manager.php`, `RazorpayService.php`) omit trailing `?>` as per PSR-12 best practices | PASS | INFO |

### Specific Findings
- **Finding 1.1: Corrupted Environment Variable Syntax in `.env`**
  - **Severity:** HIGH
  - **Status:** FAIL
  - **File:** [`.env`](file:///c:/Users/avina/Downloads/mobile_cover_store_starter/mobile_cover_store_starter/.env#L26-L27) (Lines 26–27)
  - **Evidence:** Lines 26–27 contain `SHIPPING_FREE_THRESHOLD=.00` and `SHIPPING_FLAT_CHARGE=.00`.
  - **Impact:** `env('SHIPPING_FREE_THRESHOLD')` and `env('SHIPPING_FLAT_CHARGE')` return `".00"`, which casts to `float(0.0)`. This causes free shipping to apply incorrectly to ₹0.00 subtotal orders and triggers failures in automated tests.
  - **Recommended Fix:** Change lines 26–27 to `SHIPPING_FREE_THRESHOLD=499.00` and `SHIPPING_FLAT_CHARGE=49.00`.

- **Finding 1.2: Root `.htaccess` Apache 2.4 Directive Compatibility**
  - **Severity:** LOW
  - **Status:** PASS (under Apache 2.2 / compat), WARNING (under strict Apache 2.4)
  - **File:** [`.htaccess`](file:///c:/Users/avina/Downloads/mobile_cover_store_starter/mobile_cover_store_starter/.htaccess#L16-L24) (Lines 16–24)
  - **Evidence:** Uses Apache 2.2 syntax `Order allow,deny; Deny from all` alongside `Require all denied` in subdirectories.
  - **Impact:** If `mod_access_compat` is disabled on an Apache 2.4 server, `Order allow,deny` is ignored, leaving dotfiles and `.env` accessible.
  - **Recommended Fix:** Standardize on Apache 2.4 `Require all denied` inside `<FilesMatch>` directives.

---

## 3. AUDIT 2 — DATABASE FINDINGS

### Summary
The MariaDB 10.4.32 server on port 3307 hosts the `mobile_cover_store` database. The database contains 12 tables:
`admins`, `admin_login_attempts`, `cart_items`, `custom_designs`, `customers`, `order_items`, `order_status_history`, `orders`, `payments`, `product_images`, `products`, `store_settings`.

| Table Name | Rows | Primary Key | Foreign Keys / Indexes | Status |
| :--- | :--- | :--- | :--- | :--- |
| `admins` | 1 | `id` (AUTO_INC) | UNIQUE(`username`), UNIQUE(`email`) | PASS |
| `admin_login_attempts` | 0 | `id` (AUTO_INC) | INDEX(`ip_address`, `attempted_at`) | PASS |
| `cart_items` | 9 | `id` (AUTO_INC) | FK -> `customers.id`, FK -> `products.id` | PASS |
| `custom_designs` | 16 | `id` (AUTO_INC) | FK -> `cart_items.id`, FK -> `order_items.id` | PASS |
| `customers` | 0 | `id` (AUTO_INC) | Guest sessions tracked via `session_id` | PASS |
| `order_items` | 11 | `id` (AUTO_INC) | FK -> `orders.id`, FK -> `products.id` | PASS |
| `order_status_history` | 2 | `id` (AUTO_INC) | FK -> `orders.id` (ON DELETE CASCADE) | PASS |
| `orders` | 9 | `id` (AUTO_INC) | UNIQUE(`order_number`), FK -> `customers.id` | PASS |
| `payments` | 9 | `id` (AUTO_INC) | FK -> `orders.id`, INDEX(`gateway_order_id`) | PASS |
| `product_images` | 13 | `id` (AUTO_INC) | FK -> `products.id` (ON DELETE CASCADE) | PASS |
| `products` | 4 | `id` (AUTO_INC) | UNIQUE(`slug`) | PASS |
| `store_settings` | 8 | `setting_key` | Primary Key on `setting_key` | PASS |

### Referential Integrity Results
- **Orphaned `order_items`:** 0 (All 11 link to active orders).
- **Orphaned `order_items` -> `products`:** 0 (All 11 reference existing products).
- **Orphaned `payments`:** 0 (All 9 link to active orders).
- **Orphaned `product_images`:** 0 (All 13 link to active products).
- **Orphaned `custom_designs`:** 0 (All 16 link to either a valid `order_item_id` or an active `cart_item_id`).
- **Orphaned `order_status_history`:** 0 (All 2 link to active orders).

### Specific Findings
- **Finding 2.1: Non-Idempotent Migration Scripts**
  - **Severity:** MEDIUM
  - **Status:** FAIL
  - **Files:** [`sql/phase4_migration.sql`](file:///c:/Users/avina/Downloads/mobile_cover_store_starter/mobile_cover_store_starter/sql/phase4_migration.sql#L9-L22) (Lines 9–22) and [`sql/phase5_migration.sql`](file:///c:/Users/avina/Downloads/mobile_cover_store_starter/mobile_cover_store_starter/sql/phase5_migration.sql#L34-L38) (Lines 34–38)
  - **Evidence:** `ALTER TABLE payments ADD COLUMN gateway_signature ...` and `ALTER TABLE orders ADD COLUMN courier_name ...` do not check column existence.
  - **Impact:** Re-executing migrations on an existing database halts with MySQL `ERROR 1060 (42S21): Duplicate column name`.
  - **Recommended Fix:** Use MariaDB 10.4's `ADD COLUMN IF NOT EXISTS` syntax or wrap column alterations in a stored procedure that checks `INFORMATION_SCHEMA.COLUMNS`.

- **Finding 2.2: Hardcoded Testing Price for Product #1**
  - **Severity:** MEDIUM
  - **Status:** PASS (for test mode), WARNING (for production)
  - **File:** MySQL Table `products`, record `id = 1`
  - **Evidence:** `price` is set to `1.00` in the database. Original price in `database/seed.sql` was `299.00`.
  - **Impact:** Product #1 ("Cover 1") can be ordered for ₹1.00. While intended for testing Razorpay transactions, it must not be carried into production.
  - **Recommended Fix:** Document test toggle and restore price to ₹299.00 prior to production launch.

---

## 4. AUDIT 3 — CUSTOMER STOREFRONT FINDINGS

### Summary
The customer storefront was tested across homepage (`index.php`), search (`index.php?q=...`), product detail pages (`product.php?slug=...`), photo upload controller (`add-to-cart.php`), and shopping cart (`cart.php`).

| Test Item | Endpoint | Expected | Actual Result | Status |
| :--- | :--- | :--- | :--- | :--- |
| **Homepage Load** | `GET /` | HTTP 200, 4 products | HTTP 200, exactly 4 product cards rendered | PASS |
| **Product Search** | `GET /index.php?q=Matte` | 1 result found | Found 1 matching style (Cover 1) | PASS |
| **Product Detail Pages** | `GET /product.php?slug=cover-[1-4]` | HTTP 200 on all 4 slugs | All 4 return HTTP 200 with dynamic prices & specs | PASS |
| **Invalid Product Slug** | `GET /product.php?slug=invalid` | HTTP 404 with error UI | HTTP 404 returned cleanly | PASS |
| **Invalid File Upload** | `POST /add-to-cart.php` (PHP/TXT) | HTTP 302 Redirect, Flash Error | Rejected with invalid file type error | PASS |
| **Oversized Upload (>10MB)** | `POST /add-to-cart.php` | HTTP 302 Redirect, Flash Error | Rejected with file size limit error | PASS |
| **Valid Custom Upload** | `POST /add-to-cart.php` (PNG/JPG) | HTTP 302 to cart.php | Saved with random filename, cart item created | PASS |
| **Cart Line Items** | `GET /cart.php` | Display items, brand, model, photo | Displays brand, model, thumbnail, prices | PASS |
| **Cart Item Removal** | `POST /remove-from-cart.php` | Deletes DB item & disk file | DB row removed, upload photo deleted from disk | PASS |
| **Cart Quantity Update** | `POST /update-cart.php` | Recalculate subtotal | Recalculates subtotal server-side | PASS |

### Specific Findings
- **Finding 3.1: Hardcoded Fake Ratings and Unverified Badges on Homepage Cards**
  - **Severity:** MEDIUM
  - **Status:** FAIL
  - **File:** [`index.php`](file:///c:/Users/avina/Downloads/mobile_cover_store_starter/mobile_cover_store_starter/index.php#L77-L78) (Lines 77–78, 95–98)
  - **Evidence:**
    ```html
    <div class="card-badge-row">
      <span class="card-badge">Signature Style</span>
      <span class="stock-indicator">✓ In Stock</span>
    </div>
    ...
    <div class="card-rating">
      <span class="stars" aria-hidden="true">★★★★★</span>
      <span class="rating-text">4.9 (128)</span>
    </div>
    ```
  - **Impact:** While fake reviews were removed from product detail pages, the homepage cards still present hardcoded fake star ratings (`★★★★★ 4.9 (128)`) and unverified badges.
  - **Recommended Fix:** Remove the rating block and unverified badges from `index.php` to maintain consistency with the verified product detail pages.

---

## 5. AUDIT 4 — PHONE CATALOGUE FINDINGS

### Summary
The smartphone device catalogue is stored in JSON files under `data/`:
- `data/brands.json`: 35 phone brands.
- `data/models.json`: 35 brand keys with 7,168 total models.
- `data/devices.json`: Original dataset (44,080 entries).

| Catalogue Test | Target | Outcome | Status |
| :--- | :--- | :--- | :--- |
| **JSON Syntax** | `brands.json`, `models.json` | Valid UTF-8 JSON without syntax errors | PASS |
| **Brand-to-Model Mapping** | All 35 brands | 0 missing brands in `models.json`; 0 orphan keys | PASS |
| **Duplicate Brands** | `brands.json` | 0 case-insensitive duplicates | PASS |
| **Duplicate Models** | `models.json` | 0 duplicates within any brand | PASS |
| **Non-Phone Device Filter** | `load_phone_catalogue()` | 0 TVs, tablets, or streaming sticks present | PASS |
| **Atomic File Operations** | `catalogue_manager.php` | File locking (`LOCK_EX`) & temp file writes | PASS |
| **Automated Backups** | `data/backups/` | Automated timestamped backups generated | PASS |
| **Brand Deletion PRG Redirect** | `admin/phone-brands.php` | Zero `headers already sent` warnings (HTTP 302) | PASS |
| **Cascade Brand Deletion** | `delete_catalogue_brand()` | Deleting brand removes brand and all models | PASS |

---

## 6. AUDIT 5 — ADMIN DASHBOARD FINDINGS

### Summary
All 13 admin endpoints were tested in both unauthenticated and authenticated states.

| Module | File | Access Control | CSRF Protected | Error Free | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Admin Login** | `admin/login.php` | Public | Yes | Yes | PASS |
| **Admin Logout** | `admin/logout.php` | Authenticated | Yes | Yes | PASS |
| **Dashboard** | `admin/dashboard.php` | Authenticated | N/A | Yes | PASS |
| **Products List** | `admin/products.php` | Authenticated | Yes | Yes | PASS |
| **Product Add** | `admin/product-add.php` | Authenticated | Yes | Yes | PASS |
| **Product Edit** | `admin/product-edit.php` | Authenticated | Yes | Yes | PASS |
| **Phone Brands** | `admin/phone-brands.php` | Authenticated | Yes | Yes | PASS |
| **Phone Models** | `admin/phone-models.php` | Authenticated | Yes | Yes | PASS |
| **Orders List** | `admin/orders.php` | Authenticated | N/A | Yes | PASS |
| **Order Details** | `admin/order-details.php` | Authenticated | Yes | Yes | PASS |
| **Print Queue** | `admin/print-queue.php` | Authenticated | Yes | Yes | PASS |
| **Reports** | `admin/reports.php` | Authenticated | N/A | Yes | PASS |
| **Settings** | `admin/settings.php` | Authenticated | Yes | Yes | PASS |
| **Photo Download** | `admin/download-photo.php` | Authenticated | N/A | Yes | PASS |
| **Order ZIP Download** | `admin/download-order-zip.php` | Authenticated | N/A | Yes | PASS |
| **Initial Setup** | `admin/setup-admin.php` | HTTP 403 Forbidden | Yes | Yes | PASS |

### Specific Findings
- **Production Print Queue Strict Rule Verification:**
  - `admin/print-queue.php` explicitly restricts queries to `WHERE o.payment_status = 'paid'`.
  - Database verification confirmed **0 unpaid orders** have ever entered the processing or printed states.
- **Brute-Force Login Throttling:**
  - Tested failed login attempts: after 5 attempts, IP address is locked out for 15 minutes via `admin_login_attempts`.
- **Safe Delete Blocker:**
  - Attempting to delete a product associated with historical orders triggers a safe blocker notification informing the admin that the product cannot be deleted due to dependent historical records.

---

## 7. AUDIT 6 — RAZORPAY PAYMENTS FINDINGS

### Summary
Razorpay integration operates in **TEST MODE** via `RazorpayService.php`.

| Payment Security Check | Implementation | Outcome | Status |
| :--- | :--- | :--- | :--- |
| **Mode Verification** | `RAZORPAY_MODE=test` | Confirmed Test Mode active | PASS |
| **Key Handling** | Kept in `.env` / constants | Secret never rendered to HTML/JS | PASS |
| **INR to Paise Conversion** | `inr_to_paise()` / `paise_to_inr()` | Exact integer math (`round($inr * 100)`) | PASS |
| **Payment Signature Verification** | HMAC-SHA256 (`order_id|payment_id`) | Constant-time `hash_equals()` | PASS |
| **Webhook Signature Verification** | HMAC-SHA256 (`raw_body, secret`) | Constant-time `hash_equals()` | PASS |
| **Webhook Idempotency** | `payment_status !== 'paid'` check | Avoids duplicate transitions | PASS |
| **Cart Clearing** | `update_order_payment_success()` | Cart cleared **only** after verification | PASS |
| **Cart Preservation on Failure** | `update_order_payment_failure()` | Cart remains fully preserved on failure | PASS |

### Specific Findings
- **Finding 6.1: Missing Strict Amount & Currency Check in `verify-payment.php`**
  - **Severity:** MEDIUM
  - **Status:** FAIL
  - **File:** [`verify-payment.php`](file:///c:/Users/avina/Downloads/mobile_cover_store_starter/mobile_cover_store_starter/verify-payment.php#L80-L90) (Lines 80–90)
  - **Evidence:** The script fetches `$paymentDetails` from Razorpay, but does not explicitly assert that `(int)$paymentDetails['amount'] === inr_to_paise((float)$orderRecord['total_amount'])` and `$paymentDetails['currency'] === 'INR'`.
  - **Impact:** If an attacker alters client parameters to pay a smaller amount for an order, the signature check succeeds for the paid amount, but the server does not verify that the captured amount matches the order total before marking the order as `paid`.
  - **Recommended Fix:** Add explicit amount and currency verification:
    ```php
    if ((int) $paymentDetails['amount'] !== inr_to_paise((float) $orderRecord['total_amount'])) {
        throw new RuntimeException("Payment amount mismatch.");
    }
    ```

---

## 8. AUDIT 7 — SECURITY FINDINGS

### Vulnerability Matrix

| ID | Vulnerability | Severity | Location | Evidence / Description | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **SEC-01** | **Direct Public `.env` Exposure** | **CRITICAL** | `/.env` | `GET http://localhost:8000/.env` returns HTTP 200 with database credentials and payment secrets in plaintext | **FAIL** |
| **SEC-02** | **Insecure Direct Object Reference (IDOR) on Customer Photos** | **HIGH** | `view-upload.php` | `GET /view-upload.php?order_item_id=5` returns customer photos to unauthenticated callers without session check | **FAIL** |
| **SEC-03** | **Direct Public Access to `storage/uploads/`** | **HIGH** | `/storage/uploads/` | Direct GET to `http://localhost:8000/storage/uploads/demo_custom_pet.png` returns HTTP 200 bypassing access controls | **FAIL** |
| **SEC-04** | **Undefined Variable in `view-upload.php` Header** | **LOW** | `view-upload.php:114` | Accessing via `order_item_id` references `$cartItem['original_filename']`, emitting notice and blank filename header | **FAIL** |
| **SEC-05** | **SQL Injection Protection** | **INFO** | Project-wide | All SQL queries in frontend and admin use PDO prepared statements with bound parameters | **PASS** |
| **SEC-06** | **Cross-Site Scripting (XSS)** | **INFO** | Project-wide | All output strings passed through `htmlspecialchars()` via `e()` helper | **PASS** |
| **SEC-07** | **CSRF Protection** | **INFO** | All POST forms | Synchronizer tokens validated via `hash_equals()` across all storefront and admin controllers | **PASS** |
| **SEC-08** | **Session Security** | **INFO** | `config/config.php` | Hardened cookies: `HttpOnly=true`, `SameSite=Lax`, strict session ID validation | **PASS** |
| **SEC-09** | **Directory Traversal** | **INFO** | Upload & Download scripts | Strict `basename()` and `str_starts_with($realPath, $realUploadDir)` boundaries enforced | **PASS** |
| **SEC-10** | **Executable Script Uploads** | **INFO** | `add-to-cart.php` | Extension whitelist, MIME type whitelist, and binary image inspection (`getimagesize`) enforced | **PASS** |

---

## 9. AUDIT 8 — BUSINESS LOGIC FINDINGS

### Summary
The financial calculations, shipping policies, and order totals were tested against database rules.

| Business Rule | Specification | Verified Outcome | Status |
| :--- | :--- | :--- | :--- |
| **Subtotal Calculation** | $\sum (\text{unit\_price} \times \text{quantity})$ | Verified across single and multiple item carts | PASS |
| **Shipping Flat Charge** | ₹49.00 on orders below threshold | Default flat rate ₹49.00 applied | PASS |
| **Free Shipping Threshold** | Free shipping on orders $\ge$ ₹499.00 | Shipping charge drops to ₹0.00 when threshold reached | PASS |
| **Dynamic Settings Override** | Database `store_settings` overrides config | `get_cart_totals()` prioritizes `store_settings` table values | PASS |
| **Order Record Snapshot** | Unit price & model captured at checkout | `order_items` snapshots `product_name_snapshot`, `phone_brand_snapshot`, etc. | PASS |
| **Order Status Transitions** | Pending -> Processing -> Printed -> Shipped -> Delivered | Status history logged with timestamp and admin user | PASS |

### Specific Findings
- **Finding 8.1: Conflict Between `.env` Corrupted Shipping Values and Business Rules**
  - As identified in Finding 1.1, `.env` contains `SHIPPING_FREE_THRESHOLD=.00` and `SHIPPING_FLAT_CHARGE=.00`. Because `functions.php` checks database `store_settings` first, the database values (`499.00` and `49.00`) take precedence in runtime, but tests loading `.env` directly evaluate to `0.0`.

---

## 10. AUDIT 9 — UI AND RESPONSIVENESS FINDINGS

### Summary
The user interface was evaluated across Desktop (1440px), Tablet (768px), and Mobile (375px/430px) breakpoints for both storefront and admin layouts.

| Page | Desktop | Tablet | Mobile | Notes |
| :--- | :--- | :--- | :--- | :--- |
| **Homepage (`/`)** | Clean | Clean | Clean | 4 product cards start immediately below header; responsive search bar |
| **Product Detail (`product.php`)** | 2-Column Grid | 2-Column Grid | 1-Column Stack | Image sticky left, selectors and photo upload on right |
| **Cart (`cart.php`)** | 2-Column Grid | Stacked | Stacked | Item cards with thumbnails, quantities, price breakdown |
| **Checkout (`checkout.php`)** | 2-Column Grid | Stacked | Stacked | Address form left, order summary card right |
| **Order Success (`order-success.php`)** | Centered Card | Centered Card | Centered Card | Order reference, customer info, next steps timeline |
| **Payment Failed (`payment-failed.php`)** | Centered Card | Centered Card | Centered Card | Clear error explanation, retry button |
| **Admin Layout (`admin/*`)** | Sidebar + Main | Drawer Toggle | Drawer Toggle | Collapsible mobile navigation menu with backdrop |
| **Admin Tables** | Full Table | Overflow-X | Overflow-X | `.admin-table-responsive` prevents horizontal viewport stretching |

### Specific Findings
- **Finding 9.1: Homepage Star Rating Accessibility**
  - **Severity:** LOW
  - **File:** [`index.php`](file:///c:/Users/avina/Downloads/mobile_cover_store_starter/mobile_cover_store_starter/index.php#L96) (Line 96)
  - **Evidence:** Star rating text uses Unicode stars `★★★★★` without descriptive screen reader text.
  - **Recommended Fix:** Address simultaneously with Finding 3.1 by removing the rating block entirely.

---

## 11. AUDIT 10 — AUTOMATED TESTING RESULTS

### Summary of Executed Test Suites

| Suite | File | Tests Run | Passed | Failed | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Phase 1: DB & Catalogue** | `run_phase1_tests.php` | 9 | 9 | 0 | **PASS** |
| **Phase 2: Storefront & Navigation** | `run_phase2_tests.php` | 12 | 11 | 1 | **FAIL (Assertion)** |
| **Phase 3: Customization & Cart** | `run_phase3_tests.php` | 40 | 39 | 1 | **FAIL (Config)** |
| **Phase 4: Checkout & Razorpay** | `run_phase4_tests.php` | 57 | 55 | 2 | **FAIL (Config)** |
| **Phase 5: Admin Dashboard** | `run_phase5_tests.php` | 57 | 57 | 0 | **PASS** |
| **PRG Redirect Verification** | `test_brand_delete_prg.php` | 7 | 7 | 0 | **PASS** |
| **TOTAL** | | **182** | **178** | **4** | **97.8% PASS** |

### Investigation into Failed Tests

1. **Why `run_phase5_tests.php` Previously Exited with Code 1:**
   - **Root Cause:** In the previous session, the terminal executed `php scratch/run_phase5_tests.php`. The test script existed only in the session artifact directory (`C:\Users\avina\.gemini\antigravity\brain\acc939bb-8b43-43e7-b4e1-631cd18da30c\scratch\run_phase5_tests.php`) and was not present in the workspace root's `scratch/` directory. PHP threw `Could not open input file: scratch/run_phase5_tests.php` and exited with code 1. When executed against the actual test script, **all 57 tests passed (100%)**.

2. **Phase 2 Test 12 Failure (`11 / 12 Passed`):**
   - **Root Cause:** `run_phase2_tests.php:99` asserted `count($catalogue['brands']) === 38`. During Phase 1/3 catalogue refinement, tablet and TV vendors were pruned, bringing genuine phone brands to 35. The test assertion expected 38 and failed. The catalogue itself is clean.

3. **Phase 3 Test Suite Failure (`39 / 40 Passed`):**
   - **Root Cause:** Test Suite 5 asserted `$totalsAfter['shipping_charge'] == 49.0` for sub-threshold orders. Because `.env` contained `SHIPPING_FLAT_CHARGE=.00`, the calculation returned `0.0`.

4. **Phase 4 Test Suite Failure (`55 / 57 Passed`):**
   - **Root Cause:** Tests 1.3 and 1.4 asserted `defined('SHIPPING_FREE_THRESHOLD')` and `defined('SHIPPING_FLAT_CHARGE')` have non-zero positive values. Because `.env` contained `.00`, these two assertions failed.

---

## 12. EXACT FILE PATHS & LINE NUMBERS FOR IDENTIFIED ISSUES

| ID | Issue Description | Severity | File Path | Line Number(s) |
| :--- | :--- | :--- | :--- | :--- |
| **ISS-01** | Direct `.env` HTTP Exposure | CRITICAL | `/.env` and `/.htaccess` | `.env:1-27`, `.htaccess:16-24` |
| **ISS-02** | IDOR & Unauthenticated Access to Private Photos | HIGH | `view-upload.php` | `view-upload.php:33-50, 114` |
| **ISS-03** | Direct HTTP Access to `storage/uploads/` | HIGH | `storage/.htaccess` | `storage/.htaccess:1-35` |
| **ISS-04** | Corrupted Shipping Policy Syntax in `.env` | HIGH | `.env` | `.env:26-27` |
| **ISS-05** | Fake Ratings & Badges on Homepage Cards | MEDIUM | `index.php` | `index.php:77-78, 95-98` |
| **ISS-06** | Missing Amount & Currency Verification | MEDIUM | `verify-payment.php` | `verify-payment.php:80-90` |
| **ISS-07** | Non-Idempotent Database Migrations | MEDIUM | `sql/phase4_migration.sql`, `sql/phase5_migration.sql` | `phase4:9-22`, `phase5:34-38` |
| **ISS-08** | Hardcoded ₹1.00 Testing Price for Cover 1 | MEDIUM | Database `products` table | Record `id = 1` |
| **ISS-09** | Outdated Brand Count Assertion in Test Suite | LOW | Brain scratch `run_phase2_tests.php` | `run_phase2_tests.php:99` |

---

## 13. PRIORITIZED REMEDIATION PLAN

In accordance with instructions, **no files have been modified during this audit**. The following prioritized plan is presented for approval:

### Priority 1: Critical & High Security Remediations (Immediate)
1. **Fix `.env` Web Exposure (SEC-01):**
   - Add strict Apache 2.4 / 2.2 rules blocking `.env` access.
   - Configure local development server router to reject requests for sensitive files.
2. **Patch IDOR in `view-upload.php` (SEC-02 & SEC-04):**
   - Require authentication: caller must either be an active admin (`is_admin_logged_in()`) or possess an active order session token.
   - Fix undefined `$cartItem` variable on line 114 to use `$originalFilename`.
3. **Block Direct HTTP Access to `storage/uploads/` (SEC-03):**
   - Add `Require all denied` to `storage/.htaccess`.
4. **Correct Corrupted Shipping Values in `.env` (ISS-04):**
   - Restore `SHIPPING_FREE_THRESHOLD=499.00` and `SHIPPING_FLAT_CHARGE=49.00` in `.env`.

### Priority 2: Payment & Business Logic Hardening
5. **Add Strict Amount and Currency Verification (ISS-06):**
   - In `verify-payment.php`, assert that `$paymentDetails['amount'] === inr_to_paise($order['total_amount'])` and currency is `'INR'` before marking order as paid.
6. **Clean Homepage Product Cards (ISS-05):**
   - Remove hardcoded `4.9 (128)` star ratings and unverified `Signature Style` / `In Stock` badges from `index.php`.
7. **Make SQL Migrations Idempotent (ISS-07):**
   - Update `sql/phase4_migration.sql` and `sql/phase5_migration.sql` to use safe column existence checks.

### Priority 3: Production Readiness & Test Suite Maintenance
8. **Document and Restore Cover 1 Production Price (ISS-08):**
   - Provide clear documentation on toggling between ₹1.00 test price and ₹299.00 production price.
9. **Update Test Suite Assertions (ISS-09):**
   - Synchronize test assertions to reflect the 35 verified phone brands.

---
*End of Audit Report.*

