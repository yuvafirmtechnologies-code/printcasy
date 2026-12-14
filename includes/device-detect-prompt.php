<?php
/**
 * PRINTCASY - Smart Device Detection Modal Popup
 *
 * Appears dynamically as a centered popup modal when automatic device detection
 * identifies the visitor's smartphone on the homepage.
 */
?>
<div class="device-detect-modal-wrap" id="deviceDetectPrompt" role="dialog" aria-modal="true" aria-labelledby="detectModalHeading" aria-describedby="detectModalDesc" style="display: none;">
  <!-- Backdrop Overlay -->
  <div class="detect-modal-backdrop" id="detectModalBackdrop"></div>

  <!-- Modal Dialog Card -->
  <div class="detect-modal-card">
    <!-- Close Button -->
    <button type="button" class="btn-detect-close" id="dismissDetectedBtn" aria-label="Close dialog">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="18" y1="6" x2="6" y2="18"></line>
        <line x1="6" y1="6" x2="18" y2="18"></line>
      </svg>
    </button>

    <!-- Top Visual / Phone Illustration -->
    <div class="detect-modal-visual">
      <div class="detect-visual-glow" aria-hidden="true"></div>
      <div class="detect-phone-badge">
        <svg class="detect-phone-svg" viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <rect x="5" y="2" width="14" height="20" rx="3" ry="3"></rect>
          <line x1="12" y1="18" x2="12.01" y2="18"></line>
          <line x1="9" y1="5" x2="15" y2="5"></line>
        </svg>
        <span class="detect-status-dot" aria-hidden="true"></span>
      </div>
    </div>

    <!-- Modal Content -->
    <div class="detect-modal-content">
      <h3 class="detect-modal-heading" id="detectModalHeading">We've detected your phone!</h3>
      <p class="detect-modal-desc" id="detectModalDesc">We'll show you covers perfectly compatible with your device.</p>

      <!-- Prominent Detected Device Card -->
      <div class="detect-device-preview">
        <div class="detect-device-icon-col">
          <div class="detect-device-minibadge">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="6" y="2" width="12" height="20" rx="2.5"></rect>
              <line x1="11" y1="18" x2="13" y2="18"></line>
            </svg>
          </div>
        </div>
        <div class="detect-device-info-col">
          <span class="detect-brand-pill" id="detectPromptBrandText">Detected Phone</span>
          <strong class="detect-model-title" id="detectPromptModelText">Detecting...</strong>
        </div>
        <div class="detect-fit-col">
          <span class="detect-guarantee-pill">
            <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
            100% Fit
          </span>
        </div>
      </div>
    </div>

    <!-- Actions -->
    <div class="detect-modal-actions">
      <button type="button" class="btn-detect-primary" id="confirmDetectedBtn">
        <span>Explore Compatible Covers</span>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <line x1="5" y1="12" x2="19" y2="12"></line>
          <polyline points="12 5 19 12 12 19"></polyline>
        </svg>
      </button>
      <button type="button" class="btn-detect-secondary" id="changeDetectedBtn">
        Change Model
      </button>
    </div>
  </div>
</div>
