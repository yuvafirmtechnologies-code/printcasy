/**
 * PRINTCASY - Premium Animated Phone-Case Customization Loader Controller
 *
 * Lightweight, accessible, and reliable page & transition loader.
 * Features:
 * - Genuine navigation & async state management (no artificial delays)
 * - Safe navigation interception with Back/Forward cache (bfcache) support
 * - Reduced-motion compliance
 * - Auto-dismiss safety timeout & escape-key failsafe to never block interactions
 */

(function () {
  'use strict';

  let loaderEl = null;
  let messageEl = null;
  let activeSafetyTimer = null;
  let isLoaderVisible = false;

  const DEFAULT_MESSAGE = 'Getting your style ready...';
  const SAFETY_TIMEOUT_MS = 12000; // 12s safety timeout in case navigation is interrupted

  /**
   * Initialize DOM references
   */
  function initLoaderElements() {
    if (!loaderEl) {
      loaderEl = document.getElementById('printcasyLoader');
    }
    if (!messageEl && loaderEl) {
      messageEl = document.getElementById('printcasyLoaderMessage');
    }
    return Boolean(loaderEl);
  }

  /**
   * Public Loader API
   */
  const PrintcasyLoader = {
    /**
     * Show the animated customization loader
     * @param {Object} options
     * @param {string} [options.text] Custom loading text
     * @param {number} [options.timeout] Failsafe timeout in ms
     */
    show: function (options) {
      if (!initLoaderElements()) return;

      const opts = options || {};
      const text = opts.text || DEFAULT_MESSAGE;
      const timeout = typeof opts.timeout === 'number' ? opts.timeout : SAFETY_TIMEOUT_MS;

      // Update message
      if (messageEl) {
        messageEl.textContent = text;
      }

      // Display container
      loaderEl.style.display = 'flex';
      // Force reflow for smooth transition
      void loaderEl.offsetHeight;

      loaderEl.classList.add('is-active');
      loaderEl.setAttribute('aria-hidden', 'false');
      loaderEl.setAttribute('aria-busy', 'true');
      isLoaderVisible = true;

      // Safety timeout: prevent getting permanently stuck
      clearTimeout(activeSafetyTimer);
      if (timeout > 0) {
        activeSafetyTimer = setTimeout(function () {
          if (isLoaderVisible) {
            console.debug('PrintcasyLoader: safety timeout triggered, auto-hiding.');
            PrintcasyLoader.hide();
          }
        }, timeout);
      }
    },

    /**
     * Hide the loader with smooth fade-out
     */
    hide: function () {
      if (!initLoaderElements() || !isLoaderVisible) return;

      clearTimeout(activeSafetyTimer);
      loaderEl.classList.remove('is-active');
      loaderEl.setAttribute('aria-hidden', 'true');
      loaderEl.setAttribute('aria-busy', 'false');
      isLoaderVisible = false;

      // Reset display after transition completes
      setTimeout(function () {
        if (!isLoaderVisible && loaderEl) {
          loaderEl.style.display = 'none';
        }
      }, 350);
    },

    /**
     * Update loading status message smoothly
     * @param {string} text
     */
    setMessage: function (text) {
      if (!initLoaderElements() || !messageEl) return;
      messageEl.style.opacity = '0';
      setTimeout(function () {
        messageEl.textContent = text;
        messageEl.style.opacity = '1';
      }, 150);
    },

    /**
     * Check if currently visible
     * @return {boolean}
     */
    isVisible: function () {
      return isLoaderVisible;
    },

    /**
     * Wrap an async operation or Promise with the loader
     * @param {Promise|Function} action
     * @param {Object} [options]
     * @return {Promise}
     */
    wrap: function (action, options) {
      PrintcasyLoader.show(options);
      const promise = typeof action === 'function' ? action() : action;
      return Promise.resolve(promise).finally(function () {
        PrintcasyLoader.hide();
      });
    }
  };

  // Expose global API
  window.PrintcasyLoader = PrintcasyLoader;

  // =========================================================================
  // AUTOMATIC INTEGRATION: PAGE LIFECYCLE & TRANSITIONS
  // =========================================================================

  document.addEventListener('DOMContentLoaded', function () {
    initLoaderElements();

    // Visual preview / test helper: if ?demo_loader=1 in query, keep loader open
    if (window.location.search.includes('demo_loader=1')) {
      PrintcasyLoader.show({ text: 'Getting your style ready...', timeout: 0 });
      return;
    }

    // 1. Initial page load dismissal
    // If the loader was pre-rendered or active during page transition, hide once ready
    PrintcasyLoader.hide();

    // 2. Failsafe: handle browser Back / Forward Cache (bfcache)
    window.addEventListener('pageshow', function (event) {
      // If restored from bfcache or arriving at page, ensure loader is dismissed
      PrintcasyLoader.hide();
    });

    // 3. Failsafe: ESC key closes loader
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && isLoaderVisible) {
        PrintcasyLoader.hide();
      }
    });

    // 4. Navigation Links Transition Handler
    // Intercept navigation to product/category/model pages for smooth transition
    document.addEventListener('click', function (e) {
      // Don't intercept if modifier keys are pressed (e.g. Cmd/Ctrl click to open in new tab)
      if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.defaultPrevented) {
        return;
      }

      const anchor = e.target.closest('a');
      if (!anchor) return;

      // Skip non-HTTP links, external links, hash jumps, downloads, or explicit exemptions
      const href = anchor.getAttribute('href');
      if (
        !href ||
        href.startsWith('#') ||
        href.startsWith('javascript:') ||
        href.startsWith('tel:') ||
        href.startsWith('mailto:') ||
        anchor.target === '_blank' ||
        anchor.hasAttribute('download') ||
        anchor.hasAttribute('data-no-loader')
      ) {
        return;
      }

      // Check if target is an internal app destination
      const url = new URL(anchor.href, window.location.href);
      if (url.origin !== window.location.origin) {
        return; // External site
      }

      // Don't intercept if destination is the exact same URL including search & hash
      if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash !== '') {
        return;
      }

      // Context-aware loading messages based on navigation context
      let loadingMessage = DEFAULT_MESSAGE;

      if (anchor.classList.contains('brand-card') || href.includes('models.php')) {
        loadingMessage = 'Exploring compatible models...';
      } else if (anchor.classList.contains('model-card') || href.includes('covers.php')) {
        loadingMessage = 'Loading precision-fit covers...';
      } else if (
        anchor.classList.contains('store-product-card') ||
        anchor.classList.contains('view-details-btn') ||
        anchor.classList.contains('card-title-link') ||
        href.includes('product.php')
      ) {
        loadingMessage = 'Preparing cover customizer...';
      } else if (href.includes('cart.php')) {
        loadingMessage = 'Loading your custom cart...';
      } else if (href.includes('checkout.php')) {
        loadingMessage = 'Preparing secure checkout...';
      } else if (href.includes('track-order.php')) {
        loadingMessage = 'Fetching live order status...';
      }

      PrintcasyLoader.show({ text: loadingMessage });
    });

    // 5. Product Customization Form Submission (`product.php` & `customize.php`)
    const customizationForm = document.getElementById('customizationForm') || document.getElementById('customCoverForm');
    if (customizationForm) {
      customizationForm.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;
        PrintcasyLoader.show({
          text: 'Personalizing your cover & uploading photo...',
          timeout: 25000 // Allow extra time for large customer photo uploads
        });
      });
    }

    // 6. Checkout Form Submission (`checkout.php`)
    const checkoutForm = document.getElementById('checkout-form') || document.getElementById('checkoutForm');
    if (checkoutForm) {
      checkoutForm.addEventListener('submit', function () {
        // If HTML5 validation passes
        if (checkoutForm.checkValidity()) {
          PrintcasyLoader.show({
            text: 'Securing your order with Razorpay...',
            timeout: 20000
          });
        }
      });
    }

    // 7. Cart Action Forms (`cart.php` quantity updates or removal)
    document.querySelectorAll('.qty-form, .remove-item-form').forEach(function (form) {
      form.addEventListener('submit', function () {
        PrintcasyLoader.show({ text: 'Updating your cart...' });
      });
    });
  });
})();
