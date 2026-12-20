<?php
/**
 * PRINTCASY - Mobile Cover Store
 * Compact, Premium & Minimal Global Footer Component
 */

$developerUrl = defined('DEVELOPER_URL') ? (string) DEVELOPER_URL : (function_exists('env') ? (string) env('DEVELOPER_URL', '') : '');
$currentScript = basename($_SERVER['PHP_SELF'] ?? '');
$isHome = ($currentScript === 'index.php' && empty($_GET['slug']));
$isCart = ($currentScript === 'cart.php' || $currentScript === 'checkout.php');
$isTrack = ($currentScript === 'track-order.php');
$hideMobileBottomNav = in_array($currentScript, ['customize.php', 'cart.php', 'checkout.php'], true);
$bottomCartCount = function_exists('get_cart_count') ? get_cart_count() : 0;
?>
  <!-- Global Compact Footer -->
  <footer class="site-footer">
    <div class="site-container">
      <div class="footer-compact-inner">
        <a class="brand-logo footer-logo" href="index.php" aria-label="PRINTCASY Home">
          <span class="footer-logo-badge">
            <img 
              src="assets/images/PrintCasy%20Logo.png" 
              alt="PRINTCASY - Your Style Your Case" 
              class="footer-logo-img"
            >
          </span>
        </a>

        <?php
          $waNum = preg_replace('/\D/', '', site_setting('whatsapp_number', '919949004937')) ?: '919949004937';
          $waMsg = rawurlencode(site_setting('whatsapp_default_message', 'Hi PRINTCASY, I need help with mobile cover customization and my order.'));
          $waHref = "https://wa.me/{$waNum}?text={$waMsg}";
          $igUrl = site_setting('instagram_url', 'https://instagram.com/nandumobiles1');
          $footerCopyright = site_setting('footer_copyright', '© ' . date('Y') . ' PRINTCASY');
        ?>
        <div class="footer-social-links">
          <?php if (is_feature_enabled('feature_instagram_link', true)): ?>
          <a 
            href="<?= e($igUrl) ?>" 
            target="_blank" 
            rel="noopener noreferrer" 
            class="footer-social-link"
            aria-label="Follow PRINTCASY on Instagram"
          >
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect>
              <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path>
              <line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line>
            </svg>
            <span>Follow Us</span>
          </a>
          <?php endif; ?>

          <a 
            href="<?= e($waHref) ?>" 
            target="_blank" 
            rel="noopener noreferrer" 
            class="footer-social-link"
            aria-label="Contact PRINTCASY on WhatsApp"
          >
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>
            </svg>
            <span>Contact Us</span>
          </a>
        </div>

        <?php
          if (!function_exists('get_policy_definitions') && file_exists(__DIR__ . '/policies.php')) {
              require_once __DIR__ . '/policies.php';
          }
          $footerPolicies = (is_feature_enabled('feature_footer_policies', true) && function_exists('get_policy_definitions')) ? get_policy_definitions() : [];
        ?>
        <?php if (!empty($footerPolicies)): ?>
          <div class="footer-policies-section" aria-label="Policies and Information">
            <span class="footer-policies-title">Policies &amp; Information</span>
            <nav class="footer-policies-links" aria-label="Store policies">
              <?php foreach ($footerPolicies as $fp): ?>
                <a href="<?= e($fp['file']) ?>"><?= e($fp['short_title']) ?></a>
              <?php endforeach; ?>
            </nav>
          </div>
        <?php endif; ?>

        <p class="footer-copyright"><?= e($footerCopyright) ?></p>
      </div>
    </div>
  </footer>

  <?php if (!$hideMobileBottomNav && is_feature_enabled('feature_mobile_bottom_nav', true)): ?>
  <!-- Mobile Bottom Navigation Bar (Visible on mobile viewports < 768px) -->
  <nav class="mobile-bottom-nav" id="mobileBottomNav" aria-label="Mobile Quick Navigation">
    <div class="mobile-bottom-nav-inner">
      <!-- 1. Home -->
      <a href="index.php" class="bottom-nav-item <?= $isHome ? 'active' : '' ?>">
        <span class="bottom-nav-icon">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
            <polyline points="9 22 9 12 15 12 15 22"></polyline>
          </svg>
        </span>
        <span class="bottom-nav-label">Home</span>
      </a>

      <!-- 2. Select Brand -->
      <a href="brands.php?flow=custom" class="bottom-nav-item <?= (in_array($currentScript, ['brands.php', 'models.php'], true)) ? 'active' : '' ?>">
        <span class="bottom-nav-icon">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="5" y="2" width="14" height="20" rx="3" ry="3"></rect>
            <line x1="12" y1="18" x2="12.01" y2="18"></line>
          </svg>
        </span>
        <span class="bottom-nav-label">Brands</span>
      </a>

      <!-- 3. Customize Back Cover -->
      <a href="customize.php" class="bottom-nav-item <?= $currentScript === 'customize.php' ? 'active' : '' ?>">
        <span class="bottom-nav-icon">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 19l7-7 3 3-7 7-3-3z"></path>
            <path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"></path>
            <path d="M2 2l7.586 7.586"></path>
            <circle cx="11" cy="11" r="2"></circle>
          </svg>
        </span>
        <span class="bottom-nav-label">Customize</span>
      </a>

      <!-- 4. Cart with Badge -->
      <a href="cart.php" class="bottom-nav-item <?= $isCart ? 'active' : '' ?>">
        <div class="bottom-nav-icon bottom-nav-cart-icon">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
            <line x1="3" y1="6" x2="21" y2="6"></line>
            <path d="M16 10a4 4 0 0 1-8 0"></path>
          </svg>
          <span class="bottom-cart-badge <?= $bottomCartCount > 0 ? 'has-items' : '' ?>" id="bottomNavCartBadge"><?= $bottomCartCount ?></span>
        </div>
        <span class="bottom-nav-label">Cart</span>
      </a>
    </div>
  </nav>
  <?php endif; ?>

  <!-- Toast Notification Container -->
  <div class="toast" id="toast" role="status" aria-live="polite"></div>

  <?php if (is_feature_enabled('feature_whatsapp_float', true)): ?>
  <!-- Floating WhatsApp Contact Button -->
  <a
    href="<?= e($waHref) ?>"
    target="_blank"
    rel="noopener noreferrer"
    class="pc-whatsapp-float <?= $hideMobileBottomNav ? 'no-bottom-nav' : '' ?> <?= !is_feature_enabled('feature_whatsapp_mobile', true) ? 'hide-wa-mobile' : '' ?> <?= !is_feature_enabled('feature_whatsapp_desktop', true) ? 'hide-wa-desktop' : '' ?>"
    aria-label="Chat with us on WhatsApp"
    title="Chat with us on WhatsApp"
  >
    <svg viewBox="0 0 32 32" width="26" height="26" fill="currentColor" aria-hidden="true">
      <path d="M19.11 17.21c-.27-.14-1.6-.79-1.85-.88-.25-.09-.43-.14-.61.14-.18.27-.7.88-.86 1.06-.16.18-.32.2-.59.07-.27-.14-1.15-.42-2.19-1.35-.81-.72-1.36-1.61-1.52-1.88-.16-.27-.02-.42.12-.55.12-.12.27-.32.41-.48.14-.16.18-.27.27-.45.09-.18.05-.34-.02-.48-.07-.14-.61-1.47-.84-2.01-.22-.53-.45-.46-.61-.47h-.52c-.18 0-.48.07-.73.34-.25.27-.95.93-.95 2.27s.98 2.63 1.11 2.81c.14.18 1.92 2.93 4.65 4.11.65.28 1.16.45 1.55.57.65.21 1.24.18 1.71.11.52-.08 1.6-.65 1.82-1.28.23-.63.23-1.17.16-1.28-.07-.11-.25-.18-.52-.32zM16.02 3C8.84 3 3 8.84 3 16.02c0 2.29.6 4.52 1.74 6.49L3 29l6.66-1.74a12.96 12.96 0 0 0 6.36 1.66h.01c7.17 0 13.01-5.84 13.01-13.02C29.04 8.84 23.2 3 16.02 3zm0 23.72h-.01a10.7 10.7 0 0 1-5.45-1.49l-.39-.23-3.95 1.03 1.05-3.85-.25-.4a10.67 10.67 0 0 1-1.64-5.74c0-5.91 4.81-10.72 10.73-10.72 2.86 0 5.55 1.12 7.57 3.14a10.65 10.65 0 0 1 3.14 7.58c0 5.91-4.81 10.68-10.8 10.68z"/>
    </svg>
  </a>
  <?php endif; ?>

  <!-- Reusable Animated Phone-Case Customization Loader Component -->
  <?php require __DIR__ . '/loading-overlay.php'; ?>

  <!-- JavaScript Files -->
  <script src="assets/js/loader.js"></script>
  <script src="assets/js/phone-selector.js"></script>
  <script src="assets/js/app.js"></script>
</body>
</html>
