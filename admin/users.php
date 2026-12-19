<?php
/**
 * PRINTCASY - Admin Users, Roles & Security Audit
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin']);

$pdo = getDB();
$currentAdmin = get_current_admin();
$roles = ['super_admin', 'admin', 'order_manager', 'product_manager', 'customer_support'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: users.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'create_admin') {
        if (!in_array($currentAdmin['role'] ?? '', ['super_admin', 'admin'], true)) {
            set_admin_flash('error', 'Only Super Admin / Admin can create admin users.');
        } else {
            $username = trim((string) ($_POST['username'] ?? ''));
            $email = trim(strtolower((string) ($_POST['email'] ?? '')));
            $fullName = sanitize_text($_POST['full_name'] ?? '');
            $role = in_array($_POST['role'] ?? '', $roles, true) ? $_POST['role'] : 'order_manager';
            $pass = (string) ($_POST['password'] ?? '');

            if ($role === 'super_admin' && ($currentAdmin['role'] ?? '') !== 'super_admin') {
                set_admin_flash('error', 'Only a Super Admin can create another Super Admin account.');
            } elseif (strlen($username) < 3 || !validate_email($email) || strlen($pass) < 8) {
                set_admin_flash('error', 'Provide valid username (3+ chars), email, and password (8+ chars).');
            } else {
                try {
                    $hash = password_hash($pass, PASSWORD_DEFAULT);
                    $pdo->prepare("INSERT INTO `admins` (`username`, `email`, `password_hash`, `full_name`, `role`, `status`) VALUES (?, ?, ?, ?, ?, 'active')")
                        ->execute([$username, $email, $hash, $fullName ?: $username, $role]);
                    log_admin_audit('admin_user_created', 'admin', $username, "role={$role}");
                    set_admin_flash('success', "Admin user '{$username}' created.");
                } catch (Throwable $e) {
                    set_admin_flash('error', 'Could not create admin user: ' . $e->getMessage());
                }
            }
        }
        header('Location: users.php');
        exit;
    } elseif ($action === 'toggle_admin') {
        $aid = (int) ($_POST['admin_id'] ?? 0);
        if (!in_array($currentAdmin['role'] ?? '', ['super_admin', 'admin'], true)) {
            set_admin_flash('error', 'Only Super Admin / Admin can modify admin accounts.');
        } elseif ($aid > 0 && $aid !== (int) $currentAdmin['id']) {
            $cur = $pdo->prepare("SELECT status, username, role FROM `admins` WHERE id = ?");
            $cur->execute([$aid]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                if (($row['role'] ?? '') === 'super_admin' && ($currentAdmin['role'] ?? '') !== 'super_admin') {
                    set_admin_flash('error', 'Only a Super Admin can modify a Super Admin account.');
                } else {
                    $next = $row['status'] === 'active' ? 'inactive' : 'active';
                    $pdo->prepare("UPDATE `admins` SET status = ? WHERE id = ?")->execute([$next, $aid]);
                    log_admin_audit('admin_user_toggled', 'admin', (string) $aid, "{$row['username']} -> {$next}");
                    set_admin_flash('success', "Admin '{$row['username']}' is now {$next}.");
                }
            }
        } else {
            set_admin_flash('error', 'Cannot deactivate your own active account.');
        }
        header('Location: users.php');
        exit;
    } elseif ($action === 'change_own_password') {
        $curPass = (string) ($_POST['current_password'] ?? '');
        $newPass = (string) ($_POST['new_password'] ?? '');
        $stmt = $pdo->prepare("SELECT password_hash FROM `admins` WHERE id = ?");
        $stmt->execute([(int) $currentAdmin['id']]);
        $hash = (string) $stmt->fetchColumn();
        if (!password_verify($curPass, $hash)) {
            set_admin_flash('error', 'Current password is incorrect.');
        } elseif (strlen($newPass) < 8) {
            set_admin_flash('error', 'New password must be at least 8 characters.');
        } else {
            $pdo->prepare("UPDATE `admins` SET password_hash = ? WHERE id = ?")->execute([password_hash($newPass, PASSWORD_DEFAULT), (int) $currentAdmin['id']]);
            log_admin_audit('admin_password_changed', 'admin', (string) $currentAdmin['id'], 'Self password updated');
            set_admin_flash('success', 'Your password has been updated.');
        }
        header('Location: users.php');
        exit;
    }
}

$admins = $pdo->query("SELECT id, username, email, full_name, role, status, last_login_at, created_at FROM `admins` ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$auditLogs = $pdo->query("SELECT * FROM `admin_audit_logs` ORDER BY id DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Admin Users & Security — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Admin Users &amp; Security</h1>
    <p>Manage administrator accounts, role-based access, passwords, and activity logs.</p>
  </div>
</div>

<div class="admin-grid-2" style="margin-bottom: 1.5rem;">
  <div class="admin-card">
    <div class="admin-card-header"><h2 class="admin-card-title">Create Admin User</h2></div>
    <div class="admin-card-body">
      <form method="POST" action="users.php" class="form-grid">
        <?= admin_csrf_field() ?>
        <input type="hidden" name="action" value="create_admin">
        <div class="form-group"><label class="form-label">Username *</label><input type="text" name="username" class="form-input" required></div>
        <div class="form-group"><label class="form-label">Full Name</label><input type="text" name="full_name" class="form-input"></div>
        <div class="form-group"><label class="form-label">Email *</label><input type="email" name="email" class="form-input" required></div>
        <div class="form-group">
          <label class="form-label">Role</label>
          <select name="role" class="form-select">
            <?php foreach ($roles as $r): ?><option value="<?= e($r) ?>"><?= e($r) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group"><label class="form-label">Password (8+ chars) *</label><input type="password" name="password" class="form-input" minlength="8" required></div>
        <button type="submit" class="admin-btn admin-btn-primary">Create Admin Account</button>
      </form>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header"><h2 class="admin-card-title">Change Your Password</h2></div>
    <div class="admin-card-body">
      <form method="POST" action="users.php" class="form-grid">
        <?= admin_csrf_field() ?>
        <input type="hidden" name="action" value="change_own_password">
        <div class="form-group"><label class="form-label">Current Password *</label><input type="password" name="current_password" class="form-input" required></div>
        <div class="form-group"><label class="form-label">New Password (8+ chars) *</label><input type="password" name="new_password" class="form-input" minlength="8" required></div>
        <button type="submit" class="admin-btn admin-btn-secondary">Update Password</button>
      </form>
    </div>
  </div>
</div>

<div class="admin-card" style="margin-bottom: 1.5rem;">
  <div class="admin-card-header"><h2 class="admin-card-title">Administrator Accounts (<?= count($admins) ?>)</h2></div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead><tr><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Last Login</th><th style="text-align: right;">Action</th></tr></thead>
      <tbody>
        <?php foreach ($admins as $a): ?>
          <tr>
            <td><strong><?= e($a['username']) ?></strong><br><small><?= e($a['full_name']) ?></small></td>
            <td><?= e($a['email']) ?></td>
            <td><code><?= e($a['role']) ?></code></td>
            <td><span class="badge-status status-<?= e($a['status']) ?>"><?= strtoupper(e($a['status'])) ?></span></td>
            <td style="font-size: 0.78rem; color: var(--admin-text-muted);"><?= e($a['last_login_at'] ?: 'Never') ?></td>
            <td style="text-align: right;">
              <?php if ((int) $a['id'] !== (int) $currentAdmin['id']): ?>
                <form method="POST" action="users.php" style="display: inline;">
                  <?= admin_csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_admin">
                  <input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
                  <button type="submit" class="admin-btn admin-btn-secondary admin-btn-sm"><?= $a['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
                </form>
              <?php else: ?>
                <span style="font-size: 0.75rem; color: var(--admin-text-muted);">Current Session</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="admin-card">
  <div class="admin-card-header"><h2 class="admin-card-title">Recent Admin Activity Log</h2></div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead><tr><th>Time</th><th>Admin</th><th>Action</th><th>Entity</th><th>Details</th></tr></thead>
      <tbody>
        <?php if (empty($auditLogs)): ?>
          <tr><td colspan="5" style="text-align: center; padding: 1.5rem; color: var(--admin-text-muted);">No admin audit logs recorded yet.</td></tr>
        <?php else: ?>
          <?php foreach ($auditLogs as $log): ?>
            <tr>
              <td style="font-size: 0.78rem; color: var(--admin-text-muted);"><?= e($log['created_at']) ?></td>
              <td><strong><?= e($log['admin_username']) ?></strong></td>
              <td><code><?= e($log['action']) ?></code></td>
              <td><?= e(($log['entity_type'] ?? '') . ' ' . ($log['entity_id'] ?? '')) ?></td>
              <td style="font-size: 0.8rem;"><?= e($log['details'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
