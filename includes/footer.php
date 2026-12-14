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
  <!-- Global Footer -->
  <footer class="site-footer">
    <div class="site-container">
      <div class="footer-compact-row">
        
        <!-- Brand & One-line Description -->
        <div class="footer-brand-wrap">
          <a class="brand-logo footer-logo" href="index.php" aria-label="PRINTCASY Home">
            <img 
              src="assets/images/PrintCasy%20Logo.png" 
              alt="PRINTCASY - Your Style Your Case" 
              class="footer-logo-img"
              style="height: 48px; width: auto; max-width: 200px; object-fit: contain; display: block; margin-bottom: 0.75rem;"
            >
          </a>
          <p class="footer-desc">
            Custom mobile back covers crafted for 30+ smartphone brands with 100% precision fit and vibrant Japanese UV inks.
          </p>
        </div>

        <!-- Quick Links -->
        <div class="footer-links-wrap">
          <span class="footer-label">Quick Links</span>
          <nav class="footer-nav" aria-label="Quick links">
            <a href="index.php">Home</a>
            <a href="brands.php?flow=custom">Phone Brands</a>
            <a href="customize.php">Customize Case</a>
            <a href="track-order.php">Track Order</a>
            <a href="cart.php">Cart</a>
          </nav>
        </div>

        <!-- Accepted Payments -->
        <div class="footer-payments-wrap">
          <span class="footer-label">Accepted Payments</span>
          <div class="payment-icons">
            <span class="pay-pill">Razorpay</span>
            <span class="pay-pill">UPI</span>
            <span class="pay-pill">Cards</span>
          </div>
        </div>

      </div>

      <!-- Footer Bottom Bar -->
      <div class="footer-bottom">
        <p class="footer-copyright">© <span id="year"><?= date('Y') ?></span> PRINTCASY<span class="footer-rights">. All rights reserved.</span></p>
        
        <span class="footer-mobile-sep" aria-hidden="true">•</span>

        <div class="footer-legal">
          <span>Privacy Policy</span>
          <span class="footer-dot">•</span>
          <span>Terms of Service</span>
        </div>

        <div class="footer-credit">
          <?php if (!empty($developerUrl)): ?>
            <span>Developed by <a href="<?= htmlspecialchars($developerUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="dev-link">Yuva Firm Technologies</a></span>
          <?php else: ?>
            <span>Developed by <strong class="dev-name">Yuva Firm Technologies</strong></span>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </footer>

  <?php if (!$hideMobileBottomNav): ?>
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

  <!-- Reusable Animated Phone-Case Customization Loader Component -->
  <?php require __DIR__ . '/loading-overlay.php'; ?>

  <!-- JavaScript Files -->
  <script src="assets/js/loader.js"></script>
  <script src="assets/js/phone-selector.js"></script>
  <script src="assets/js/app.js"></script>
</body>
</html>
