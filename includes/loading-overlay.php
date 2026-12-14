<?php
/**
 * PRINTCASY - Premium Animated Phone-Case Customization Loader
 *
 * A reusable, lightweight, accessible loading component featuring:
 * - Central smartphone back cover with precision camera island & UV print shine
 * - Floating creative elements (photo frame, holographic sparkles, color swatches, fit badge)
 *   that smoothly glide toward the phone case creating an authentic customization effect
 * - Official PRINTCASY branding, "YOUR STYLE YOUR CASE" tagline, and dynamic status message
 * - Reduced-motion accessibility, zero blocking of user interactions when inactive, and
 *   automatic failsafe timeouts.
 */
?>
<div id="printcasyLoader" class="printcasy-loader-overlay" role="status" aria-live="polite" aria-atomic="true" aria-hidden="true" style="display: none;">
  <div class="loader-scrim"></div>

  <div class="loader-content-wrap">
    
    <!-- Central Customization Stage -->
    <div class="loader-stage" aria-hidden="true">
      
      <!-- Central Smartphone Back Cover -->
      <div class="loader-phone-wrap">
        <div class="phone-glow-ambient"></div>
        
        <svg class="phone-case-svg" viewBox="0 0 160 300" width="140" height="262" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <!-- Case Body Gradient: Deep Royal Blue to Midnight Metallic -->
            <linearGradient id="caseBodyGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#1e3a8a" />
              <stop offset="35%" stop-color="#1e40af" />
              <stop offset="70%" stop-color="#1d4ed8" />
              <stop offset="100%" stop-color="#0f172a" />
            </linearGradient>

            <!-- Metallic Edge Bevel -->
            <linearGradient id="caseBorderGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#93c5fd" stop-opacity="0.8" />
              <stop offset="30%" stop-color="#3b82f6" stop-opacity="0.4" />
              <stop offset="70%" stop-color="#60a5fa" stop-opacity="0.9" />
              <stop offset="100%" stop-color="#1e3a8a" stop-opacity="0.5" />
            </linearGradient>

            <!-- Camera Bump Island Gradient -->
            <linearGradient id="cameraBumpGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#0f172a" />
              <stop offset="50%" stop-color="#1e293b" />
              <stop offset="100%" stop-color="#090d16" />
            </linearGradient>

            <!-- Lens Optic Gradient -->
            <radialGradient id="lensOpticGrad" cx="35%" cy="35%" r="65%">
              <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.9" />
              <stop offset="25%" stop-color="#1e40af" />
              <stop offset="75%" stop-color="#0b1329" />
              <stop offset="100%" stop-color="#020617" />
            </radialGradient>

            <!-- Lens Bezel Metallic Ring -->
            <linearGradient id="lensBezelGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#e2e8f0" />
              <stop offset="50%" stop-color="#64748b" />
              <stop offset="100%" stop-color="#334155" />
            </linearGradient>

            <!-- Flash Warm LED Gradient -->
            <radialGradient id="flashLedGrad" cx="40%" cy="40%" r="60%">
              <stop offset="0%" stop-color="#fffbeb" />
              <stop offset="40%" stop-color="#fef08a" />
              <stop offset="100%" stop-color="#f59e0b" />
            </radialGradient>

            <!-- UV Print Laser Scan Shimmer Gradient -->
            <linearGradient id="uvPrintSweepGrad" x1="0%" y1="0%" x2="100%" y2="100%">
              <stop offset="0%" stop-color="#38bdf8" stop-opacity="0" />
              <stop offset="45%" stop-color="#38bdf8" stop-opacity="0.15" />
              <stop offset="50%" stop-color="#ffffff" stop-opacity="0.65" />
              <stop offset="55%" stop-color="#60a5fa" stop-opacity="0.25" />
              <stop offset="100%" stop-color="#38bdf8" stop-opacity="0" />
            </linearGradient>

            <!-- Clip Path for the phone body so inner prints and shines stay bounded -->
            <clipPath id="caseBodyClip">
              <rect x="8" y="8" width="144" height="284" rx="28" ry="28" />
            </clipPath>
          </defs>

          <!-- Outer Shell & Shadow Base -->
          <rect x="8" y="8" width="144" height="284" rx="28" ry="28" fill="url(#caseBodyGrad)" stroke="url(#caseBorderGrad)" stroke-width="2.5" />

          <!-- Internal Elements (Clipped inside case) -->
          <g clip-path="url(#caseBodyClip)">
            
            <!-- Subtle Precision Grid / Alignment Pattern on Case -->
            <pattern id="caseGridPattern" width="16" height="16" patternUnits="userSpaceOnUse">
              <path d="M 16 0 L 0 0 0 16" fill="none" stroke="rgba(255,255,255,0.035)" stroke-width="0.75" />
            </pattern>
            <rect x="8" y="8" width="144" height="284" fill="url(#caseGridPattern)" />

            <!-- Case Center Watermark Branding Icon -->
            <g class="case-watermark-group" transform="translate(62, 130)">
              <rect x="0" y="0" width="36" height="36" rx="9" fill="rgba(255, 255, 255, 0.05)" stroke="rgba(255, 255, 255, 0.1)" stroke-width="1" />
              <text x="18" y="25" text-anchor="middle" font-family="'Plus Jakarta Sans', system-ui, sans-serif" font-size="18" font-weight="800" fill="rgba(255, 255, 255, 0.18)">P</text>
            </g>

            <!-- Laser Alignment Marks on Case Surface -->
            <circle cx="80" cy="148" r="42" fill="none" stroke="rgba(56, 189, 248, 0.12)" stroke-width="1" stroke-dasharray="3 4" class="case-pulse-ring" />
            <circle cx="80" cy="148" r="28" fill="none" stroke="rgba(255, 255, 255, 0.08)" stroke-width="0.75" />

            <!-- Custom Printing Target Highlights -->
            <line x1="72" y1="148" x2="88" y2="148" stroke="rgba(56, 189, 248, 0.35)" stroke-width="1" />
            <line x1="80" y1="140" x2="80" y2="156" stroke="rgba(56, 189, 248, 0.35)" stroke-width="1" />

            <!-- UV Laser Printing Wave / Shimmer Beam (Sweeps dynamically) -->
            <rect class="uv-scan-wave" x="-100" y="-100" width="360" height="120" fill="url(#uvPrintSweepGrad)" transform="rotate(-30 80 150)" />

            <!-- Specular Light Reflection / Sleek Sheen Overlay -->
            <path d="M 8 8 Q 110 50 152 292 L 152 8 Z" fill="rgba(255, 255, 255, 0.04)" />
          </g>

          <!-- Triple Camera Island Module (Top Left) -->
          <g class="camera-island-group">
            <!-- Camera Plateau -->
            <rect x="18" y="18" width="56" height="58" rx="16" ry="16" fill="url(#cameraBumpGrad)" stroke="rgba(255, 255, 255, 0.18)" stroke-width="1.2" filter="drop-shadow(0 2px 5px rgba(0,0,0,0.5))" />
            
            <!-- Lens 1 (Top Left) -->
            <circle cx="34" cy="34" r="10.5" fill="url(#lensBezelGrad)" />
            <circle cx="34" cy="34" r="8.5" fill="url(#lensOpticGrad)" />
            <circle cx="32" cy="32" r="2" fill="#ffffff" opacity="0.65" />

            <!-- Lens 2 (Bottom Left) -->
            <circle cx="34" cy="60" r="10.5" fill="url(#lensBezelGrad)" />
            <circle cx="34" cy="60" r="8.5" fill="url(#lensOpticGrad)" />
            <circle cx="32" cy="58" r="2" fill="#ffffff" opacity="0.65" />

            <!-- Lens 3 (Right Center) -->
            <circle cx="58" cy="47" r="10.5" fill="url(#lensBezelGrad)" />
            <circle cx="58" cy="47" r="8.5" fill="url(#lensOpticGrad)" />
            <circle cx="56" cy="45" r="2" fill="#ffffff" opacity="0.65" />

            <!-- LED Flash -->
            <circle cx="58" cy="28" r="4.5" fill="url(#lensBezelGrad)" />
            <circle cx="58" cy="28" r="3.2" fill="url(#flashLedGrad)" />

            <!-- Microphone sensor aperture -->
            <circle cx="58" cy="66" r="1.8" fill="#020617" />
          </g>
        </svg>

        <!-- Laser Target Reticle (Subtle docking cues) -->
        <div class="docking-reticle reticle-photo"></div>
        <div class="docking-reticle reticle-swatch"></div>
        <div class="docking-reticle reticle-badge"></div>
      </div>

      <!-- Floating Creative Elements Constellation -->
      <div class="floating-elements-wrap">
        
        <!-- Element 1: Polaroid / Custom Photo Frame (Top Right -> Docks inwards) -->
        <div class="custom-element element-photo" title="Customer Custom Photo">
          <div class="element-inner photo-badge">
            <div class="photo-thumbnail">
              <svg viewBox="0 0 28 22" width="28" height="22" fill="none" xmlns="http://www.w3.org/2000/svg">
                <rect width="28" height="22" rx="2" fill="#1e293b" />
                <path d="M2 17L9 10L17 18L21 14L26 19H2V17Z" fill="url(#photoLandscapeGrad)" />
                <circle cx="20" cy="6" r="2.5" fill="#facc15" />
                <defs>
                  <linearGradient id="photoLandscapeGrad" x1="0" y1="0" x2="28" y2="22">
                    <stop offset="0%" stop-color="#38bdf8" />
                    <stop offset="100%" stop-color="#ec4899" />
                  </linearGradient>
                </defs>
              </svg>
            </div>
            <div class="photo-caption-line"></div>
          </div>
        </div>

        <!-- Element 2: Precision Star / Holographic Sparkle (Top Left -> Docks inwards) -->
        <div class="custom-element element-sparkle-left" title="Design Shine">
          <div class="element-inner sparkle-badge">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none">
              <path d="M12 0L14.5 9.5L24 12L14.5 14.5L12 24L9.5 14.5L0 12L9.5 9.5L12 0Z" fill="url(#sparkleGoldGrad)" />
              <defs>
                <linearGradient id="sparkleGoldGrad" x1="0" y1="0" x2="24" y2="24">
                  <stop offset="0%" stop-color="#ffffff" />
                  <stop offset="30%" stop-color="#fef08a" />
                  <stop offset="100%" stop-color="#f59e0b" />
                </linearGradient>
              </defs>
            </svg>
          </div>
        </div>

        <!-- Element 3: Vibrant Color Swatch Drops (Mid Left -> Docks inwards) -->
        <div class="custom-element element-color-swatch" title="Vibrant Japanese Inks">
          <div class="element-inner swatch-badge">
            <span class="swatch-dot dot-coral" title="Coral Rose"></span>
            <span class="swatch-dot dot-cyan" title="Cyan Blue"></span>
            <span class="swatch-dot dot-amber" title="Golden Sunset"></span>
          </div>
        </div>

        <!-- Element 4: Lens Cutout Guard Ring (Mid Right -> Docks inwards) -->
        <div class="custom-element element-lens-ring" title="Precision Cutout Fit">
          <div class="element-inner lens-ring-badge">
            <svg viewBox="0 0 32 32" width="28" height="28" fill="none">
              <circle cx="16" cy="16" r="14" stroke="#38bdf8" stroke-width="1.5" stroke-dasharray="3 3" />
              <circle cx="16" cy="16" r="9" stroke="rgba(255,255,255,0.7)" stroke-width="1" />
              <circle cx="16" cy="16" r="4" fill="#38bdf8" opacity="0.8" />
              <path d="M16 2V6M16 26V30M2 16H6M26 16H30" stroke="#38bdf8" stroke-width="1.5" />
            </svg>
          </div>
        </div>

        <!-- Element 5: Premium Badge Sticker ("100% FIT") (Bottom Left -> Docks inwards) -->
        <div class="custom-element element-sticker-pill" title="100% Precision Guarantee">
          <div class="element-inner sticker-pill-badge">
            <span class="sticker-icon">✨</span>
            <span class="sticker-text">100% FIT</span>
          </div>
        </div>

        <!-- Element 6: Dynamic Wave Ribbon (Bottom Right -> Docks inwards) -->
        <div class="custom-element element-wave-ribbon" title="Style Flourish">
          <div class="element-inner wave-badge">
            <svg viewBox="0 0 36 24" width="32" height="20" fill="none">
              <path d="M2 18C10 18 10 6 18 6C26 6 26 18 34 18" stroke="url(#waveRibbonGrad)" stroke-width="3" stroke-linecap="round" />
              <defs>
                <linearGradient id="waveRibbonGrad" x1="0" y1="0" x2="36" y2="0">
                  <stop offset="0%" stop-color="#38bdf8" />
                  <stop offset="50%" stop-color="#60a5fa" />
                  <stop offset="100%" stop-color="#c084fc" />
                </linearGradient>
              </defs>
            </svg>
          </div>
        </div>

      </div>

    </div>

    <!-- Branding & Status Information -->
    <div class="loader-branding">
      
      <!-- PRINTCASY Logo -->
      <div class="loader-logo-row">
        <span class="loader-brand-mark" aria-hidden="true">
          <span class="loader-mark-letter">P</span>
        </span>
        <span class="loader-brand-name">PRINT<span class="loader-brand-accent">CASY</span></span>
      </div>

      <!-- Tagline -->
      <div class="loader-tagline">YOUR STYLE YOUR CASE</div>

      <!-- Luminous Accent Progress Bar -->
      <div class="loader-progress-track" aria-hidden="true">
        <div class="loader-progress-indicator"></div>
      </div>

      <!-- Dynamic Loading Status Message -->
      <div class="loader-message-wrap">
        <p class="loader-message" id="printcasyLoaderMessage">Getting your style ready...</p>
      </div>

    </div>

  </div>
</div>
