/**
 * PRINTCASY - Admin Dashboard Client-side Interactivity (Phase 1)
 */

document.addEventListener('DOMContentLoaded', function() {
  // 1. Mobile & Tablet Off-Canvas Sidebar Toggle with Backdrop
  const sidebar = document.querySelector('.admin-sidebar');
  const backdrop = document.getElementById('adminSidebarBackdrop');
  const toggleBtn = document.querySelector('.mobile-menu-toggle');
  const closeSidebarBtn = document.getElementById('sidebarCloseBtn');

  function openSidebar() {
    if (!sidebar) return;
    sidebar.classList.add('open');
    if (backdrop) backdrop.classList.add('active');
    if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'true');
  }

  function closeSidebar() {
    if (!sidebar) return;
    sidebar.classList.remove('open');
    if (backdrop) backdrop.classList.remove('active');
    if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
  }

  if (toggleBtn && sidebar) {
    toggleBtn.addEventListener('click', function() {
      if (sidebar.classList.contains('open')) {
        closeSidebar();
      } else {
        openSidebar();
      }
    });
  }

  if (closeSidebarBtn) {
    closeSidebarBtn.addEventListener('click', closeSidebar);
  }

  if (backdrop) {
    backdrop.addEventListener('click', closeSidebar);
  }

  if (sidebar) {
    sidebar.querySelectorAll('.sidebar-link').forEach(function(link) {
      link.addEventListener('click', function() {
        if (window.innerWidth <= 991) {
          closeSidebar();
        }
      });
    });
  }

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeSidebar();
      document.querySelectorAll('.admin-modal-overlay.active').forEach(function(modal) {
        modal.classList.remove('active');
      });
    }
  });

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

