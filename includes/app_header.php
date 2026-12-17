<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/components.php';

$user = current_user();
if (!$user) {
    redirect('login.php');
}
sync_announcements();

$page_title   = $page_title ?? 'Dashboard';
$page_desc    = $page_desc ?? '';
$page_crumb   = $page_crumb ?? 'Workspace';
$shell        = 'app';
$ambient      = $ambient ?? 'calm';
$body_class   = 'app-page';
$crumb_file   = basename($_SERVER['SCRIPT_NAME'] ?? 'dashboard.php');

$nav_groups   = app_nav();
$notif_count  = unread_notifications((int) $user['id']);
$notif_items  = user_notifications((int) $user['id'], 5);

include __DIR__ . '/head.php';
?>
<body class="<?= e($body_class) ?>" data-ambient="<?= e($ambient) ?>">
<?= icon_sprite() ?>
<div class="aurora" aria-hidden="true"></div>
<div class="grid-veil" aria-hidden="true"></div>
<canvas id="ambient" class="ambient-canvas" aria-hidden="true"></canvas>
<div class="cursor-light" aria-hidden="true"></div>
<div class="route-progress"></div>
<div class="nav-scrim"></div>

<div class="app">
  <aside class="sidebar" aria-label="Workspace navigation">
    <div class="side-head">
      <a class="brand" href="dashboard.php">
        <span class="brand-mark"><span class="brand-glyph">SAS</span></span>
        <span class="brand-text">
          <span class="brand-name">SAS CMS</span>
          <span class="brand-sub">Control room</span>
        </span>
      </a>
      <button class="rail-toggle" data-rail-toggle aria-label="Collapse sidebar">
        <?= icon('chevron-right', '', 15) ?>
      </button>
    </div>

    <div class="side-scroll">
      <nav class="side-nav">
        <?php foreach ($nav_groups as $group): ?>
          <div class="nav-group">
            <span class="nav-group-label"><?= e($group['label']) ?></span>
            <?php foreach ($group['items'] as $item):
                $active = nav_item_is_active($item);
                [$href, $custom] = [$item[1], null];
            ?>
              <a class="nav-link <?= $active ? 'is-active' : '' ?>" href="<?= e($item[1]) ?>" <?= $active ? 'aria-current="page"' : '' ?> title="<?= e($item[0]) ?>">
                <span class="nav-ico"><?= icon($item[2], '', 18) ?></span>
                <span class="nav-label"><?= e($item[0]) ?></span>
                <?php if (!empty($item['count'])): ?>
                  <span class="nav-count <?= ($item['count_tone'] ?? '') === 'warn' ? 'is-warn' : '' ?>"><?= (int) $item['count'] ?></span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      </nav>
    </div>

    <div class="side-portal">
      <b>Public portal</b>
      <small>See the campus as students do — live announcements and the events calendar.</small>
      <a href="index.php">Open portal <?= icon('arrow-up-right', '', 12) ?></a>
    </div>

    <div class="side-foot">
      <div class="side-user">
        <?= avatar_html((string) $user['full_name']) ?>
        <div class="side-user-info">
          <div class="side-user-name"><?= e($user['full_name']) ?></div>
          <div class="side-user-role"><?= e($user['unit_name'] ?: role_label((string) $user['role'])) ?></div>
        </div>
        <form method="post" action="logout.php">
          <?= csrf_field() ?>
          <button class="side-logout" aria-label="Sign out" title="Sign out"><?= icon('logout', '', 16) ?></button>
        </form>
      </div>
    </div>
  </aside>

  <div class="app-body">
    <header class="topbar">
      <button class="icon-btn mobile-nav" data-nav-toggle aria-label="Open navigation"><?= icon('menu', '', 18) ?></button>
      <div class="topbar-head">
        <div class="topbar-crumb">
          <span>SAS CMS</span><span class="sep">/</span><span><?= e($page_crumb) ?></span>
        </div>
        <div class="topbar-title"><?= e($page_title) ?></div>
      </div>

      <div class="topbar-actions">
        <form class="top-search" method="get" action="<?= can('review') || is_admin() ? 'all_announcements.php' : 'my_announcements.php' ?>">
          <?= icon('search', '', 15) ?>
          <input type="text" name="q" placeholder="Search announcements" data-quick-search value="<?= e($_GET['q'] ?? '') ?>" aria-label="Search announcements">
        </form>

        <?php include __DIR__ . '/theme_dock.php'; ?>

        <div class="popover-wrap">
          <button class="icon-btn notif-btn" data-popover="notifPanel" aria-label="Notifications" aria-expanded="false">
            <?= icon('bell', '', 17) ?>
            <?php if ($notif_count > 0): ?><span class="notif-badge"><?= $notif_count > 9 ? '9+' : $notif_count ?></span><?php endif; ?>
          </button>
          <div class="popover" id="notifPanel" role="dialog" aria-label="Notifications">
            <div class="popover-head">
              <b>Notifications</b>
              <span class="mono"><?= $notif_count ?> unread</span>
            </div>
            <div class="popover-body">
              <?php if (!$notif_items): ?>
                <div style="padding:28px 18px;text-align:center;font-size:12px;color:var(--text-3)">You're all caught up.</div>
              <?php endif; ?>
              <?php foreach ($notif_items as $n): ?>
                <a class="popover-item <?= (int) $n['is_read'] === 0 ? 'is-unread' : '' ?>" href="<?= e($n['link'] ?: 'notifications.php') ?>">
                  <span class="notif-ico" data-type="<?= e($n['type']) ?>"><?= icon($n['type'] === 'warning' ? 'alert' : ($n['type'] === 'success' ? 'check' : 'info'), '', 14) ?></span>
                  <div style="min-width:0">
                    <p><?= e($n['message']) ?></p>
                    <time><?= e(time_ago($n['created_at'])) ?></time>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>
            <div class="popover-foot"><a href="notifications.php">Open notification center</a></div>
          </div>
        </div>

        <div class="popover-wrap">
          <button class="user-btn" data-popover="userMenu" aria-label="Account menu" aria-expanded="false">
            <?= avatar_html((string) $user['full_name'], 'avatar-sm') ?>
            <?= icon('chevron-down', '', 14) ?>
          </button>
          <div class="popover" id="userMenu" role="menu" aria-label="Account">
            <div class="user-card">
              <?= avatar_html((string) $user['full_name']) ?>
              <div>
                <b><?= e($user['full_name']) ?></b>
                <small><?= e(role_label((string) $user['role'])) ?></small>
              </div>
            </div>
            <div class="menu-list">
              <a class="menu-item" href="settings.php"><?= icon('user', '', 15) ?> Profile &amp; settings</a>
              <a class="menu-item" href="notifications.php"><?= icon('bell', '', 15) ?> Notifications</a>
              <a class="menu-item" href="index.php"><?= icon('external', '', 15) ?> Public portal</a>
              <div class="menu-sep"></div>
              <form method="post" action="logout.php">
                <?= csrf_field() ?>
                <button class="menu-item is-danger" style="width:100%" type="submit"><?= icon('logout', '', 15) ?> Sign out</button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </header>

    <main class="page">
