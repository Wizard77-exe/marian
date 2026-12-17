<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/components.php';

$page_title = $page_title ?? 'Announcements';
$page_desc  = $page_desc ?? setting('site_intro');
$shell      = 'public';
$ambient    = $ambient ?? 'cinematic';
$preload    = $preload ?? false;
$body_class = $body_class ?? 'public-page';
$nav_file   = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');

sync_announcements();

$nav_items = [
    'index.php'         => 'Home',
    'announcements.php' => 'Announcements',
    'index.php#units'   => 'SAS Units',
    'calendar.php'      => 'Calendar',
    'archive.php'       => 'Archive',
];

include __DIR__ . '/head.php';
?>
<body class="<?= e($body_class) ?>" data-ambient="<?= e($ambient) ?>">
<?= icon_sprite() ?>
<div class="aurora" aria-hidden="true"></div>
<div class="grid-veil" aria-hidden="true"></div>
<canvas id="ambient" class="ambient-canvas" aria-hidden="true"></canvas>
<div class="cursor-light" aria-hidden="true"></div>

<?php if ($preload): ?>
<div class="preloader" id="preloader" role="status" aria-label="Loading">
  <div class="loader-inner">
    <div class="loader-mark">
      <span class="ring r1"></span><span class="ring r2"></span><span class="ring r3"></span>
      <span class="loader-mono">SAS</span>
    </div>
    <div class="stack" style="align-items:center;gap:8px">
      <span class="loader-word">Student Affairs &amp; Services</span>
      <div class="loader-bar"><span></span></div>
      <span class="loader-pct">00%</span>
    </div>
  </div>
</div>
<?php endif; ?>

<header class="site-head">
  <div class="wrap head-inner">
    <a class="brand" href="index.php" aria-label="SAS CMS home">
      <span class="brand-mark"><span class="brand-glyph">SAS</span></span>
      <span class="brand-text">
        <span class="brand-name">SAS Information</span>
        <span class="brand-sub">OMSU · Lubang</span>
      </span>
    </a>

    <nav class="site-nav" aria-label="Main navigation">
      <?php foreach ($nav_items as $href => $label): ?>
        <a href="<?= e($href) ?>" <?= ($nav_file === explode('#', $href)[0] && $href !== 'index.php#units') ? 'class="is-active"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>

    <div class="head-actions">
      <?php include __DIR__ . '/theme_dock.php'; ?>
      <a class="btn btn-primary btn-sm" href="login.php"><?= icon('lock', '', 14) ?><span>Staff sign in</span></a>
      <button class="icon-btn menu-toggle" data-nav-toggle aria-label="Open menu"><?= icon('menu', '', 18) ?></button>
    </div>
  </div>
  <div class="scroll-line"><span></span></div>
</header>

<main class="site-main">
