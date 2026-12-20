/**
 * PRINTCASY - Smart Phone Detection & Responsive Model Selection Component
 *
 * Implements:
 * 1. Automatic device category detection (mobile, tablet, desktop) via Client Hints & UA.
 * 2. High-accuracy model identification and friendly "Is this your phone?" prompt.
 * 3. Responsive, searchable, expandable brand-accordion phone selector modal (Zapvi-inspired).
 * 4. Multi-tier persistence (localStorage, session, and cookies).
 * 5. Seamless navigation integration with covers.php and product.php.
 */

(function () {
  "use strict";

  // Storage Keys
  const STORAGE_KEY = "printcasy_selected_phone";
  const DISMISSED_PROMPT_KEY = "printcasy_detect_dismissed";

  // State
  let catalogueCache = null;
  let detectedInfo = null;

  // DOM Elements
  const promptEl = document.getElementById("deviceDetectPrompt");
  const promptModelText = document.getElementById("detectPromptModelText");
  const promptBrandText = document.getElementById("detectPromptBrandText");
  const confirmDetectedBtn = document.getElementById("confirmDetectedBtn");
  const changeDetectedBtn = document.getElementById("changeDetectedBtn");
  const dismissDetectedBtn = document.getElementById("dismissDetectedBtn");
  const detectModalBackdrop = document.getElementById("detectModalBackdrop");

  const modalContainer = document.getElementById("phoneModalContainer");
  const modalBackdrop = document.getElementById("phoneModalBackdrop");
  const closeModalBtn = document.getElementById("closePhoneModalBtn");
  const closeFooterBtn = document.getElementById("modalDismissFooterBtn");
  const searchInput = document.getElementById("phoneModalSearchInput");
  const clearSearchBtn = document.getElementById("clearPhoneModalSearchBtn");
  const searchStats = document.getElementById("phoneModalSearchStats");
  const searchResultsWrap = document.getElementById("phoneModalSearchResults");
  const accordionsWrap = document.getElementById("phoneBrandAccordions");
  const activeDeviceBar = document.getElementById("modalActiveDeviceBar");
  const currentDeviceName = document.getElementById("modalCurrentDeviceName");
  const clearSelectionBtn = document.getElementById("modalClearSelectionBtn");

  // Global trigger buttons (header pill, change phone links, etc.)
  const headerPhoneBtn = document.getElementById("openPhoneSelectorBtn");

  // ---------------------------------------------------------------------------
  // 1. HELPERS & PERSISTENCE
  // ---------------------------------------------------------------------------

  function getSavedPhone() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      if (!raw) return null;
      const parsed = JSON.parse(raw);
      if (parsed && parsed.brand && parsed.model) {
        return parsed;
      }
    } catch (e) {
      console.warn("Error reading saved phone from localStorage", e);
    }
    return null;
  }

  function savePhoneLocally(brand, model) {
    try {
      const data = {
        brand: brand.trim(),
        model: model.trim(),
        timestamp: Date.now()
      };
      localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
    } catch (e) {
      console.warn("Error saving phone to localStorage", e);
    }
  }

  function clearPhoneLocally() {
    try {
      localStorage.removeItem(STORAGE_KEY);
    } catch (e) {
      console.warn("Error removing phone from localStorage", e);
    }
  }

  function showToast(message, type = "success") {
    const toast = document.getElementById("toast");
    if (!toast) return;
    toast.textContent = message;
    toast.className = `toast visible ${type}`;
    clearTimeout(toast._timer);
    toast._timer = setTimeout(() => {
      toast.classList.remove("visible");
    }, 3800);
  }

  // ---------------------------------------------------------------------------
  // 2. UI SYNC & STATE UPDATES
  // ---------------------------------------------------------------------------

  function updateUIWithSelectedPhone(phone) {
    const headerLabel = document.getElementById("headerSelectedPhoneLabel");
    const headerBtn = document.getElementById("openPhoneSelectorBtn");

    if (phone && phone.model) {
      // Update Header Button
      if (headerLabel) {
        headerLabel.innerHTML = `<span class="phone-label-full">${phone.model}</span>`;
      }
      if (headerBtn) {
        headerBtn.classList.add("has-phone");
        headerBtn.setAttribute("title", `Selected: ${phone.brand} ${phone.model} (Click to change)`);
        headerBtn.setAttribute("aria-label", `Selected phone: ${phone.model}. Click to change`);
        const tag = headerBtn.querySelector(".phone-btn-tag");
        if (tag) tag.textContent = "My Phone";
      }

      // Update Modal Active Device Bar
      if (activeDeviceBar && currentDeviceName) {
        currentDeviceName.textContent = phone.model;
        activeDeviceBar.style.display = "flex";
      }

      // Highlight active model chip in accordions
      document.querySelectorAll(".model-chip").forEach((chip) => {
        const chipModel = chip.getAttribute("data-model") || "";
        const isMatch = chipModel.toLowerCase() === phone.model.toLowerCase();
        chip.classList.toggle("is-selected", isMatch);
        let check = chip.querySelector(".chip-selected-check");
        if (isMatch && !check) {
          check = document.createElement("span");
          check.className = "chip-selected-check";
          check.textContent = "✓";
          chip.appendChild(check);
        } else if (!isMatch && check) {
          check.remove();
        }
      });
    } else {
      // Clear Header Button
      if (headerLabel) {
        headerLabel.innerHTML = '<span class="phone-label-full">Select Phone</span>';
      }
      if (headerBtn) {
        headerBtn.classList.remove("has-phone");
        headerBtn.setAttribute("title", "Select your phone model");
        headerBtn.setAttribute("aria-label", "Select your phone model");
        const tag = headerBtn.querySelector(".phone-btn-tag");
        if (tag) tag.textContent = "Select";
      }

      // Hide Modal Active Device Bar
      if (activeDeviceBar) {
        activeDeviceBar.style.display = "none";
      }

      // Remove active states from chips
      document.querySelectorAll(".model-chip.is-selected").forEach((chip) => {
        chip.classList.remove("is-selected");
        const check = chip.querySelector(".chip-selected-check");
        if (check) check.remove();
      });
    }
  }

  // ---------------------------------------------------------------------------
  // 3. SELECTION & BACKEND SYNCHRONIZATION
  // ---------------------------------------------------------------------------

  async function selectPhone(brand, model, navigate = true) {
    savePhoneLocally(brand, model);
    updateUIWithSelectedPhone({ brand, model });

    // Hide detection modal if visible
    if (promptEl) {
      closeDetectModal(false);
    }

    // Close modal if open
    closePhoneModal();

    // Sync with server session & cookie
    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const csrfToken = csrfMeta ? csrfMeta.getAttribute("content") : "";
      await fetch("api-device.php?action=select", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": csrfToken
        },
        body: JSON.stringify({ brand, model, _csrf_token: csrfToken })
      });
    } catch (err) {
      console.warn("Server device sync warning:", err);
    }

    showToast(`✓ Selected ${model}!`);

    if (navigate) {
      // Determine if we should navigate or reload to update catalog view
      const path = window.location.pathname;
      const targetUrl = `covers.php?brand=${encodeURIComponent(brand)}&model=${encodeURIComponent(model)}&flow=custom`;

      if (path.includes("covers.php") || path.includes("product.php") || path.endsWith("/") || path.includes("index.php") || path.includes("models.php")) {
        setTimeout(() => {
          window.location.href = targetUrl;
        }, 300);
      }
    }
  }

  async function clearSelectedPhone() {
    clearPhoneLocally();
    updateUIWithSelectedPhone(null);

    try {
      const csrfMeta = document.querySelector('meta[name="csrf-token"]');
      const csrfToken = csrfMeta ? csrfMeta.getAttribute("content") : "";
      await fetch("api-device.php?action=clear", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": csrfToken
        },
        body: JSON.stringify({ _csrf_token: csrfToken })
      });
    } catch (err) {
      console.warn("Server clear device sync warning:", err);
    }

    showToast("Phone selection cleared");
  }

  // ---------------------------------------------------------------------------
  // 4. AUTOMATIC DEVICE DETECTION POPUP MODAL
  // ---------------------------------------------------------------------------

  function openDetectModal() {
    if (!promptEl) return;
    promptEl.style.display = "flex";
    requestAnimationFrame(() => {
      promptEl.classList.add("is-visible");
      document.body.classList.add("detect-modal-open");
    });
  }

  function closeDetectModal(saveDismissal = true) {
    if (!promptEl) return;
    promptEl.classList.remove("is-visible");
    document.body.classList.remove("detect-modal-open");
    setTimeout(() => {
      if (!promptEl.classList.contains("is-visible")) {
        promptEl.style.display = "none";
      }
    }, 280);
    if (saveDismissal) {
      sessionStorage.setItem(DISMISSED_PROMPT_KEY, "1");
    }
  }

  async function runDeviceDetection() {
    // Show automatic phone detection ONLY on the homepage (index page)
    const currentPath = window.location.pathname.toLowerCase();
    const isHomePage = currentPath.endsWith("index.php") || currentPath === "/" || currentPath.endsWith("/") || currentPath.endsWith("/index");
    if (!isHomePage) {
      return;
    }

    // 1. Never overwrite an existing user choice
    const saved = getSavedPhone();
    if (saved) {
      updateUIWithSelectedPhone(saved);
      return;
    }

    // 2. Check if user already dismissed the prompt in this session
    if (sessionStorage.getItem(DISMISSED_PROMPT_KEY)) {
      return;
    }

    try {
      let clientModel = "";
      let clientPlatform = "";
      let clientMobile = null;

      // Modern Client Hints API
      if (navigator.userAgentData) {
        clientMobile = Boolean(navigator.userAgentData.mobile);
        clientPlatform = navigator.userAgentData.platform || "";

        if (typeof navigator.userAgentData.getHighEntropyValues === "function") {
          try {
            const highEntropy = await navigator.userAgentData.getHighEntropyValues(["model", "platform", "platformVersion"]);
            if (highEntropy && highEntropy.model) {
              clientModel = highEntropy.model;
            }
          } catch (e) {
            // Ignore permission/support errors
          }
        }
      }

      const response = await fetch("api-device.php?action=detect", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          model: clientModel,
          platform: clientPlatform,
          mobile: clientMobile,
          userAgent: navigator.userAgent
        })
      });

      if (!response.ok) return;
      const data = await response.json();
      const detection = data.detection;

      if (!detection) return;
      detectedInfo = detection;

      // Handle Exact Match
      if (detection.confidence === "exact" && detection.matched_model && promptEl && promptModelText) {
        promptModelText.textContent = detection.matched_model;
        if (promptBrandText) {
          promptBrandText.textContent = detection.matched_brand || detection.detected_brand || "Detected Phone";
        }
        openDetectModal();
      } else if (detection.confidence === "brand_only" && detection.matched_brand) {
        // Pre-open that brand in the accordion for when user opens selector
        preExpandBrand(detection.matched_brand);
      }
    } catch (err) {
      console.warn("Device detection check skipped:", err);
    }
  }

  // ---------------------------------------------------------------------------
  // 5. MODAL CONTROLS & BRAND ACCORDION
  // ---------------------------------------------------------------------------

  function openPhoneModal(brandToOpen = "") {
    if (!modalContainer || !modalBackdrop) return;

    modalContainer.setAttribute("aria-hidden", "false");
    modalBackdrop.setAttribute("aria-hidden", "false");
    document.body.classList.add("phone-modal-open");

    // Sync active selection display
    const saved = getSavedPhone();
    updateUIWithSelectedPhone(saved);

    // If specific brand requested or detected, expand it
    if (brandToOpen) {
      preExpandBrand(brandToOpen);
    } else if (saved && saved.brand) {
      preExpandBrand(saved.brand);
    }

    // Reset search
    if (searchInput) {
      searchInput.value = "";
      if (clearSearchBtn) clearSearchBtn.style.display = "none";
      if (searchResultsWrap) searchResultsWrap.style.display = "none";
      if (accordionsWrap) accordionsWrap.style.display = "block";
      setTimeout(() => searchInput.focus(), 80);
    }
  }

  function closePhoneModal() {
    if (!modalContainer || !modalBackdrop) return;
    modalContainer.setAttribute("aria-hidden", "true");
    modalBackdrop.setAttribute("aria-hidden", "true");
    document.body.classList.remove("phone-modal-open");
  }

  function preExpandBrand(brandName) {
    if (!accordionsWrap) return;
    const items = accordionsWrap.querySelectorAll(".brand-accordion-item");
    items.forEach((item) => {
      const b = item.getAttribute("data-brand") || "";
      const isTarget = b.toLowerCase() === brandName.toLowerCase();
      const headerBtn = item.querySelector(".brand-accordion-header");
      const panel = item.querySelector(".brand-accordion-panel");

      if (isTarget) {
        item.classList.add("is-open");
        if (headerBtn) headerBtn.setAttribute("aria-expanded", "true");
        if (panel) panel.style.display = "block";
        setTimeout(() => {
          item.scrollIntoView({ behavior: "smooth", block: "nearest" });
        }, 120);
      } else {
        item.classList.remove("is-open");
        if (headerBtn) headerBtn.setAttribute("aria-expanded", "false");
        if (panel) panel.style.display = "none";
      }
    });
  }

  function toggleAccordion(item) {
    const isOpen = item.classList.contains("is-open");
    const headerBtn = item.querySelector(".brand-accordion-header");
    const panel = item.querySelector(".brand-accordion-panel");

    if (isOpen) {
      item.classList.remove("is-open");
      if (headerBtn) headerBtn.setAttribute("aria-expanded", "false");
      if (panel) panel.style.display = "none";
    } else {
      // Optional: close other accordions for compact view
      accordionsWrap.querySelectorAll(".brand-accordion-item.is-open").forEach((other) => {
        if (other !== item) {
          other.classList.remove("is-open");
          const otherBtn = other.querySelector(".brand-accordion-header");
          const otherPanel = other.querySelector(".brand-accordion-panel");
          if (otherBtn) otherBtn.setAttribute("aria-expanded", "false");
          if (otherPanel) otherPanel.style.display = "none";
        }
      });

      item.classList.add("is-open");
      if (headerBtn) headerBtn.setAttribute("aria-expanded", "true");
      if (panel) panel.style.display = "block";
      setTimeout(() => {
        item.scrollIntoView({ behavior: "smooth", block: "nearest" });
      }, 80);
    }
  }

  // ---------------------------------------------------------------------------
  // 6. REAL-TIME SEARCH (ACROSS BRANDS & 1,362 MODELS)
  // ---------------------------------------------------------------------------

  function highlightMatch(text, query) {
    if (!query) return text;
    const safeQuery = query.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
    const regex = new RegExp(`(${safeQuery})`, "gi");
    return text.replace(regex, '<mark class="search-highlight">$1</mark>');
  }

  function handleSearchInput() {
    if (!searchInput || !searchResultsWrap || !accordionsWrap) return;
    const query = searchInput.value.trim().toLowerCase();

    if (clearSearchBtn) {
      clearSearchBtn.style.display = query.length > 0 ? "block" : "none";
    }

    if (query.length === 0) {
      searchResultsWrap.style.display = "none";
      searchResultsWrap.innerHTML = "";
      accordionsWrap.style.display = "block";
      if (searchStats) {
        const totalBrands = accordionsWrap.querySelectorAll(".brand-accordion-item").length;
        searchStats.textContent = `Showing all ${totalBrands} brands (1,362 phone models)`;
      }
      return;
    }

    // Switch to search results mode
    accordionsWrap.style.display = "none";
    searchResultsWrap.style.display = "block";

    // Scan all model chips in DOM
    const allChips = accordionsWrap.querySelectorAll(".model-chip");
    const matched = [];

    allChips.forEach((chip) => {
      const model = chip.getAttribute("data-model") || "";
      const brand = chip.getAttribute("data-brand") || "";
      const combined = `${brand} ${model}`.toLowerCase();

      if (combined.includes(query) || model.toLowerCase().includes(query)) {
        matched.push({ brand, model });
      }
    });

    if (searchStats) {
      searchStats.textContent = matched.length === 1
        ? `Found 1 matching model for "${query}"`
        : `Found ${matched.length} matching models for "${query}"`;
    }

    if (matched.length === 0) {
      searchResultsWrap.innerHTML = `
        <div class="search-no-results">
          <div class="no-results-icon">🔍</div>
          <h4>No phone models matching "${query}"</h4>
          <p>Please verify the spelling or check under your phone's main brand.</p>
          <button type="button" class="btn-reset-search" id="btnResetSearch">Browse All Brands</button>
        </div>
      `;
      const resetBtn = document.getElementById("btnResetSearch");
      if (resetBtn) {
        resetBtn.addEventListener("click", () => {
          searchInput.value = "";
          handleSearchInput();
          searchInput.focus();
        });
      }
      return;
    }

    // Group matched models by Brand
    const grouped = {};
    matched.forEach((item) => {
      if (!grouped[item.brand]) grouped[item.brand] = [];
      grouped[item.brand].push(item.model);
    });

    const saved = getSavedPhone();
    let html = "";

    Object.keys(grouped).forEach((bName) => {
      const list = grouped[bName];
      html += `
        <div class="search-group">
          <div class="search-group-header">
            <span class="search-group-brand">${bName}</span>
            <span class="search-group-count">${list.length} ${list.length === 1 ? 'model' : 'models'}</span>
          </div>
          <div class="brand-models-grid">
      `;

      list.forEach((mName) => {
        const isSelected = saved && saved.model.toLowerCase() === mName.toLowerCase();
        const is5G = mName.toUpperCase().includes("5G");
        const highlighted = highlightMatch(mName, query);

        html += `
          <button 
            type="button" 
            class="model-chip ${isSelected ? 'is-selected' : ''}" 
            data-brand="${bName}" 
            data-model="${mName}"
            title="Select ${mName}"
          >
            <span class="model-chip-name">${highlighted}</span>
            ${is5G ? '<span class="chip-badge-5g">5G</span>' : ''}
            ${isSelected ? '<span class="chip-selected-check">✓</span>' : ''}
          </button>
        `;
      });

      html += `</div></div>`;
    });

    searchResultsWrap.innerHTML = html;
  }

  // ---------------------------------------------------------------------------
  // 7. EVENT LISTENERS SETUP
  // ---------------------------------------------------------------------------

  function setupEventListeners() {
    // Header & Trigger Buttons
    if (headerPhoneBtn) {
      headerPhoneBtn.addEventListener("click", (e) => {
        e.preventDefault();
        openPhoneModal();
      });
    }

    // Delegate any ".change-phone-trigger" or ".change-device-btn"
    document.addEventListener("click", (e) => {
      const trigger = e.target.closest(".change-phone-trigger, .change-device-btn, [data-open-phone-modal]");
      if (trigger) {
        e.preventDefault();
        const brand = trigger.getAttribute("data-brand") || "";
        openPhoneModal(brand);
      }
    });

    // Close Modal Events
    if (closeModalBtn) closeModalBtn.addEventListener("click", closePhoneModal);
    if (closeFooterBtn) closeFooterBtn.addEventListener("click", closePhoneModal);
    if (modalBackdrop) modalBackdrop.addEventListener("click", closePhoneModal);

    // Escape Key closes modals
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") {
        if (promptEl && promptEl.classList.contains("is-visible")) {
          closeDetectModal(true);
        } else if (modalContainer && modalContainer.getAttribute("aria-hidden") === "false") {
          closePhoneModal();
        }
      }
    });

    // Clear Selection Button
    if (clearSelectionBtn) {
      clearSelectionBtn.addEventListener("click", clearSelectedPhone);
    }

    // In-Page Section Change Phone Button
    const sectionChangeBtn = document.getElementById("sectionChangePhoneBtn");
    if (sectionChangeBtn) {
      sectionChangeBtn.addEventListener("click", (e) => {
        e.preventDefault();
        if (searchInput) {
          searchInput.focus();
          searchInput.scrollIntoView({ behavior: "smooth", block: "center" });
        }
      });
    }

    // Accordion Toggle Header Click
    if (accordionsWrap) {
      accordionsWrap.addEventListener("click", (e) => {
        const header = e.target.closest(".brand-accordion-header");
        if (header) {
          const item = header.closest(".brand-accordion-item");
          if (item) toggleAccordion(item);
        }
      });
    }

    // Model Chip Click (delegated for both accordions and search results)
    document.addEventListener("click", (e) => {
      const chip = e.target.closest(".model-chip");
      if (chip) {
        const brand = chip.getAttribute("data-brand");
        const model = chip.getAttribute("data-model");
        if (brand && model) {
          selectPhone(brand, model, true);
        }
      }
    });

    // Search Input
    if (searchInput) {
      searchInput.addEventListener("input", handleSearchInput);
    }
    if (clearSearchBtn) {
      clearSearchBtn.addEventListener("click", () => {
        if (searchInput) {
          searchInput.value = "";
          handleSearchInput();
          searchInput.focus();
        }
      });
    }

    // Smart Detection Modal Events
    if (confirmDetectedBtn) {
      confirmDetectedBtn.addEventListener("click", (e) => {
        e.preventDefault();
        closeDetectModal(false);
        const info = detectedInfo || window.detectedInfo;
        if (info && info.matched_brand && info.matched_model) {
          selectPhone(info.matched_brand, info.matched_model, true);
        }
      });
    }

    if (changeDetectedBtn) {
      changeDetectedBtn.addEventListener("click", (e) => {
        e.preventDefault();
        closeDetectModal(true);
        const info = detectedInfo || window.detectedInfo;
        const brand = info ? (info.matched_brand || info.detected_brand || "") : "";
        if (modalContainer && modalBackdrop) {
          openPhoneModal(brand);
        } else if (searchInput) {
          if (brand) preExpandBrand(brand);
          searchInput.focus();
          searchInput.scrollIntoView({ behavior: "smooth", block: "center" });
        } else if (brand) {
          window.location.href = `models.php?brand=${encodeURIComponent(brand)}`;
        } else {
          const brandsSec = document.getElementById("brands");
          if (brandsSec) {
            brandsSec.scrollIntoView({ behavior: "smooth" });
          } else {
            window.location.href = "index.php#brands";
          }
        }
      });
    }

    if (dismissDetectedBtn) {
      dismissDetectedBtn.addEventListener("click", (e) => {
        e.preventDefault();
        closeDetectModal(true);
      });
    }

    if (detectModalBackdrop) {
      detectModalBackdrop.addEventListener("click", () => {
        closeDetectModal(true);
      });
    }
  }

  // ---------------------------------------------------------------------------
  // 8. INITIALIZATION
  // ---------------------------------------------------------------------------

  function init() {
    // 1. Sync existing selection
    const saved = getSavedPhone();
    if (saved) {
      updateUIWithSelectedPhone(saved);
    }

    // 2. Setup all UI event listeners
    setupEventListeners();

    // 3. Run background smart detection if no model chosen yet (HOMEPAGE ONLY)
    const currentPath = window.location.pathname.toLowerCase();
    const isHomePage = currentPath.endsWith("index.php") || currentPath === "/" || currentPath.endsWith("/") || currentPath.endsWith("/index");
    if (isHomePage) {
      runDeviceDetection();
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }

  // Expose global controller
  window.PrintcasyPhoneSelector = {
    open: openPhoneModal,
    close: closePhoneModal,
    select: selectPhone,
    clear: clearSelectedPhone,
    getSelected: getSavedPhone
  };
})();
