<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/icons.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$username = '';
$next = (string) ($_GET['next'] ?? $_POST['next'] ?? '');
if (!preg_match('/^[a-z_]+\.php(\?[a-z0-9_=&%\.\-]*)?$/i', $next)) {
    $next = 'dashboard.php';
}

$bye = isset($_GET['bye']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $attempts = (int) ($_SESSION['login_attempts'] ?? 0);
    $lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);

    if ($lockedUntil > time()) {
        $error = 'Too many attempts. Please wait ' . (int) ceil(($lockedUntil - time()) / 60) . ' minute(s) before trying again.';
    } elseif ($username === '' || $password === '') {
        $error = 'Enter both your username and password.';
    } else {
        $user = one(
            'SELECT * FROM users WHERE (username = ? OR email = ?) AND status = ?',
            [$username, $username, 'active']
        );

        if ($user && password_verify($password, (string) $user['password'])) {
            unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
            login_user($user);
            if (!empty($_POST['remember'])) {
                setcookie(session_name(), session_id(), [
                    'expires'  => time() + 60 * 60 * 24 * 30,
                    'path'     => '/',
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            log_audit('login', 'session', (int) $user['id'], $user['full_name'] . ' signed in as ' . role_label((string) $user['role']) . '.');
            flash('ok', 'Welcome back, ' . explode(' ', trim((string) $user['full_name']))[0] . '. Your workspace is ready.');
            redirect($next);
        }

        $attempts++;
        $_SESSION['login_attempts'] = $attempts;
        if ($attempts >= 5) {
            $_SESSION['login_locked_until'] = time() + 60;
            $_SESSION['login_attempts'] = 0;
            $error = 'Five failed attempts. The sign-in form is locked for one minute.';
        } else {
            $error = 'Those credentials did not match an active account.';
        }
        log_audit('login_failed', 'session', null, 'Failed sign-in attempt for “' . $username . '”.');
    }
}

$page_title = 'Sign in';
$shell = 'public';
include __DIR__ . '/includes/head.php';
?>
<body class="auth-page" data-ambient="cinematic">
<?= icon_sprite() ?>
<div class="aurora" aria-hidden="true"></div>
<div class="grid-veil" aria-hidden="true"></div>
<canvas id="ambient" class="ambient-canvas" aria-hidden="true"></canvas>
<div class="cursor-light" aria-hidden="true"></div>

<div class="auth-theme"><?php include __DIR__ . '/includes/theme_dock.php'; ?></div>

<div class="auth-shell">
  <aside class="auth-story">
    <a class="brand" href="index.php">
      <span class="brand-mark"><span class="brand-glyph">SAS</span></span>
      <span class="brand-text">
        <span class="brand-name">SAS Information</span>
        <span class="brand-sub">OMSU · Lubang Campus</span>
      </span>
    </a>

    <div class="auth-story-body">
      <span class="eyebrow">Restricted environment</span>
      <h1>Enter the <span class="text-gradient">control room</span>.</h1>
      <p class="lede">The publishing environment for the Student Affairs and Services units of OMSU Lubang Campus. Draft, review and publish official information from one carefully controlled workspace.</p>

      <ul class="auth-points">
        <li class="auth-point">
          <span class="mini-ico"><?= icon('shield', '', 15) ?></span>
          <div><b>Role-based access</b>Each unit only reaches its own content. Approvals stay with the SAS coordinator.</div>
        </li>
        <li class="auth-point">
          <span class="mini-ico"><?= icon('clipboard', '', 15) ?></span>
          <div><b>Approval before publication</b>Every notice passes a recorded review with comments and a decision trail.</div>
        </li>
        <li class="auth-point">
          <span class="mini-ico"><?= icon('archive', '', 15) ?></span>
          <div><b>Institutional memory</b>Scheduled publication, automatic archiving and a permanent audit log.</div>
        </li>
      </ul>
    </div>

    <div class="auth-status">
      <span class="live-dot"></span>
      <span>11 units online</span>
      <span>·</span>
      <span>secure session</span>
      <span>·</span>
      <span><?= e(setting('academic_year', 'AY 2026–2027')) ?></span>
    </div>

    <div class="auth-orbit" aria-hidden="true"></div>
  </aside>

  <main class="auth-main">
    <div class="auth-panel">
      <div class="auth-panel-head">
        <span class="eyebrow">Staff sign in</span>
        <h2>Authenticate to continue.</h2>
        <p>Use the account issued by your SAS administrator.</p>
      </div>

      <?php if ($error): ?>
        <div class="auth-error" role="alert"><?= icon('alert', '', 16) ?><span><?= e($error) ?></span></div>
      <?php elseif ($bye): ?>
        <div class="banner" data-type="info" style="margin-bottom:18px"><?= icon('check-circle', '', 16) ?>You have been signed out. The session was closed securely.</div>
      <?php endif; ?>

      <form class="auth-form" method="post" action="login.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">

        <div class="auth-field">
          <?= icon('user', '', 17) ?>
          <input class="input" type="text" id="username" name="username" value="<?= e($username) ?>" placeholder=" " autocomplete="username" required autofocus>
          <label class="field-float" for="username">Username</label>
        </div>

        <div class="auth-field">
          <?= icon('lock', '', 17) ?>
          <input class="input" type="password" id="password" name="password" placeholder=" " autocomplete="current-password" required>
          <label class="field-float" for="password">Password</label>
          <button type="button" class="pw-toggle" data-password-toggle aria-label="Show password"><?= icon('eye', '', 16) ?></button>
        </div>

        <div class="auth-row">
          <label class="checkline" style="font-size:12px"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
          <a href="mailto:<?= e(setting('contact_email', 'sas@omsu.edu.ph')) ?>">Forgot password?</a>
        </div>

        <button class="btn btn-primary auth-submit" type="submit" data-lock-button>
          <span class="btn-label">Sign in to workspace</span>
          <?= icon('arrow-right', 'mr', 16) ?>
        </button>
      </form>

      <div class="auth-divider">Demo accounts</div>
      <div class="demo-accounts">
        <button type="button" class="demo-chip" data-demo-user="admin" data-demo-pass="admin123">
          <span class="chat-avatar avatar avatar-sm">AD</span>
          <span><b>System Administrator</b><span class="dim" style="font-size:10px;display:block">Full system control</span></span>
          <span class="mono">admin</span>
        </button>
        <button type="button" class="demo-chip" data-demo-user="approver" data-demo-pass="approver123">
          <span class="avatar avatar-sm">RC</span>
          <span><b>SAS Coordinator</b><span class="dim" style="font-size:10px;display:block">Reviews &amp; publishes</span></span>
          <span class="mono">approver</span>
        </button>
        <button type="button" class="demo-chip" data-demo-user="registrar" data-demo-pass="manager123">
          <span class="avatar avatar-sm">ML</span>
          <span><b>Unit Content Manager</b><span class="dim" style="font-size:10px;display:block">Registrar unit</span></span>
          <span class="mono">registrar</span>
        </button>
      </div>

      <a class="auth-back" href="index.php"><?= icon('arrow-left', '', 13) ?> Back to the public portal</a>
    </div>

    <div class="auth-foot">SAS CMS · official use only · all sessions are audited</div>
  </main>
</div>

<script id="flash-data" type="application/json"><?= json_encode(flashes(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="assets/js/ui.js"></script>
<script src="assets/js/ambient.js"></script>
<script src="assets/js/charts.js"></script>
</body>
</html>
