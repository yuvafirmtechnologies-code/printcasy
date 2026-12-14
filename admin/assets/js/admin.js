/**
 * CoverCraft - Admin Dashboard Client-side Interactivity (Phase 5)
 */

document.addEventListener('DOMContentLoaded', function() {
  // 1. Mobile Sidebar Toggle
  const sidebar = document.querySelector('.admin-sidebar');
  const toggleBtn = document.querySelector('.mobile-menu-toggle');

  if (toggleBtn && sidebar) {
    toggleBtn.addEventListener('click', function() {
      sidebar.classList.toggle('open');
    });

    document.addEventListener('click', function(e) {
      if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
        sidebar.classList.remove('open');
      }
    });
  }

  // 2. Generic Modal Open/Close Triggers
  document.querySelectorAll('[data-modal-target]').forEach(trigger => {
    trigger.addEventListener('click', function(e) {
      e.preventDefault();
      const targetId = this.getAttribute('data-modal-target');
      const modal = document.getElementById(targetId);
      if (modal) {
        modal.classList.add('active');
      }
    });
  });

  document.querySelectorAll('.modal-close-btn, [data-modal-close]').forEach(btn => {
    btn.addEventListener('click', function() {
      const modal = this.closest('.admin-modal-overlay');
      if (modal) {
        modal.classList.remove('active');
      }
    });
  });

  // 3. Auto-generate URL Slug from Product Name
  const productNameInput = document.getElementById('product_name');
  const productSlugInput = document.getElementById('slug');

  if (productNameInput && productSlugInput && !productSlugInput.value) {
    productNameInput.addEventListener('input', function() {
      const slug = this.value
        .toLowerCase()
        .trim()
        .replace(/[^\w\s-]/g, '')
        .replace(/[\s_-]+/g, '-')
        .replace(/^-+|-+$/g, '');
      productSlugInput.value = slug;
    });
  }

  // 4. Safe Delete Confirmation
  document.querySelectorAll('.btn-confirm-delete').forEach(btn => {
    btn.addEventListener('click', function(e) {
      const msg = this.getAttribute('data-confirm-message') || 'Are you sure you want to delete this item? This action cannot be undone.';
      if (!confirm(msg)) {
        e.preventDefault();
      }
    });
  });
});

