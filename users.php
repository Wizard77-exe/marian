<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_cap('manage_users');
$me = current_user();
$page_title = 'User accounts';
$page_crumb = 'Administration';

$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);
$editUser = $editId ? one('SELECT * FROM users WHERE id = ?', [$editId]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $target = one('SELECT * FROM users WHERE id = ?', [$id]);
        if ($target && $id !== (int) $me['id']) {
            $next = $target['status'] === 'active' ? 'inactive' : 'active';
            update_row('users', $id, ['status' => $next]);
            log_audit('update', 'user', $id, ucfirst($next) . ' account “' . $target['username'] . '”.');
            flash('ok', 'Account ' . $next . '.');
        } else {
            flash('error', 'You cannot deactivate your own account.');
        }
        redirect('users.php');
    }

    if ($action === 'save') {
        $id        = (int) ($_POST['id'] ?? 0);
        $fullName  = trim((string) ($_POST['full_name'] ?? ''));
        $username  = strtolower(trim((string) ($_POST['username'] ?? '')));
        $email     = trim((string) ($_POST['email'] ?? ''));
        $role      = (string) ($_POST['role'] ?? ROLE_MANAGER);
        $unitId    = (int) ($_POST['unit_id'] ?? 0) ?: null;
        $password  = (string) ($_POST['password'] ?? '');
        $status    = (string) ($_POST['status'] ?? 'active');

        if (mb_strlen($fullName) < 3) $errors['full_name'] = 'Enter the full name.';
        if (!preg_match('/^[a-z0-9._-]{3,30}$/', $username)) $errors['username'] = 'Use 3–30 lowercase letters, numbers, dots, dashes or underscores.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
        if (!in_array($role, [ROLE_ADMIN, ROLE_MANAGER, ROLE_APPROVER], true)) $errors['role'] = 'Select a valid role.';
        if ($role === ROLE_MANAGER && !$unitId) $errors['unit_id'] = 'Unit content managers must be assigned to a SAS unit.';
        if ($password !== '' && strlen($password) < 8) $errors['password'] = 'Passwords must be at least 8 characters.';
        if (!$id && $password === '') $errors['password'] = 'Set an initial password for the account.';

        $dupe = one('SELECT id FROM users WHERE username = ? AND id <> ?', [$username, $id]);
        if ($dupe) $errors['username'] = 'That username is already taken.';

        if (!$errors) {
            $data = [
                'full_name' => $fullName,
                'username'  => $username,
                'email'     => $email ?: null,
                'role'      => $role,
                'unit_id'   => $role === ROLE_MANAGER || $unitId ? $unitId : null,
                'status'    => in_array($status, ['active', 'inactive'], true) ? $status : 'active',
            ];
            if ($password !== '') {
                $data['password'] = password_hash($password, PASSWORD_DEFAULT);
            }

            if ($id) {
                update_row('users', $id, $data);
                log_audit('update', 'user', $id, 'Updated account “' . $username . '”.');
                flash('ok', 'Account updated.');
            } else {
                $data['created_at'] = date('Y-m-d H:i:s');
                $id = insert_row('users', $data);
                log_audit('create', 'user', $id, 'Created ' . role_label($role) . ' account “' . $username . '”.');
                notify_user($id, 'Your SAS CMS account has been created. Please change your password after signing in.', 'settings.php', 'info');
                flash('ok', 'Account created. Share the initial credentials securely.');
            }
            redirect('users.php');
        }
        $editUser = array_merge($editUser ?? [], ['id' => $id, 'full_name' => $fullName, 'username' => $username, 'email' => $email, 'role' => $role, 'unit_id' => $unitId, 'status' => $status]);
    }
}

$q = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT u.*, s.unit_name, s.color AS unit_color FROM users u LEFT JOIN sas_units s ON s.id = u.unit_id';
$params = [];
if ($q !== '') {
    $sql .= ' WHERE u.full_name LIKE ? OR u.username LIKE ? OR s.unit_name LIKE ?';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like];
}
$sql .= ' ORDER BY CASE u.role WHEN \'admin\' THEN 0 WHEN \'approver\' THEN 1 ELSE 2 END, u.full_name';
$users = all($sql, $params);
$units = units_all();
$roleCounts = ['admin' => 0, 'approver' => 0, 'manager' => 0];
foreach (all('SELECT role, COUNT(*) AS total FROM users WHERE status = ? GROUP BY role', ['active']) as $r) {
    $roleCounts[$r['role']] = (int) $r['total'];
}

$formValue = static function (string $key, string $default = '') use ($editUser) {
    return $editUser[$key] ?? $default;
};

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Access control</span>
    <h1 style="margin-top:10px">User accounts</h1>
    <p>Every SAS unit manager, approver and administrator. Roles decide what each person can see and do.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="audit_logs.php"><?= icon('shield', '', 15) ?> Audit trail</a>
    <a class="btn btn-primary" href="users.php"><?= icon('plus', '', 15) ?> New account</a>
  </div>
</div>

<div class="report-summary">
  <div class="mini-stat"><b data-count="<?= array_sum($roleCounts) ?>">0</b><span>Active accounts</span></div>
  <div class="mini-stat"><b data-count="<?= $roleCounts['manager'] ?>">0</b><span>Unit managers</span></div>
  <div class="mini-stat"><b data-count="<?= $roleCounts['approver'] ?>">0</b><span>Approvers</span></div>
  <div class="mini-stat"><b data-count="<?= $roleCounts['admin'] ?>">0</b><span>Administrators</span></div>
</div>

<div class="editor-layout">
  <div class="table-card" data-reveal>
    <div class="table-toolbar">
      <h3><?= count($users) ?> account(s)</h3>
      <form class="filters-inline" method="get" action="users.php">
        <span class="input-icon"><?= icon('search', '', 14) ?><input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="Search accounts" aria-label="Search accounts"></span>
        <button class="btn btn-sm" type="submit"><?= icon('search', '', 13) ?> Search</button>
      </form>
    </div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>Account</th><th>Role</th><th>Unit</th><th>Status</th><th>Last sign-in</th><th style="text-align:right">Actions</th></tr></thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td>
                <div class="row" style="gap:10px">
                  <?= avatar_html((string) $u['full_name'], 'avatar-sm') ?>
                  <div class="cell-title" style="min-width:0">
                    <b><?= e($u['full_name']) ?></b>
                    <small>@<?= e($u['username']) ?><?= $u['email'] ? ' · ' . e($u['email']) : '' ?></small>
                  </div>
                </div>
              </td>
              <td><span class="chip" style="font-size:8.5px"><?= e(role_label((string) $u['role'])) ?></span></td>
              <td><span class="cell-unit" style="--unit:<?= e($u['unit_color'] ?: '#5eead4') ?>"><span class="dot"></span><?= e($u['unit_name'] ?: '—') ?></span></td>
              <td><span class="status" data-tone="<?= $u['status'] === 'active' ? 'ok' : 'muted' ?>"><?= e(ucfirst((string) $u['status'])) ?></span></td>
              <td><span class="dim" style="font-size:11px"><?= e($u['last_login'] ? time_ago($u['last_login']) : 'Never') ?></span></td>
              <td>
                <div class="row-actions" style="opacity:1">
                  <a class="row-action" href="users.php?edit=<?= (int) $u['id'] ?>" title="Edit account"><?= icon('edit', '', 15) ?></a>
                  <?php if ((int) $u['id'] !== (int) $me['id']): ?>
                    <form method="post" action="users.php" data-confirm="<?= $u['status'] === 'active' ? 'Deactivate' : 'Reactivate' ?> the account for <?= e($u['full_name']) ?>?" data-confirm-title="Account status" data-confirm-ok="Continue">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                      <button class="row-action" type="submit" title="<?= $u['status'] === 'active' ? 'Deactivate' : 'Reactivate' ?>"><?= icon($u['status'] === 'active' ? 'lock' : 'check-circle', '', 15) ?></button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="mono"><?= count($users) ?> record(s)</span><span class="dim" style="font-size:11px">Passwords are hashed with PHP password_hash.</span></div>
  </div>

  <aside class="editor-side" style="position:sticky;top:92px">
    <div class="panel panel-pad">
      <div class="between" style="margin-bottom:16px">
        <div>
          <div class="panel-title"><?= $editUser ? 'Edit account' : 'Create account' ?></div>
          <div class="panel-sub"><?= $editUser ? 'Update details, role or credentials.' : 'Issue credentials to an authorized staff member.' ?></div>
        </div>
        <?= $editUser ? '<a class="icon-btn" href="users.php" aria-label="Cancel edit">' . icon('x', '', 15) . '</a>' : '' ?>
      </div>

      <?php if ($errors): ?>
        <div class="banner" data-type="danger" style="font-size:11.5px"><?= icon('alert', '', 15) ?><div>Please correct the highlighted fields.</div></div>
      <?php endif; ?>

      <form method="post" action="users.php" style="display:flex;flex-direction:column;gap:14px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editUser['id'] ?? 0) ?>">

        <div class="field <?= isset($errors['full_name']) ? 'has-error' : '' ?>">
          <label for="full_name">Full name</label>
          <input class="input" id="full_name" name="full_name" value="<?= e($formValue('full_name')) ?>" required>
          <?php if (isset($errors['full_name'])): ?><span class="field-error"><?= e($errors['full_name']) ?></span><?php endif; ?>
        </div>
        <div class="field <?= isset($errors['username']) ? 'has-error' : '' ?>">
          <label for="username">Username</label>
          <input class="input" id="username" name="username" value="<?= e($formValue('username')) ?>" required>
          <?php if (isset($errors['username'])): ?><span class="field-error"><?= e($errors['username']) ?></span><?php endif; ?>
        </div>
        <div class="field <?= isset($errors['email']) ? 'has-error' : '' ?>">
          <label for="email">Email</label>
          <input class="input" type="email" id="email" name="email" value="<?= e($formValue('email')) ?>">
          <?php if (isset($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
        </div>
        <div class="form-grid">
          <div class="field">
            <label for="role">Role</label>
            <select class="select" id="role" name="role">
              <?php foreach ([ROLE_MANAGER => 'Unit content manager', ROLE_APPROVER => 'SAS coordinator / approver', ROLE_ADMIN => 'System administrator'] as $key => $label): ?>
                <option value="<?= $key ?>" <?= $formValue('role', ROLE_MANAGER) === $key ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="status">Status</label>
            <select class="select" id="status" name="status">
              <option value="active" <?= $formValue('status', 'active') === 'active' ? 'selected' : '' ?>>Active</option>
              <option value="inactive" <?= $formValue('status', 'active') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
          </div>
          <div class="field span-2 <?= isset($errors['unit_id']) ? 'has-error' : '' ?>">
            <label for="unit_id">SAS unit</label>
            <select class="select" id="unit_id" name="unit_id">
              <option value="">No unit (admin / approver)</option>
              <?php foreach ($units as $unit): ?>
                <option value="<?= (int) $unit['id'] ?>" <?= (int) $formValue('unit_id', '0') === (int) $unit['id'] ? 'selected' : '' ?>><?= e($unit['unit_name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (isset($errors['unit_id'])): ?><span class="field-error"><?= e($errors['unit_id']) ?></span><?php endif; ?>
          </div>
        </div>
        <div class="field <?= isset($errors['password']) ? 'has-error' : '' ?>">
          <label for="password"><?= $editUser ? 'Reset password (optional)' : 'Initial password' ?></label>
          <input class="input" type="password" id="password" name="password" placeholder="<?= $editUser ? 'Leave blank to keep current' : 'At least 8 characters' ?>" autocomplete="new-password">
          <?php if (isset($errors['password'])): ?><span class="field-error"><?= e($errors['password']) ?></span><?php endif; ?>
        </div>
        <button class="btn btn-primary" type="submit" data-lock-button><?= icon($editUser ? 'check' : 'plus', '', 15) ?> <?= $editUser ? 'Save account' : 'Create account' ?></button>
      </form>
    </div>

    <div class="side-panel">
      <h3>Role permissions</h3>
      <div class="checklist">
        <div class="check-item is-done"><?= icon('shield', '', 14) ?> Admins: accounts, units, categories, settings</div>
        <div class="check-item"><?= icon('edit', '', 14) ?> Managers: create &amp; submit unit content</div>
        <div class="check-item"><?= icon('clipboard', '', 14) ?> Approvers: review, publish, archive</div>
        <div class="check-item"><?= icon('users', '', 14) ?> Students: public portal only</div>
      </div>
    </div>
  </aside>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
