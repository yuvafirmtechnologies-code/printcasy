<?php
/**
 * PRINTCASY - Admin Website Content, Branding, WhatsApp & Instagram Manager
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: content.php');
        exit;
    }

    $fields = [
        'store_name', 'store_tagline', 'hero_kicker', 'hero_title', 'hero_subtitle',
        'hero_cta_text', 'hero_cta_link', 'footer_copyright',
        'whatsapp_number', 'whatsapp_default_message', 'instagram_url',
        'contact_phone', 'contact_email', 'store_address',
    ];
    foreach ($fields as $f) {
        if (isset($_POST[$f])) {
            update_store_setting($f, trim((string) $_POST[$f]));
        }
    }
    update_store_setting('feature_whatsapp_mobile', !empty($_POST['feature_whatsapp_mobile']) ? '1' : '0');
    update_store_setting('feature_whatsapp_desktop', !empty($_POST['feature_whatsapp_desktop']) ? '1' : '0');

    log_admin_audit('website_content_updated', 'settings', 'content', 'Updated homepage, footer, WhatsApp, and Instagram content');
    set_admin_flash('success', 'Website content & social links updated.');
    header('Location: content.php');
    exit;
}

$s = get_all_site_settings(true);
$pageTitle = 'Website Content — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Website Content, WhatsApp &amp; Instagram</h1>
    <p>Edit homepage hero text, footer copyright, WhatsApp contact settings, and Instagram URL.</p>
  </div>
</div>

<form method="POST" action="content.php" class="form-grid" style="max-width: 860px; gap: 1.25rem;">
  <?= admin_csrf_field() ?>

  <div class="admin-card">
    <div class="admin-card-header"><h2 class="admin-card-title">Homepage Hero &amp; Branding</h2></div>
    <div class="admin-card-body form-grid">
      <div class="form-row-2col">
        <div class="form-group">
          <label for="store_name" class="form-label">Store Name</label>
          <input type="text" id="store_name" name="store_name" class="form-input" value="<?= e($s['store_name']) ?>">
        </div>
        <div class="form-group">
          <label for="store_tagline" class="form-label">Tagline</label>
          <input type="text" id="store_tagline" name="store_tagline" class="form-input" value="<?= e($s['store_tagline']) ?>">
        </div>
      </div>
      <div class="form-group">
        <label for="hero_kicker" class="form-label">Hero Kicker</label>
        <input type="text" id="hero_kicker" name="hero_kicker" class="form-input" value="<?= e($s['hero_kicker']) ?>">
      </div>
      <div class="form-group">
        <label for="hero_title" class="form-label">Hero Heading</label>
        <input type="text" id="hero_title" name="hero_title" class="form-input" value="<?= e($s['hero_title']) ?>">
      </div>
      <div class="form-group">
        <label for="hero_subtitle" class="form-label">Hero Subtitle</label>
        <textarea id="hero_subtitle" name="hero_subtitle" rows="2" class="form-input"><?= e($s['hero_subtitle']) ?></textarea>
      </div>
      <div class="form-row-2col">
        <div class="form-group">
          <label for="hero_cta_text" class="form-label">CTA Button Label</label>
          <input type="text" id="hero_cta_text" name="hero_cta_text" class="form-input" value="<?= e($s['hero_cta_text']) ?>">
        </div>
        <div class="form-group">
          <label for="hero_cta_link" class="form-label">CTA Button Link</label>
          <input type="text" id="hero_cta_link" name="hero_cta_link" class="form-input" value="<?= e($s['hero_cta_link']) ?>">
        </div>
      </div>
      <div class="form-group">
        <label for="footer_copyright" class="form-label">Footer Copyright Text</label>
        <input type="text" id="footer_copyright" name="footer_copyright" class="form-input" value="<?= e($s['footer_copyright']) ?>">
      </div>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header"><h2 class="admin-card-title">WhatsApp &amp; Instagram Settings</h2></div>
    <div class="admin-card-body form-grid">
      <div class="form-row-2col">
        <div class="form-group">
          <label for="whatsapp_number" class="form-label">WhatsApp Number (with country code, digits only)</label>
          <input type="text" id="whatsapp_number" name="whatsapp_number" class="form-input" value="<?= e($s['whatsapp_number']) ?>">
        </div>
        <div class="form-group">
          <label for="instagram_url" class="form-label">Instagram Profile URL</label>
          <input type="url" id="instagram_url" name="instagram_url" class="form-input" value="<?= e($s['instagram_url']) ?>">
        </div>
      </div>
      <div class="form-group">
        <label for="whatsapp_default_message" class="form-label">Default WhatsApp Enquiry Message</label>
        <input type="text" id="whatsapp_default_message" name="whatsapp_default_message" class="form-input" value="<?= e($s['whatsapp_default_message']) ?>">
      </div>
      <div style="display: flex; gap: 1.5rem; flex-wrap: wrap;">
        <label class="admin-toggle">
          <input type="checkbox" name="feature_whatsapp_mobile" value="1" <?= is_feature_enabled('feature_whatsapp_mobile', true) ? 'checked' : '' ?>>
          <span class="admin-toggle-track"></span>
          <span>Show Floating WhatsApp on Mobile</span>
        </label>
        <label class="admin-toggle">
          <input type="checkbox" name="feature_whatsapp_desktop" value="1" <?= is_feature_enabled('feature_whatsapp_desktop', true) ? 'checked' : '' ?>>
          <span class="admin-toggle-track"></span>
          <span>Show Floating WhatsApp on Desktop</span>
        </label>
      </div>
    </div>
  </div>

  <div style="display: flex; justify-content: flex-end;">
    <button type="submit" class="admin-btn admin-btn-primary">Save Website Content</button>
  </div>
</form>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
