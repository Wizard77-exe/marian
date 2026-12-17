<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_login();
$user = current_user();
$page_title = 'Settings';
$page_crumb = 'Account';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        if (mb_strlen($fullName) < 3) $errors['full_name'] = 'Enter your full name.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
        if (!$errors) {
            update_row('users', (int) $user['id'], ['full_name' => $fullName, 'email' => $email ?: null]);
            log_audit('update', 'user', (int) $user['id'], 'Updated own profile details.');
            flash('ok', 'Profile updated.');
            redirect('settings.php');
        }
    }

    if ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $stored  = one('SELECT password FROM users WHERE id = ?', [(int) $user['id']]);
        if (!$stored || !password_verify($current, (string) $stored['password'])) {
            $errors['current_password'] = 'Your current password is incorrect.';
        }
        if (strlen($new) < 8) $errors['new_password'] = 'Use at least 8 characters.';
        if ($new !== $confirm) $errors['confirm_password'] = 'The new passwords do not match.';
        if (!$errors) {
            update_row('users', (int) $user['id'], ['password' => password_hash($new, PASSWORD_DEFAULT)]);
            log_audit('update', 'user', (int) $user['id'], 'Changed own account password.');
            flash('ok', 'Password changed. Use the new password next time you sign in.');
            redirect('settings.php');
        }
    }

    if ($action === 'system' && is_admin()) {
        foreach (['site_tagline', 'site_intro', 'contact_email', 'contact_phone', 'campus_address', 'academic_year', 'reports_signatory'] as $key) {
            if (isset($_POST[$key])) {
                setting_set($key, trim((string) $_POST[$key]));
            }
        }
        setting_set('admin_can_approve', !empty($_POST['admin_can_approve']) ? '1' : '0');
        setting_set('allow_public_archive', !empty($_POST['allow_public_archive']) ? '1' : '0');
        log_audit('update', 'settings', null, 'Updated system settings.');
        flash('ok', 'System settings saved.');
        redirect('settings.php');
    }
}

$unit = $user['unit_id'] ? one('SELECT * FROM sas_units WHERE id = ?', [$user['unit_id']]) : null;

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Account &amp; system</span>
    <h1 style="margin-top:10px">Settings</h1>
    <p>Your profile, credentials and — for administrators — the institutional identity of the platform.</p>
  </div>
</div>

<div class="settings-layout">
  <nav class="settings-nav" aria-label="Settings sections">
    <a class="is-active" href="#profile"><?= icon('user', '', 15) ?> Profile</a>
    <a href="#security"><?= icon('lock', '', 15) ?> Security</a>
    <?php if (is_admin()): ?><a href="#system"><?= icon('settings', '', 15) ?> System settings</a><?php endif; ?>
    <a href="#session"><?= icon('shield', '', 15) ?> Session</a>
  </nav>

  <div class="settings-stack">
    <section class="panel" id="profile" data-reveal>
      <div class="panel-head"><div><div class="panel-title">Profile</div><div class="panel-sub">Visible to reviewers and in audit records.</div></div></div>
      <div class="panel-body">
        <div class="profile-head">
          <?= avatar_html((string) $user['full_name'], 'avatar-lg') ?>
          <div>
            <b><?= e($user['full_name']) ?></b>
            <small><?= e(role_label((string) $user['role'])) ?><?= $unit ? ' · ' . e($unit['unit_name']) : '' ?> · @<?= e($user['username']) ?></small>
          </div>
        </div>
        <form method="post" action="settings.php" class="form-grid" style="margin-top:20px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="profile">
          <div class="field <?= isset($errors['full_name']) ? 'has-error' : '' ?>">
            <label for="full_name">Full name</label>
            <input class="input" id="full_name" name="full_name" value="<?= e($errors ? ($_POST['full_name'] ?? '') : $user['full_name']) ?>">
            <?php if (isset($errors['full_name'])): ?><span class="field-error"><?= e($errors['full_name']) ?></span><?php endif; ?>
          </div>
          <div class="field">
            <label for="username-display">Username</label>
            <input class="input" id="username-display" value="<?= e($user['username']) ?>" disabled>
            <span class="field-hint">Usernames are managed by the administrator.</span>
          </div>
          <div class="field span-2 <?= isset($errors['email']) ? 'has-error' : '' ?>">
            <label for="email">Email</label>
            <input class="input" type="email" id="email" name="email" value="<?= e($errors ? ($_POST['email'] ?? '') : ($user['email'] ?? '')) ?>">
            <?php if (isset($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
          </div>
          <div class="span-2"><button class="btn btn-primary" type="submit" data-lock-button><?= icon('check', '', 15) ?> Save profile</button></div>
        </form>
      </div>
    </section>

    <section class="panel" id="security" data-reveal>
      <div class="panel-head"><div><div class="panel-title">Security</div><div class="panel-sub">Passwords are hashed with PHP's password_hash.</div></div></div>
      <div class="panel-body">
        <form method="post" action="settings.php" class="form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="password">
          <div class="field span-2 <?= isset($errors['current_password']) ? 'has-error' : '' ?>">
            <label for="current_password">Current password</label>
            <input class="input" type="password" id="current_password" name="current_password" autocomplete="current-password">
            <?php if (isset($errors['current_password'])): ?><span class="field-error"><?= e($errors['current_password']) ?></span><?php endif; ?>
          </div>
          <div class="field <?= isset($errors['new_password']) ? 'has-error' : '' ?>">
            <label for="new_password">New password</label>
            <input class="input" type="password" id="new_password" name="new_password" autocomplete="new-password">
            <?php if (isset($errors['new_password'])): ?><span class="field-error"><?= e($errors['new_password']) ?></span><?php endif; ?>
          </div>
          <div class="field <?= isset($errors['confirm_password']) ? 'has-error' : '' ?>">
            <label for="confirm_password">Confirm new password</label>
            <input class="input" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password">
            <?php if (isset($errors['confirm_password'])): ?><span class="field-error"><?= e($errors['confirm_password']) ?></span><?php endif; ?>
          </div>
          <div class="span-2"><button class="btn btn-primary" type="submit" data-lock-button><?= icon('lock', '', 15) ?> Change password</button></div>
        </form>
      </div>
    </section>

    <?php if (is_admin()): ?>
      <section class="panel" id="system" data-reveal>
        <div class="panel-head"><div><div class="panel-title">System settings</div><div class="panel-sub">Institutional identity and platform policy.</div></div><span class="chip chip-accent">Administrator</span></div>
        <div class="panel-body">
          <form method="post" action="settings.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="system">
            <div class="form-grid">
              <div class="field span-2">
                <label for="site_tagline">Portal tagline</label>
                <input class="input" id="site_tagline" name="site_tagline" value="<?= e(setting('site_tagline')) ?>">
              </div>
              <div class="field span-2">
                <label for="site_intro">Portal introduction</label>
                <textarea class="textarea" id="site_intro" name="site_intro" rows="3"><?= e(setting('site_intro')) ?></textarea>
              </div>
              <div class="field">
                <label for="contact_email">Contact email</label>
                <input class="input" type="email" id="contact_email" name="contact_email" value="<?= e(setting('contact_email')) ?>">
              </div>
              <div class="field">
                <label for="contact_phone">Contact phone</label>
                <input class="input" id="contact_phone" name="contact_phone" value="<?= e(setting('contact_phone')) ?>">
              </div>
              <div class="field">
                <label for="campus_address">Campus address</label>
                <input class="input" id="campus_address" name="campus_address" value="<?= e(setting('campus_address')) ?>">
              </div>
              <div class="field">
                <label for="academic_year">Academic year label</label>
                <input class="input" id="academic_year" name="academic_year" value="<?= e(setting('academic_year')) ?>">
              </div>
              <div class="field span-2">
                <label for="reports_signatory">Reports signatory</label>
                <input class="input" id="reports_signatory" name="reports_signatory" value="<?= e(setting('reports_signatory')) ?>">
              </div>
              <label class="checkline span-2"><input type="checkbox" name="admin_can_approve" value="1" <?= setting('admin_can_approve', '1') === '1' ? 'checked' : '' ?>> Allow administrators to approve announcements (only if formally assigned)</label>
              <label class="checkline span-2"><input type="checkbox" name="allow_public_archive" value="1" <?= setting('allow_public_archive', '1') === '1' ? 'checked' : '' ?>> Allow public access to the archive</label>
            </div>
            <button class="btn btn-primary" type="submit" style="margin-top:18px" data-lock-button><?= icon('settings', '', 15) ?> Save system settings</button>
          </form>
        </div>
      </section>
    <?php endif; ?>

    <section class="panel" id="session" data-reveal>
      <div class="panel-head"><div><div class="panel-title">Session</div><div class="panel-sub">Security context for this browser.</div></div></div>
      <div class="panel-body">
        <div class="meta-grid">
          <div class="meta-cell"><b>Role</b><span><?= e(role_label((string) $user['role'])) ?></span></div>
          <div class="meta-cell"><b>Assigned unit</b><span><?= e($unit['unit_name'] ?? 'All units') ?></span></div>
          <div class="meta-cell"><b>Last sign-in</b><span><?= e(fmt_datetime($user['last_login'])) ?></span></div>
          <div class="meta-cell"><b>Account created</b><span><?= e(fmt_date($user['created_at'], true)) ?></span></div>
          <div class="meta-cell"><b>Session cookie</b><span>HTTP-only · SameSite Lax</span></div>
          <div class="meta-cell"><b>Sign out</b><span>
            <form method="post" action="logout.php" style="display:inline">
              <?= csrf_field() ?>
              <button class="btn btn-sm btn-danger" type="submit"><?= icon('logout', '', 13) ?> End session</button>
            </form>
          </span></div>
        </div>
      </div>
    </section>
  </div>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
