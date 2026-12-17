<?php
/** Theme identity switcher — five fingerprints, one dock. */
$theme_names = [
    'obsidian' => 'Obsidian',
    'cyan'     => 'Cyan',
    'purple'   => 'Purple',
    'blue'     => 'Blue',
    'pink'     => 'Pink',
];
?>
<div class="theme-dock" role="group" aria-label="Appearance">
  <div class="theme-dots">
    <?php foreach ($theme_names as $key => $label): ?>
      <button class="theme-dot" data-set-theme="<?= e($key) ?>" aria-label="<?= e($label) ?> theme" title="<?= e($label) ?>"></button>
    <?php endforeach; ?>
  </div>
  <button class="mode-btn" data-toggle-mode aria-label="Switch appearance mode" title="Switch mode">
    <?= icon('sun', '', 15) ?>
  </button>
</div>
