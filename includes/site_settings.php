<?php
/**
 * PRINTCASY - Centralized Site Settings, Feature Controls & Audit Logger
 *
 * Loads configuration from `store_settings` with safe defaults,
 * enforces feature toggles server-side, and logs admin audit events.
 */

declare(strict_types=1);

/**
 * Default feature toggles and admin-controlled configuration keys.
 *
 * @return array<string, string>
 */
function get_default_site_settings(): array {
    return [
        // Feature Controls (1 = enabled, 0 = disabled)
        'maintenance_mode'           => '0',
        'maintenance_message'        => 'We are currently performing scheduled maintenance. Please check back shortly.',
        'feature_homepage_search'    => '1',
        'feature_customize_now'      => '1',
        'feature_brand_selection'    => '1',
        'feature_model_selection'    => '1',
        'feature_cover_selection'    => '1',
        'feature_product_search'     => '1',
        'feature_photo_upload'       => '1',
        'feature_photo_preview'      => '1',
        'feature_cart'               => '1',
        'feature_checkout'           => '1',
        'feature_registration'       => '1',
        'feature_login'              => '1',
        'feature_coupons'            => '1',
        'feature_reviews'            => '0',
        'feature_featured_products'  => '0',
        'feature_promo_banner'       => '1',
        'feature_whatsapp_float'     => '1',
        'feature_whatsapp_mobile'    => '1',
        'feature_whatsapp_desktop'   => '1',
        'feature_instagram_link'     => '1',
        'feature_footer_policies'    => '1',
        'feature_mobile_bottom_nav'  => '1',
        'cover_listing_layout'       => 'horizontal',

        // Website Content & Branding
        'store_name'                 => 'PRINTCASY',
        'store_tagline'              => 'YOUR STYLE YOUR CASE',
        'hero_kicker'                => 'PRINTCASY • YOUR STYLE YOUR CASE',
        'hero_title'                 => 'YOUR PHOTO. YOUR STYLE. YOUR CASE.',
        'hero_subtitle'              => 'Turn your favourite photo into a precision-fit, personalised phone case for 24+ smartphone brands.',
        'hero_cta_text'              => 'CUSTOMIZE NOW',
        'hero_cta_link'              => 'brands.php?flow=custom',
        'footer_copyright'           => '© 2026 PRINTCASY',
        'whatsapp_number'            => '919949004937',
        'whatsapp_default_message'   => 'Hi PRINTCASY, I need help with mobile cover customization and my order.',
        'instagram_url'              => 'https://instagram.com/nandumobiles1',

        // Payment Options & Split Controls
        'razorpay_enabled'           => '1',
        'payment_full_online_enabled'=> '1',
        'payment_cod_enabled'        => '0',
        'payment_partial_cod_enabled'=> '1',
        'partial_cod_advance_pct'    => '25',
        'partial_cod_balance_pct'    => '75',
        'partial_cod_min_advance'    => '0.00',

        // Checkout Field & Flow Controls
        'checkout_guest_enabled'     => '1',
        'checkout_email_required'    => '0',
        'checkout_landmark_required' => '0',
        'checkout_pin_lookup_enabled'=> '1',
        'checkout_notes_enabled'     => '0',
        'checkout_consent_text'      => 'By placing your order, you agree to our Terms & Conditions, Privacy Policy, Shipping Policy, and Cancellation & Refund Policy.',

        // Shipping & Courier Controls
        'shipping_manual_enabled'    => '1',
        'shipping_shiprocket_enabled'=> '0',
        'shipping_delhivery_enabled' => '0',
        'shipping_pickup_pincode'    => '',
        'shipping_package_weight'    => '0.20',
        'shipping_package_dims'      => '18x10x2',
        'shipping_cod_fee'           => '0.00',

        // Notifications
        'notify_email_enabled'       => '0',
        'notify_sms_enabled'         => '0',
        'notify_whatsapp_api_enabled'=> '0',
        'sms_provider'               => 'none',
        'sms_sender_id'              => '',
    ];
}

/**
 * Load all store_settings merged with defaults (cached per request).
 *
 * @param bool $refresh
 * @return array<string, string>
 */
function get_all_site_settings(bool $refresh = false): array {
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $settings = get_default_site_settings();
    try {
        $pdo = getDB();
        $rows = $pdo->query("SELECT `setting_key`, `setting_value` FROM `store_settings`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $k = (string) $r['setting_key'];
            $v = (string) ($r['setting_value'] ?? '');
            if ($v !== '' || !isset($settings[$k])) {
                $settings[$k] = $v;
            } elseif (isset($settings[$k]) && $v === '0') {
                $settings[$k] = '0';
            }
        }
    } catch (Throwable $e) {
        error_log("get_all_site_settings error: " . $e->getMessage());
    }
    $cache = $settings;
    return $cache;
}

/**
 * Check if a boolean feature toggle is enabled.
 */
function is_feature_enabled(string $key, bool $default = true): bool {
    $all = get_all_site_settings();
    if (!array_key_exists($key, $all)) {
        return $default;
    }
    return in_array(strtolower(trim((string) $all[$key])), ['1', 'true', 'yes', 'on'], true);
}

/**
 * Get a single setting with fallback to defaults.
 */
function site_setting(string $key, string $default = ''): string {
    $all = get_all_site_settings();
    return array_key_exists($key, $all) ? (string) $all[$key] : $default;
}

/**
 * Enforce maintenance mode on customer-facing pages (never blocks /admin/).
 */
function enforce_maintenance_mode(): void {
    if (php_sapi_name() === 'cli') {
        return;
    }
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (str_contains($script, '/admin/')) {
        return;
    }
    if (!empty($_SESSION['admin_logged_in'])) {
        return;
    }
    if (is_feature_enabled('maintenance_mode', false)) {
        http_response_code(503);
        $msg = site_setting('maintenance_message', 'We are currently performing scheduled maintenance. Please check back shortly.');
        ?>
        <!doctype html>
        <html lang="en">
        <head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width, initial-scale=1">
          <title>Maintenance — PRINTCASY</title>
          <style>
            body { font-family: Inter, system-ui, sans-serif; background: #F5F7FA; color: #222222; margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; }
            .box { background: #FFFFFF; border: 1px solid #E5E7EB; border-radius: 12px; max-width: 480px; width: 100%; padding: 2rem; text-align: center; box-shadow: 0 4px 16px rgba(11,31,58,0.06); }
            h1 { color: #0B1F3A; font-size: 1.4rem; margin: 0 0 0.75rem; }
            p { color: #6B7280; line-height: 1.6; margin: 0; }
          </style>
        </head>
        <body>
          <div class="box">
            <h1>PRINTCASY is Under Maintenance</h1>
            <p><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></p>
          </div>
        </body>
        </html>
        <?php
        exit;
    }
}

/**
 * Enforce a feature toggle server-side. Renders a friendly 503/403 notice when disabled.
 */
function enforce_feature_enabled(string $featureKey, string $disabledMessage = 'This feature is currently disabled by the store administrator.'): void {
    if (is_feature_enabled($featureKey, true)) {
        return;
    }
    http_response_code(403);
    $isJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
    if ($isJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => $disabledMessage]);
        exit;
    }
    $pageTitle = 'Feature Unavailable | PRINTCASY';
    include ROOT_PATH . '/includes/header.php';
    echo '<main class="site-main"><div class="site-container" style="padding: 3rem 1rem; text-align: center;"><div style="background: #fff; border: 1px solid #E5E7EB; border-radius: 12px; padding: 2rem; max-width: 520px; margin: 0 auto;"><h1 style="color: #0B1F3A; font-size: 1.35rem; margin-top: 0;">Feature Temporarily Unavailable</h1><p style="color: #6B7280;">' . htmlspecialchars($disabledMessage, ENT_QUOTES, 'UTF-8') . '</p><a href="index.php" class="primary-btn" style="margin-top: 1rem; display: inline-flex;">Return Home</a></div></div></main>';
    include ROOT_PATH . '/includes/footer.php';
    exit;
}

/**
 * Record an admin action in `admin_audit_logs`.
 */
function log_admin_audit(string $action, ?string $entityType = null, ?string $entityId = null, ?string $details = null): void {
    try {
        $pdo = getDB();
        $adminId = !empty($_SESSION['admin_user_id']) ? (int) $_SESSION['admin_user_id'] : null;
        $adminUsername = (string) ($_SESSION['admin_username'] ?? 'admin');
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $stmt = $pdo->prepare("
            INSERT INTO `admin_audit_logs` (`admin_id`, `admin_username`, `action`, `entity_type`, `entity_id`, `details`, `ip_address`)
            VALUES (:aid, :auser, :act, :etype, :eid, :det, :ip)
        ");
        $stmt->execute([
            ':aid'   => $adminId,
            ':auser' => $adminUsername,
            ':act'   => $action,
            ':etype' => $entityType,
            ':eid'   => $entityId,
            ':det'   => $details,
            ':ip'    => $ip,
        ]);
    } catch (Throwable $e) {
        error_log("log_admin_audit error: " . $e->getMessage());
    }
}
