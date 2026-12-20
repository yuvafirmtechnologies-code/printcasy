<?php
/**
 * PRINTCASY - Premium E-commerce Storefront
 * Global Header Component
 */
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}
if (function_exists('enforce_maintenance_mode')) {
    enforce_maintenance_mode();
}
$pageTitle = $pageTitle ?? 'PRINTCASY — Custom Mobile Back Covers & Phone Cases';
$pageDescription = $pageDescription ?? 'Custom printed mobile back covers crafted for precision fit, daily protection, and personalized style for 30+ smartphone brands.';
$searchQuery = trim($_GET['q'] ?? '');
$headerCartCount = function_exists('get_cart_count') ? get_cart_count() : 0;
$isCustomerLoggedIn = !empty($_SESSION['customer_id']);
$headerCustomerName = $_SESSION['customer_name'] ?? '';

// Resolve relative base URL for assets and links across nested paths
$appRoot = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__);
$scriptFilename = $_SERVER['SCRIPT_FILENAME'] ?? '';
$scriptDir = $scriptFilename !== '' ? dirname($scriptFilename) : '';
$basePrefix = '';
if ($scriptDir !== '') {
    $normRoot = str_replace('\\', '/', realpath($appRoot) ?: $appRoot);
    $normScript = str_replace('\\', '/', realpath($scriptDir) ?: $scriptDir);
    if (str_starts_with($normScript, $normRoot)) {
        $rel = trim(substr($normScript, strlen($normRoot)), '/');
        if ($rel !== '') {
            $depth = substr_count($rel, '/') + 1;
            $basePrefix = str_repeat('../', $depth);
        }
    }
}
$homeUrl = $basePrefix . 'index.php';
$headerLogoUrl = $basePrefix . 'assets/images/PrintCasy%20Logo.png';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0066CC">
  <meta name="description" content="<?= e($pageDescription) ?>">
  <?php if (function_exists('csrf_token')): ?>
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <?php endif; ?>
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/phone-selector.css">
  <link rel="stylesheet" href="assets/css/loader.css">
  <?php if (basename($_SERVER['PHP_SELF'] ?? '') === 'covers.php' || basename($_SERVER['SCRIPT_NAME'] ?? '') === 'covers.php' || !empty($loadCoversCss)): ?>
  <link rel="stylesheet" href="assets/css/covers.css">
  <?php endif; ?>
</head>
<body>

  <?php $currentPageScript = basename($_SERVER['PHP_SELF'] ?? ''); ?>
  <?php if (!in_array($currentPageScript, ['brands.php', 'models.php', 'covers.php', 'customize.php'], true)): ?>
  <!-- Top Announcement Bar -->
  <aside class="announcement-bar" aria-label="Store announcement">
    <div class="announcement-content">
      <span class="announcement-text-desktop">✨ <strong>Welcome to PrintCasy:</strong> Custom mobile back covers personalized with your photos • 100% Precision Fit Guaranteed</span>
      <span class="announcement-text-mobile">✨ <strong>PrintCasy</strong> — Your Style, Your Case!</span>
    </div>
  </aside>
  <?php endif; ?>

  <!-- Main Navigation Header -->
  <header class="main-header" id="mainHeader">
    <div class="header-container">
      
      <!-- Logo / Brand -->
      <a class="brand-logo" href="<?= function_exists('e') ? e($homeUrl) : htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>" aria-label="PRINTCASY Home">
        <img 
          src="<?= function_exists('e') ? e($headerLogoUrl) : htmlspecialchars($headerLogoUrl, ENT_QUOTES, 'UTF-8') ?>" 
          alt="PRINTCASY - Your Style Your Case" 
          class="header-logo-img"
        >
      </a>

      <!-- Desktop & Tablet Search Bar with Live Suggestions -->
      <?php if ($currentPageScript !== 'customize.php' && is_feature_enabled('feature_homepage_search', true)): ?>
      <div class="header-search">
        <form action="index.php" method="GET" class="search-form" role="search" id="headerSearchForm">
          <label for="headerSearchInput" class="sr-only">Search phone brand or model</label>
          <div class="search-input-wrap">
            <svg class="search-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="11" cy="11" r="8"></circle>
              <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <input 
              type="search" 
              name="q" 
              id="headerSearchInput" 
              placeholder="Search phone brand or model (e.g. iPhone 16, S24, OnePlus)..." 
              value="<?= e($searchQuery) ?>" 
              autocomplete="off"
            >
            <button type="button" id="headerClearBtn" class="clear-search-btn" style="display: <?= $searchQuery !== '' ? 'block' : 'none' ?>;" title="Clear search" aria-label="Clear search">✕</button>
          </div>
          <button type="submit" class="search-submit-btn" aria-label="Submit search">
            Search
          </button>
        </form>

        <!-- Live Header Search Suggestions Dropdown -->
        <div class="search-dropdown-results" id="headerSearchResults" style="display: none;"></div>
      </div>
      <?php endif; ?>

      <!-- Navigation Links & Actions -->
      <nav class="header-nav" aria-label="Main navigation">
        <a href="<?= $basePrefix ?>index.php" class="nav-link <?= (empty($_GET['slug']) && basename($_SERVER['PHP_SELF']) === 'index.php') ? 'active' : '' ?>">Home</a>
        <?php if (is_feature_enabled('feature_customize_now', true)): ?>
          <a href="<?= $basePrefix ?>customize.php" class="nav-link <?= in_array(basename($_SERVER['PHP_SELF']), ['customize.php', 'brands.php', 'models.php'], true) ? 'active' : '' ?>">Customize Case</a>
        <?php endif; ?>
        <a href="<?= $basePrefix ?>track-order.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'track-order.php' ? 'active' : '' ?>">Track Order</a>
        <?php if (is_feature_enabled('feature_login', true)): ?>
          <?php if ($isCustomerLoggedIn): ?>
            <a href="<?= $basePrefix ?>my-orders.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'my-orders.php' ? 'active' : '' ?>">My Orders</a>
          <?php else: ?>
            <a href="<?= $basePrefix ?>login.php" class="nav-link <?= (basename($_SERVER['PHP_SELF']) === 'login.php' || basename($_SERVER['PHP_SELF']) === 'register.php') ? 'active' : '' ?>">Sign In</a>
          <?php endif; ?>
        <?php endif; ?>
      </nav>

      <!-- Cart Icon & Link -->
      <div class="header-actions">
        <?php if ($isCustomerLoggedIn && is_feature_enabled('feature_login', true)): ?>
          <a href="<?= $basePrefix ?>my-orders.php" class="account-header-btn" title="Account: <?= e($headerCustomerName) ?>" aria-label="My Account">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
              <circle cx="12" cy="7" r="4"></circle>
            </svg>
          </a>
        <?php endif; ?>

        <?php if (is_feature_enabled('feature_cart', true)): ?>
        <a href="<?= $basePrefix ?>cart.php" class="cart-btn <?= basename($_SERVER['PHP_SELF']) === 'cart.php' ? 'active' : '' ?>" id="cartHeaderBtn" aria-label="Shopping Cart (<?= $headerCartCount ?> items)" title="View your shopping cart">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
            <line x1="3" y1="6" x2="21" y2="6"></line>
            <path d="M16 10a4 4 0 0 1-8 0"></path>
          </svg>
          <span class="cart-badge <?= $headerCartCount > 0 ? 'has-items' : '' ?>" id="headerCartBadge" aria-hidden="true"><?= $headerCartCount ?></span>
          <span class="cart-text">Cart</span>
        </a>
        <?php endif; ?>

        <!-- Mobile Hamburger Toggle Button -->
        <button class="mobile-toggle-btn" id="mobileMenuToggle" type="button" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="mobileNavDrawer">
          <span class="hamburger-bar"></span>
          <span class="hamburger-bar"></span>
          <span class="hamburger-bar"></span>
        </button>
      </div>

    </div>

    <?php if (!in_array($currentPageScript, ['brands.php', 'models.php', 'covers.php', 'customize.php'], true) && is_feature_enabled('feature_homepage_search', true)): ?>
    <!-- Mobile Search Bar -->
    <div class="mobile-search-bar">
      <form action="<?= $basePrefix ?>index.php" method="GET" class="mobile-search-form" role="search" id="mobileSearchForm">
        <svg class="search-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="11" cy="11" r="8"></circle>
          <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
        </svg>
        <input 
          type="search" 
          name="q" 
          id="mobileSearchInput"
          placeholder="Search phone brand or model..." 
          value="<?= e($searchQuery) ?>"
          autocomplete="off"
        >
        <button type="submit" class="mobile-search-submit">Search</button>
      </form>
      <!-- Mobile Search Results Container -->
      <div class="search-dropdown-results mobile-search-dropdown" id="mobileSearchResults" style="display: none;"></div>
    </div>
    <?php endif; ?>

    <!-- Mobile Navigation Drawer -->
    <div class="mobile-drawer" id="mobileNavDrawer" hidden>
      <div class="mobile-drawer-inner">
        <nav class="mobile-nav-links" aria-label="Mobile Navigation">
          <a href="<?= $basePrefix ?>index.php" class="mobile-nav-link <?= (empty($_GET['slug']) && basename($_SERVER['PHP_SELF']) === 'index.php') ? 'active' : '' ?>">
            <span>🏠 Home</span>
            <span class="arrow">›</span>
          </a>
          <a href="<?= $basePrefix ?>brands.php?flow=custom" class="mobile-nav-link <?= in_array(basename($_SERVER['PHP_SELF']), ['brands.php', 'models.php'], true) ? 'active' : '' ?>">
            <span>📱 Select Phone Brand</span>
            <span class="arrow">›</span>
          </a>
          <a href="<?= $basePrefix ?>customize.php" class="mobile-nav-link <?= basename($_SERVER['PHP_SELF']) === 'customize.php' ? 'active' : '' ?>">
            <span>✨ Customize with Your Photo</span>
            <span class="arrow">›</span>
          </a>
          <a href="<?= $basePrefix ?>track-order.php" class="mobile-nav-link <?= basename($_SERVER['PHP_SELF']) === 'track-order.php' ? 'active' : '' ?>">
            <span>📦 Track Order</span>
            <span class="arrow">›</span>
          </a>
          <a href="<?= $basePrefix ?>cart.php" class="mobile-nav-link <?= basename($_SERVER['PHP_SELF']) === 'cart.php' ? 'active' : '' ?>">
            <span>🛒 Shopping Cart (<?= $headerCartCount ?>)</span>
            <span class="arrow">›</span>
          </a>
          <?php if ($isCustomerLoggedIn): ?>
            <a href="<?= $basePrefix ?>my-orders.php" class="mobile-nav-link <?= basename($_SERVER['PHP_SELF']) === 'my-orders.php' ? 'active' : '' ?>">
              <span>👤 My Account & Orders (<?= e($headerCustomerName) ?>)</span>
              <span class="arrow">›</span>
            </a>
            <a href="<?= $basePrefix ?>logout.php" class="mobile-nav-link" style="color: #ef4444;">
              <span>🚪 Sign Out</span>
              <span class="arrow">›</span>
            </a>
          <?php else: ?>
            <a href="<?= $basePrefix ?>login.php" class="mobile-nav-link">
              <span>🔐 Sign In / Register</span>
              <span class="arrow">›</span>
            </a>
          <?php endif; ?>
        </nav>
        <div class="mobile-drawer-footer">
          <p class="drawer-note">Need assistance with your phone model? Contact PRINTCASY support before ordering.</p>
        </div>
      </div>
    </div>
  </header>
