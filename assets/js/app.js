/**
 * CoverCraft — Main JavaScript (Phase 3 Customization & Storefront)
 * Handles image gallery switching, mobile navigation, dynamic brand/model cascades,
 * instant photo preview, drag-and-drop file upload, and toast notifications.
 */

document.addEventListener("DOMContentLoaded", () => {
  // DOM helper
  const $ = (id) => document.getElementById(id);

  // =========================================================================
  // 1. TOAST NOTIFICATION SYSTEM
  // =========================================================================
  const toast = $("toast");
  let toastTimer = null;

  window.showToast = function (message, duration = 3500) {
    if (!toast) return;

    toast.textContent = message;
    toast.classList.add("show");

    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toast.classList.remove("show");
    }, duration);
  };

  // =========================================================================
  // 2. MOBILE NAVIGATION DRAWER
  // =========================================================================
  const menuToggle = $("mobileMenuToggle");
  const navDrawer = $("mobileNavDrawer");

  if (menuToggle && navDrawer) {
    menuToggle.addEventListener("click", () => {
      const isExpanded = menuToggle.getAttribute("aria-expanded") === "true";
      const nextState = !isExpanded;

      menuToggle.setAttribute("aria-expanded", String(nextState));
      navDrawer.hidden = !nextState;

      if (nextState) {
        menuToggle.classList.add("open");
      } else {
        menuToggle.classList.remove("open");
      }
    });

    // Close mobile drawer when clicking any link inside it
    navDrawer.querySelectorAll("a").forEach((link) => {
      link.addEventListener("click", () => {
        menuToggle.setAttribute("aria-expanded", "false");
        menuToggle.classList.remove("open");
        navDrawer.hidden = true;
      });
    });

    // Close when clicking outside
    document.addEventListener("click", (e) => {
      if (
        !navDrawer.hidden &&
        !navDrawer.contains(e.target) &&
        !menuToggle.contains(e.target)
      ) {
        menuToggle.setAttribute("aria-expanded", "false");
        menuToggle.classList.remove("open");
        navDrawer.hidden = true;
      }
    });
  }

  // =========================================================================
  // 3. PRODUCT DETAIL IMAGE & VIDEO GALLERY (product.php)
  // =========================================================================
  const mainProductImage = $("mainProductImage");
  const mainProductVideo = $("mainProductVideo");
  const thumbnailButtons = document.querySelectorAll(".thumbnail-btn");

  if (thumbnailButtons.length > 0) {
    thumbnailButtons.forEach((btn) => {
      btn.addEventListener("click", () => {
        const mediaType = btn.getAttribute("data-media-type") || "image";

        if (mediaType === "video" && mainProductVideo) {
          // Switch to video mode
          if (mainProductImage) {
            mainProductImage.style.display = "none";
          }
          mainProductVideo.style.display = "block";
          mainProductVideo.muted = true;
          mainProductVideo.defaultMuted = true;
          mainProductVideo.loop = true;
          mainProductVideo.playsInline = true;
          mainProductVideo.setAttribute("playsinline", "");
          mainProductVideo.setAttribute("webkit-playsinline", "");
          mainProductVideo.setAttribute("muted", "");
          mainProductVideo.setAttribute("autoplay", "");
          mainProductVideo.setAttribute("loop", "");

          if (!mainProductVideo._hasLoopHandler) {
            mainProductVideo._hasLoopHandler = true;
            mainProductVideo.addEventListener("ended", () => {
              mainProductVideo.currentTime = 0;
              const rep = mainProductVideo.play();
              if (rep !== undefined) rep.catch(() => {});
            });
          }

          const videoSrc = btn.getAttribute("data-video-src");
          if (videoSrc && (!mainProductVideo.src || !mainProductVideo.src.includes(videoSrc))) {
            mainProductVideo.src = videoSrc;
            mainProductVideo.load();
          }
          const playPromise = mainProductVideo.play();
          if (playPromise !== undefined) {
            playPromise.catch((err) => {
              console.debug("Gallery video playback info:", err.message);
              mainProductVideo.controls = true;
            });
          }
        } else if (mainProductImage) {
          // Switch to image mode
          if (mainProductVideo) {
            mainProductVideo.pause();
            mainProductVideo.style.display = "none";
          }
          mainProductImage.style.display = "block";

          const fullSrc = btn.getAttribute("data-full-src");
          const altText = btn.getAttribute("data-alt");

          if (fullSrc) {
            mainProductImage.style.opacity = "0.4";
            setTimeout(() => {
              mainProductImage.src = fullSrc;
              if (altText) mainProductImage.alt = altText;
              mainProductImage.style.opacity = "1";
            }, 120);
          }
        }

        // Update active thumbnail state
        thumbnailButtons.forEach((b) => {
          b.classList.remove("active");
          b.setAttribute("aria-selected", "false");
        });

        btn.classList.add("active");
        btn.setAttribute("aria-selected", "true");
      });
    });
  }

  // =========================================================================
  // 4. CLICKABLE PRODUCT & MODEL CARDS
  // =========================================================================
  // Tap anywhere on store product card to navigate
  document.querySelectorAll(".store-product-card").forEach((card) => {
    card.addEventListener("click", (event) => {
      if (event.target.closest("a") || event.target.closest("button")) {
        return;
      }
      const href = card.getAttribute("data-href");
      const slug = card.getAttribute("data-slug");
      if (href) {
        window.location.href = href;
      } else if (slug) {
        window.location.href = `product.php?slug=${encodeURIComponent(slug)}`;
      }
    });
  });

  // Tap anywhere on model card to navigate to covers
  document.querySelectorAll(".model-card").forEach((card) => {
    card.addEventListener("click", (event) => {
      if (event.target.closest("a") || event.target.closest("button")) {
        return;
      }
      const href = card.getAttribute("data-href");
      if (href) {
        window.location.href = href;
      }
    });
  });

  // =========================================================================
  // ROBUST PRODUCT PREVIEW VIDEO AUTOPLAY & LOOPING ENGINE
  // =========================================================================
  function setupProductPreviewVideo(video) {
    if (!video || video._initializedPreview) return;
    video._initializedPreview = true;

    // Enforce native attributes & DOM properties for reliable autoplay & loop
    video.muted = true;
    video.defaultMuted = true;
    video.playsInline = true;
    video.loop = true;
    video.setAttribute("playsinline", "");
    video.setAttribute("webkit-playsinline", "");
    video.setAttribute("muted", "");
    video.setAttribute("autoplay", "");
    video.setAttribute("loop", "");

    const card = video.closest(".cover-item-card");
    const wrap = video.closest(".card-image-wrap");

    // Seamless loop restart on ended
    video.addEventListener("ended", () => {
      video.currentTime = 0;
      const restartPromise = video.play();
      if (restartPromise !== undefined) {
        restartPromise.catch(() => {});
      }
    });

    // Timeupdate failsafe: loop smoothly before the very last frame
    video.addEventListener("timeupdate", () => {
      if (video.duration && video.currentTime >= video.duration - 0.08) {
        video.currentTime = 0;
      }
    });

    function markAutoplayBlocked() {
      if (card) card.classList.add("is-autoplay-blocked");
      if (wrap) wrap.classList.add("is-autoplay-blocked");
    }

    function markAutoplaySuccess() {
      if (card) card.classList.remove("is-autoplay-blocked");
      if (wrap) wrap.classList.remove("is-autoplay-blocked");
    }

    video.addEventListener("play", markAutoplaySuccess);
    video.addEventListener("playing", markAutoplaySuccess);

    function attemptPlay() {
      const dataSrc = video.getAttribute("data-src");
      if (dataSrc && (!video.src || video.src === "")) {
        video.src = dataSrc;
      }
      video.muted = true;
      const p = video.play();
      if (p !== undefined) {
        p.then(markAutoplaySuccess).catch((err) => {
          console.debug("Video autoplay prevented by browser policy:", err.message);
          markAutoplayBlocked();
        });
      }
    }

    video._attemptPlay = attemptPlay;

    // Connect fallback play button
    const fallbackBtn = wrap ? wrap.querySelector(".video-play-fallback-btn") : null;
    if (fallbackBtn) {
      fallbackBtn.addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        video.muted = true;
        video.play().then(markAutoplaySuccess).catch(() => {});
      });
    }

    // Fallback: If video error, show poster image
    video.addEventListener("error", () => {
      console.warn("Video playback error for card, keeping poster visible.");
      video.style.opacity = "1";
    });

    // Attempt immediate playback so the video starts playing and is visible right away
    if (video.readyState >= 2) {
      attemptPlay();
    } else {
      video.addEventListener("canplay", attemptPlay, { once: true });
      video.addEventListener("loadeddata", attemptPlay, { once: true });
    }

    // Observe with IntersectionObserver to pause when scrolled far out of view
    if (window._globalVideoObserver) {
      window._globalVideoObserver.observe(video);
    }
  }

  // Create shared viewport observer for preview videos
  if ("IntersectionObserver" in window) {
    window._globalVideoObserver = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          const video = entry.target;
          if (entry.isIntersecting) {
            video.muted = true;
            if (typeof video._attemptPlay === "function") {
              video._attemptPlay();
            } else {
              video.play().catch(() => {});
            }
          } else {
            // Only pause if scrolled completely out of view
            if (!video.paused && entry.intersectionRatio === 0) {
              video.pause();
            }
          }
        });
      },
      {
        root: null,
        rootMargin: "200px 0px 200px 0px",
        threshold: [0, 0.2]
      }
    );
  }

  // Global helper to initialize all preview videos in any container
  window.initProductPreviewVideos = function (root = document) {
    const videos = root.querySelectorAll ? root.querySelectorAll(".product-preview-video") : [];
    videos.forEach(setupProductPreviewVideo);
  };

  // Initialize videos currently in DOM
  window.initProductPreviewVideos(document);

  // Battery & tab saver: pause all playing preview videos when page is hidden
  document.addEventListener("visibilitychange", () => {
    if (document.hidden) {
      document.querySelectorAll(".product-preview-video").forEach((v) => {
        if (!v.paused) v.pause();
      });
      const mainVid = $("mainProductVideo");
      if (mainVid && !mainVid.paused) mainVid.pause();
    } else {
      // Resume visible videos when tab returns to foreground
      document.querySelectorAll(".product-preview-video").forEach((v) => {
        if (typeof v._attemptPlay === "function") {
          const rect = v.getBoundingClientRect();
          if (rect.top < window.innerHeight && rect.bottom > 0) {
            v._attemptPlay();
          }
        }
      });
    }
  });

  // Watch for dynamically inserted video elements or cards
  if ("MutationObserver" in window) {
    const dynamicObserver = new MutationObserver((mutations) => {
      mutations.forEach((mutation) => {
        mutation.addedNodes.forEach((node) => {
          if (node.nodeType === 1) {
            if (node.matches && node.matches(".product-preview-video")) {
              setupProductPreviewVideo(node);
            } else if (node.querySelectorAll) {
              window.initProductPreviewVideos(node);
            }
          }
        });
      });
    });
    dynamicObserver.observe(document.body, { childList: true, subtree: true });
  }

  // =========================================================================
  // 5. PHASE 3 — PHONE BRAND & MODEL SELECTION CASCADE
  // =========================================================================
  const brandSelect = $("brandSelect");
  const modelSelect = $("modelSelect");
  const modelFilterWrap = $("modelFilterWrap");
  const modelSearchFilter = $("modelSearchFilter");
  const clearFilterBtn = $("clearFilterBtn");
  const modelCountHint = $("modelCountHint");

  let cachedModelsCatalogue = null;
  let activeBrandModels = [];

  // Helper: Format byte sizes into readable string
  function formatBytes(bytes) {
    if (bytes >= 1048576) {
      return (bytes / 1048576).toFixed(1) + " MB";
    } else if (bytes >= 1024) {
      return Math.round(bytes / 1024) + " KB";
    }
    return bytes + " B";
  }

  // Fetch models from project data directory (prefers models-v2.json)
  async function loadModelsCatalogue() {
    if (cachedModelsCatalogue) {
      return cachedModelsCatalogue;
    }
    try {
      let response = await fetch("data/models-v2.json");
      if (!response.ok) {
        response = await fetch("data/models.json");
      }
      if (!response.ok) {
        throw new Error(`HTTP ${response.status} loading models`);
      }
      cachedModelsCatalogue = await response.json();
      return cachedModelsCatalogue;
    } catch (err) {
      console.error("Failed to load phone models dataset:", err);
      return {};
    }
  }

  // Render models into modelSelect with optional text filter
  function renderModelOptions(models, selectedValue = "", filterTerm = "") {
    if (!modelSelect) return;

    modelSelect.innerHTML = "";

    const cleanFilter = filterTerm.trim().toLowerCase();
    const filtered = cleanFilter
      ? models.filter((m) => m.toLowerCase().includes(cleanFilter))
      : models;

    if (filtered.length === 0) {
      const opt = document.createElement("option");
      opt.value = "";
      opt.textContent = cleanFilter
        ? `No models matching "${filterTerm}"`
        : "No models available for this brand";
      modelSelect.appendChild(opt);
      modelSelect.disabled = true;
      if (modelCountHint) {
        modelCountHint.textContent = `0 models found matching "${filterTerm}"`;
      }
      return;
    }

    // Default placeholder option
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = `— Select Phone Model (${filtered.length} available) —`;
    modelSelect.appendChild(placeholder);

    filtered.forEach((modelName) => {
      const opt = document.createElement("option");
      opt.value = modelName;
      opt.textContent = modelName;
      if (selectedValue && modelName.toLowerCase() === selectedValue.toLowerCase()) {
        opt.selected = true;
      }
      modelSelect.appendChild(opt);
    });

    modelSelect.disabled = false;

    if (modelCountHint) {
      modelCountHint.textContent = cleanFilter
        ? `Showing ${filtered.length} matching of ${models.length} total models`
        : `Showing all ${models.length} verified phone models`;
    }
  }

  // Handle Brand Change
  async function handleBrandSelection(brandName, preselectedModel = "") {
    if (!modelSelect) return;

    if (!brandName) {
      modelSelect.innerHTML = '<option value="">— Select a brand first —</option>';
      modelSelect.disabled = true;
      if (modelFilterWrap) modelFilterWrap.style.display = "none";
      if (modelCountHint) modelCountHint.textContent = "Select brand to load compatible models";
      activeBrandModels = [];
      return;
    }

    if (modelCountHint) modelCountHint.textContent = "Loading compatible phone models...";

    const allModels = await loadModelsCatalogue();
    activeBrandModels = Array.isArray(allModels[brandName]) ? allModels[brandName] : [];

    if (activeBrandModels.length > 0) {
      renderModelOptions(activeBrandModels, preselectedModel);
      if (modelFilterWrap) {
        modelFilterWrap.style.display = "block";
      }
      if (modelSearchFilter) {
        modelSearchFilter.value = "";
      }
      if (clearFilterBtn) {
        clearFilterBtn.style.display = "none";
      }
    } else {
      modelSelect.innerHTML = `<option value="">— No models listed for ${brandName} —</option>`;
      modelSelect.disabled = true;
      if (modelFilterWrap) modelFilterWrap.style.display = "none";
      if (modelCountHint) modelCountHint.textContent = `No models available for ${brandName}`;
    }
  }

  if (brandSelect && modelSelect) {
    brandSelect.addEventListener("change", (e) => {
      handleBrandSelection(e.target.value);
    });

    // Handle Quick Model Filter Search
    if (modelSearchFilter) {
      modelSearchFilter.addEventListener("input", (e) => {
        const val = e.target.value;
        if (clearFilterBtn) {
          clearFilterBtn.style.display = val ? "inline-block" : "none";
        }
        renderModelOptions(activeBrandModels, modelSelect.value, val);
      });
    }

    if (clearFilterBtn) {
      clearFilterBtn.addEventListener("click", () => {
        modelSearchFilter.value = "";
        clearFilterBtn.style.display = "none";
        renderModelOptions(activeBrandModels, modelSelect.value);
        modelSearchFilter.focus();
      });
    }

    // Auto-initialize if a brand was already preselected (e.g. edit mode or validation redirect)
    if (brandSelect.value) {
      const initialModel = modelSelect.getAttribute("data-initial-model") || "";
      handleBrandSelection(brandSelect.value, initialModel);
    }
  }

  // =========================================================================
  // 6. PHASE 3 — PHOTO UPLOAD & DIRECT PREVIEW (No crop, no mockup)
  // =========================================================================
  const photoInput = $("photoInput");
  const photoDropzone = $("photoDropzone");
  const photoPreviewCard = $("photoPreviewCard");
  const photoPreviewImg = $("photoPreviewImg");
  const photoFileName = $("photoFileName");
  const photoFileSize = $("photoFileSize");
  const removePhotoBtn = $("removePhotoBtn");
  const dropzonePrompt = $("dropzonePrompt");
  const keepExistingPhotoInput = $("keepExistingPhotoInput");
  const editPhotoNotice = $("editPhotoNotice");
  const previewBadge = $("previewBadge");
  const customizationForm = $("customizationForm");

  const MAX_FILE_SIZE = 10 * 1024 * 1024; // 10 Megabytes
  const ALLOWED_MIME_TYPES = ["image/jpeg", "image/png", "image/webp"];
  const ALLOWED_EXTENSIONS = ["jpg", "jpeg", "png", "webp"];

  function validateSelectedFile(file) {
    if (!file) return false;

    // Check size limit
    if (file.size > MAX_FILE_SIZE) {
      alert(`The photo "${file.name}" is ${formatBytes(file.size)}, which exceeds the 10 MB maximum limit. Please select a smaller photo.`);
      return false;
    }

    // Check extension
    const ext = file.name.split(".").pop().toLowerCase();
    if (!ALLOWED_EXTENSIONS.includes(ext)) {
      alert(`Unsupported file format (.${ext}). Please upload a JPG, PNG, or WEBP image.`);
      return false;
    }

    // Check MIME type if provided by browser
    if (file.type && !ALLOWED_MIME_TYPES.includes(file.type)) {
      alert(`Invalid image type (${file.type}). Only JPG, PNG, and WEBP images are supported.`);
      return false;
    }

    return true;
  }

  let bufferedProductPhotoBlob = null;
  let bufferedProductPhotoName = "";
  let isSubmittingProductForm = false;

  function displayFilePreview(file) {
    if (!file || !validateSelectedFile(file)) {
      if (photoInput) photoInput.value = "";
      bufferedProductPhotoBlob = null;
      bufferedProductPhotoName = "";
      return;
    }

    bufferedProductPhotoBlob = null;
    bufferedProductPhotoName = file.name || "custom-photo.jpg";
    if (typeof file.arrayBuffer === "function") {
      file.arrayBuffer().then((buf) => {
        bufferedProductPhotoBlob = new Blob([buf], { type: file.type || "image/jpeg" });
      }).catch(() => {
        bufferedProductPhotoBlob = null;
      });
    }

    const reader = new FileReader();
    reader.onload = function (e) {
      if (photoPreviewImg) {
        photoPreviewImg.src = e.target.result;
      }
      if (photoFileName) {
        photoFileName.textContent = file.name;
      }
      if (photoFileSize) {
        photoFileSize.textContent = formatBytes(file.size);
      }
      if (photoPreviewCard) {
        photoPreviewCard.style.display = "block";
      }
      if (previewBadge) {
        previewBadge.textContent = "New Photo Ready for Cover";
      }
      if (keepExistingPhotoInput) {
        // Customer chose a new replacement photo
        keepExistingPhotoInput.value = "0";
      }
      if (editPhotoNotice) {
        editPhotoNotice.style.display = "none";
      }
    };
    reader.readAsDataURL(file);
  }

  // Trigger file dialog on dropzone click
  if (photoDropzone && photoInput) {
    photoDropzone.addEventListener("click", () => {
      photoInput.click();
    });

    // Keyboard accessibility for dropzone
    photoDropzone.addEventListener("keydown", (e) => {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        photoInput.click();
      }
    });

    // Drag-and-drop event handlers
    ["dragenter", "dragover"].forEach((eventName) => {
      photoDropzone.addEventListener(eventName, (e) => {
        e.preventDefault();
        e.stopPropagation();
        photoDropzone.classList.add("drag-over");
      });
    });

    ["dragleave", "dragend", "drop"].forEach((eventName) => {
      photoDropzone.addEventListener(eventName, (e) => {
        e.preventDefault();
        e.stopPropagation();
        photoDropzone.classList.remove("drag-over");
      });
    });

    photoDropzone.addEventListener("drop", (e) => {
      const dt = e.dataTransfer;
      if (dt && dt.files && dt.files.length > 0) {
        const file = dt.files[0];
        photoInput.files = dt.files;
        displayFilePreview(file);
      }
    });

    // File input change
    photoInput.addEventListener("change", (e) => {
      if (e.target.files && e.target.files.length > 0) {
        displayFilePreview(e.target.files[0]);
      }
    });
  }

  // Remove photo action
  if (removePhotoBtn) {
    removePhotoBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      if (photoInput) photoInput.value = "";
      bufferedProductPhotoBlob = null;
      bufferedProductPhotoName = "";
      if (photoPreviewImg) photoPreviewImg.src = "";
      if (photoFileName) photoFileName.textContent = "";
      if (photoFileSize) photoFileSize.textContent = "";
      if (photoPreviewCard) photoPreviewCard.style.display = "none";

      if (keepExistingPhotoInput) {
        // If editing, clearing means customer deliberately removed the existing photo
        keepExistingPhotoInput.value = "0";
      }
    });
  }

  // Customization Form Client Validation & Buffered Upload Submission
  if (customizationForm) {
    customizationForm.addEventListener("submit", async (e) => {
      if (brandSelect && !brandSelect.value) {
        e.preventDefault();
        alert("Please select your phone brand.");
        brandSelect.focus();
        return;
      }

      if (modelSelect && !modelSelect.value) {
        e.preventDefault();
        alert("Please select your phone model.");
        modelSelect.focus();
        return;
      }

      const liveFile = (photoInput && photoInput.files && photoInput.files.length > 0) ? photoInput.files[0] : null;
      const hasSelectedFile = Boolean(bufferedProductPhotoBlob || liveFile);
      const isKeepingPhoto = keepExistingPhotoInput && keepExistingPhotoInput.value === "1";

      if (!hasSelectedFile && !isKeepingPhoto) {
        e.preventDefault();
        alert("Please upload a photo for your custom cover (JPG, PNG, or WEBP up to 10 MB).");
        if (photoDropzone) {
          photoDropzone.scrollIntoView({ behavior: "smooth", block: "center" });
          photoDropzone.focus();
        }
        return;
      }

      if (hasSelectedFile) {
        e.preventDefault();
        if (isSubmittingProductForm) return;
        isSubmittingProductForm = true;

        const submitBtn = customizationForm.querySelector('button[type="submit"]');
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.setAttribute("aria-busy", "true");
        }
        if (window.PrintcasyLoader) {
          window.PrintcasyLoader.show({
            text: "Personalizing your cover & uploading photo...",
            timeout: 30000
          });
        }

        try {
          let uploadBlob = bufferedProductPhotoBlob;
          let uploadName = bufferedProductPhotoName || (liveFile ? liveFile.name : "custom-photo.jpg");
          if (!uploadBlob && liveFile) {
            if (typeof liveFile.arrayBuffer === "function") {
              const buf = await liveFile.arrayBuffer();
              uploadBlob = new Blob([buf], { type: liveFile.type || "image/jpeg" });
            } else {
              uploadBlob = liveFile;
            }
          }

          const fd = new FormData(customizationForm);
          fd.set("photo", uploadBlob, uploadName);

          const resp = await fetch(customizationForm.getAttribute("action") || "add-to-cart.php", {
            method: "POST",
            body: fd,
            credentials: "same-origin",
            headers: {
              "Accept": "application/json",
              "X-Requested-With": "XMLHttpRequest"
            }
          });

          const rawText = await resp.text();
          let data = null;
          try {
            data = rawText ? JSON.parse(rawText) : null;
          } catch (parseErr) {
            data = null;
          }

          if (!resp.ok || !data || data.ok !== true) {
            const serverErr = (data && typeof data.error === "string" && data.error.trim())
              ? data.error.trim()
              : ("Server returned HTTP " + resp.status);
            throw new Error(serverErr);
          }

          const redirectTarget = (typeof data.redirect === "string") ? data.redirect.trim() : "";
          const isSafeLocalRedirect = redirectTarget !== ""
            && !/^[a-zA-Z][a-zA-Z0-9+.-]*:/.test(redirectTarget)
            && !redirectTarget.startsWith("//");
          if (!isSafeLocalRedirect) {
            throw new Error("Unexpected server response. Please refresh and check your cart.");
          }

          window.location.href = redirectTarget;
          return;
        } catch (err) {
          isSubmittingProductForm = false;
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.removeAttribute("aria-busy");
          }
          if (window.PrintcasyLoader) {
            window.PrintcasyLoader.hide();
          }
          alert(err && err.message ? err.message : "Upload failed due to a network error. Please try again.");
        }
      }
    });
  }

  // =========================================================================
  // 7. DYNAMIC COPYRIGHT YEAR
  // =========================================================================
  const yearEl = $("year");
  if (yearEl) {
    yearEl.textContent = String(new Date().getFullYear());
  }

  // =========================================================================
  // 8. UNIFIED LIVE SEARCH AUTOCOMPLETE (HERO & HEADER)
  // =========================================================================
  function setupLiveSearch(inputId, resultsId, clearBtnId) {
    const input = $(inputId);
    const results = $(resultsId);
    const clearBtn = $(clearBtnId);
    if (!input || !results) return;

    let debounceTimer = null;
    let selectedIndex = -1;

    function hideResults() {
      results.style.display = "none";
      results.innerHTML = "";
      selectedIndex = -1;
    }

    function renderResults(data) {
      const brands = data.brands || [];
      const models = data.models || [];

      if (brands.length === 0 && models.length === 0) {
        results.innerHTML = `
          <div class="suggestion-no-results">
            No matching brands or phone models found.
          </div>
        `;
        results.style.display = "block";
        return;
      }

      let html = "";

      if (brands.length > 0) {
        html += `<div class="search-section-label">Phone Brands (${brands.length})</div>`;
        brands.forEach((b) => {
          const logoHtml = b.logo
            ? `<img src="${b.logo}" alt="${b.name}" class="suggestion-logo-img">`
            : `<span class="suggestion-avatar-fallback">${b.name.substring(0, 2)}</span>`;
          const count = b.model_count !== undefined ? b.model_count : (b.models_count || 0);
          html += `
            <a href="${b.url}" class="search-suggestion-item suggestion-brand-item" role="option">
              <div class="suggestion-icon-wrap">${logoHtml}</div>
              <div class="suggestion-info">
                <span class="suggestion-title">${b.name}</span>
                <span class="suggestion-meta">${count} ${count === 1 ? 'Model' : 'Models'}</span>
              </div>
              <span class="suggestion-badge">Brand</span>
            </a>
          `;
        });
      }

      if (models.length > 0) {
        html += `<div class="search-section-label">Compatible Phone Models (${models.length})</div>`;
        models.forEach((m) => {
          const modelName = m.name || m.model || '';
          html += `
            <a href="${m.url}" class="search-suggestion-item suggestion-model-item" role="option">
              <div class="suggestion-icon-wrap">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>
              </div>
              <div class="suggestion-info">
                <span class="suggestion-title">${modelName}</span>
                <span class="suggestion-meta">${m.brand} • Precision Fit</span>
              </div>
              <span class="suggestion-badge">View Covers →</span>
            </a>
          `;
        });
      }

      results.innerHTML = html;
      results.style.display = "block";
      selectedIndex = -1;
    }

    input.addEventListener("input", () => {
      const query = input.value.trim();

      if (clearBtn) {
        clearBtn.style.display = query.length > 0 ? "block" : "none";
      }

      clearTimeout(debounceTimer);
      if (query.length < 2) {
        hideResults();
        return;
      }

      debounceTimer = setTimeout(() => {
        // When on models.php, the single header search bar directly filters the models grid on the page
        if (document.getElementById("modelsGrid")) {
          hideResults();
          return;
        }

        fetch(`api-search.php?q=${encodeURIComponent(query)}`)
          .then((res) => res.json())
          .then((data) => {
            if (data.status === "success") {
              renderResults(data);
            } else {
              hideResults();
            }
          })
          .catch((err) => {
            console.debug("Search error:", err);
            hideResults();
          });
      }, 200);
    });

    if (clearBtn) {
      clearBtn.addEventListener("click", () => {
        input.value = "";
        clearBtn.style.display = "none";
        hideResults();
        input.focus();
      });
    }

    // Keyboard navigation (ArrowDown, ArrowUp, Enter, Escape)
    input.addEventListener("keydown", (e) => {
      const items = results.querySelectorAll(".search-suggestion-item");
      if (items.length === 0 || results.style.display === "none") return;

      if (e.key === "ArrowDown") {
        e.preventDefault();
        selectedIndex = (selectedIndex + 1) % items.length;
        items.forEach((item, idx) => {
          item.classList.toggle("highlighted", idx === selectedIndex);
        });
        if (items[selectedIndex]) items[selectedIndex].scrollIntoView({ block: "nearest" });
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        selectedIndex = (selectedIndex - 1 + items.length) % items.length;
        items.forEach((item, idx) => {
          item.classList.toggle("highlighted", idx === selectedIndex);
        });
        if (items[selectedIndex]) items[selectedIndex].scrollIntoView({ block: "nearest" });
      } else if (e.key === "Enter" && selectedIndex >= 0 && items[selectedIndex]) {
        e.preventDefault();
        items[selectedIndex].click();
      } else if (e.key === "Escape") {
        hideResults();
      }
    });

    // Close on click outside
    document.addEventListener("click", (e) => {
      if (!input.contains(e.target) && !results.contains(e.target)) {
        hideResults();
      }
    });
  }

  // Initialize live search on hero and header
  setupLiveSearch("heroPhoneSearch", "heroSearchResults", "heroClearBtn");
  setupLiveSearch("headerSearchInput", "headerSearchResults", "headerClearBtn");
  setupLiveSearch("mobileSearchInput", "mobileSearchResults", null);

  // =========================================================================
  // 9. CLIENT-SIDE ALL BRANDS FILTER (HOMEPAGE)
  // =========================================================================
  const brandsFilterInput = $("brandsFilterInput");
  const clearBrandsFilterBtn = $("clearBrandsFilterBtn");
  const allBrandsGrid = $("allBrandsGrid");
  const brandCountLabel = $("brandCountLabel");
  const noBrandsMatched = $("noBrandsMatched");

  if (brandsFilterInput && allBrandsGrid) {
    const brandCards = allBrandsGrid.querySelectorAll(".compact-brand-card");
    const totalBrands = brandCards.length;

    brandsFilterInput.addEventListener("input", () => {
      const filter = brandsFilterInput.value.trim().toLowerCase();
      let matchedCount = 0;

      if (clearBrandsFilterBtn) {
        clearBrandsFilterBtn.style.display = filter.length > 0 ? "inline-block" : "none";
      }

      brandCards.forEach((card) => {
        const brand = card.getAttribute("data-brand") || "";
        if (filter === "" || brand.includes(filter)) {
          card.style.display = "flex";
          matchedCount++;
        } else {
          card.style.display = "none";
        }
      });

      if (brandCountLabel) {
        brandCountLabel.textContent = filter === ""
          ? `Showing all ${totalBrands} brands`
          : `Showing ${matchedCount} of ${totalBrands} brands`;
      }

      if (noBrandsMatched) {
        noBrandsMatched.style.display = matchedCount === 0 ? "block" : "none";
      }
    });

    if (clearBrandsFilterBtn) {
      clearBrandsFilterBtn.addEventListener("click", () => {
        brandsFilterInput.value = "";
        clearBrandsFilterBtn.style.display = "none";
        brandCards.forEach((c) => (c.style.display = "flex"));
        if (brandCountLabel) brandCountLabel.textContent = `Showing all ${totalBrands} brands`;
        if (noBrandsMatched) noBrandsMatched.style.display = "none";
        brandsFilterInput.focus();
      });
    }
  }

  // =========================================================================
  // 10. UNIFIED HEADER SEARCH MODEL FILTER (models.php)
  // =========================================================================
  const modelsGrid = $("modelsGrid");

  if (modelsGrid) {
    const modelCards = Array.from(modelsGrid.querySelectorAll(".model-card"));
    const modelsEmptyState = $("modelsEmptyState");
    const emptySearchTerm = $("emptySearchTerm");
    const resetModelSearchBtn = $("resetModelSearchBtn");
    const headerSearchInput = $("headerSearchInput");
    const mobileSearchInput = $("mobileSearchInput");
    const headerClearBtn = $("headerClearBtn");

    function filterModelsGrid(query) {
      const q = (query || "").trim().toLowerCase();
      let matchCount = 0;

      modelCards.forEach((card) => {
        const modelName = card.getAttribute("data-model") || "";
        const rawModel = (card.getAttribute("data-raw-model") || "").toLowerCase();
        if (q === "" || modelName.includes(q) || rawModel.includes(q)) {
          card.style.display = "flex";
          matchCount++;
        } else {
          card.style.display = "none";
        }
      });

      if (headerClearBtn) {
        headerClearBtn.style.display = q.length > 0 ? "block" : "none";
      }

      if (modelsEmptyState) {
        if (matchCount === 0 && q !== "") {
          modelsEmptyState.style.display = "block";
          if (emptySearchTerm) {
            emptySearchTerm.textContent = query.trim();
          }
        } else {
          modelsEmptyState.style.display = "none";
        }
      }
    }

    // Connect Desktop Header Search to Instant Model Filtering
    if (headerSearchInput) {
      headerSearchInput.addEventListener("input", () => {
        filterModelsGrid(headerSearchInput.value);
      });
      // Keyboard Escape clears filter
      headerSearchInput.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && headerSearchInput.value !== "") {
          headerSearchInput.value = "";
          filterModelsGrid("");
          if (headerClearBtn) headerClearBtn.style.display = "none";
          e.preventDefault();
        }
      });
      if (headerSearchInput.value.trim() !== "") {
        filterModelsGrid(headerSearchInput.value);
      }
    }

    // Connect Mobile Header Search to Instant Model Filtering
    if (mobileSearchInput) {
      mobileSearchInput.addEventListener("input", () => {
        filterModelsGrid(mobileSearchInput.value);
      });
      mobileSearchInput.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && mobileSearchInput.value !== "") {
          mobileSearchInput.value = "";
          filterModelsGrid("");
          e.preventDefault();
        }
      });
      if (mobileSearchInput.value.trim() !== "" && (!headerSearchInput || headerSearchInput.value === "")) {
        filterModelsGrid(mobileSearchInput.value);
      }
    }

    // Header Clear Button clears filter and restores all cards
    if (headerClearBtn) {
      headerClearBtn.addEventListener("click", () => {
        if (headerSearchInput) headerSearchInput.value = "";
        if (mobileSearchInput) mobileSearchInput.value = "";
        headerClearBtn.style.display = "none";
        filterModelsGrid("");
        if (headerSearchInput) headerSearchInput.focus();
      });
    }

    // Reset Button in Empty State
    if (resetModelSearchBtn) {
      resetModelSearchBtn.addEventListener("click", () => {
        if (headerSearchInput) headerSearchInput.value = "";
        if (mobileSearchInput) mobileSearchInput.value = "";
        if (headerClearBtn) headerClearBtn.style.display = "none";
        filterModelsGrid("");
        if (headerSearchInput) headerSearchInput.focus();
      });
    }

    // Model card click persists selection
    modelCards.forEach((card) => {
      card.addEventListener("click", () => {
        const brand = card.getAttribute("data-brand");
        const rawModel = card.getAttribute("data-raw-model") || card.querySelector(".model-name-title")?.textContent?.trim();
        if (brand && rawModel && window.PrintcasyPhoneSelector && typeof window.PrintcasyPhoneSelector.savePhoneSelection === "function") {
          window.PrintcasyPhoneSelector.savePhoneSelection(brand, rawModel);
        } else if (brand && rawModel) {
          try {
            localStorage.setItem("printcasy_selected_phone", JSON.stringify({
              brand: brand,
              model: rawModel,
              selectedAt: new Date().toISOString()
            }));
          } catch(e) {}
        }
      });
    });
  }

  // =========================================================================
  // 11. MATERIAL FILTER PILLS (covers.php)
  // =========================================================================
  const filterPills = document.querySelectorAll(".covers-filter-pills .filter-pill");
  const coverCards = document.querySelectorAll(".cover-item-card");

  if (filterPills.length > 0 && coverCards.length > 0) {
    filterPills.forEach((pill) => {
      pill.addEventListener("click", () => {
        filterPills.forEach((p) => {
          p.classList.remove("active");
          p.setAttribute("aria-selected", "false");
        });
        pill.classList.add("active");
        pill.setAttribute("aria-selected", "true");

        const filter = pill.getAttribute("data-filter") || "all";

        coverCards.forEach((card) => {
          if (filter === "all" || card.classList.contains(filter)) {
            card.style.display = "flex";
          } else {
            card.style.display = "none";
          }
        });
      });
    });
  }
});
