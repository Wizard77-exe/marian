<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

$page_title = 'Announcement archive';
$ambient    = 'calm';
sync_announcements();

$publicAllowed = setting('allow_public_archive', '1') === '1';
$staff = is_logged_in() && can('view_admin');

if (!$publicAllowed && !$staff) {
    include __DIR__ . '/includes/public_header.php';
    echo '<div class="wrap" style="padding:80px 0">' . render_empty_state('lock', 'The archive is restricted',
        'Public archive access is currently disabled by the administrator. Please contact the SAS office for archived records.', 'announcements.php', 'Current announcements') . '</div>';
    include __DIR__ . '/includes/public_footer.php';
    exit;
}

$q       = trim((string) ($_GET['q'] ?? ''));
$unitSlug= trim((string) ($_GET['unit'] ?? ''));
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;

$result = announcement_search([
    'status'    => 'archived',
    'keyword'   => $q,
    'unit_slug' => $unitSlug,
    'limit'     => $perPage,
    'offset'    => ($page - 1) * $perPage,
    'sort'      => 'oldest',
]);
$pager = paginate($result['total'], $page, $perPage);

$units = units_all();
$archivedTotal = (int) scalar("SELECT COUNT(*) FROM announcements WHERE status = 'archived'");

include __DIR__ . '/includes/public_header.php';
?>

<section class="page-hero">
  <div class="wrap">
    <div class="crumbs"><a href="index.php">Home</a><span class="sep">/</span><span>Archive</span></div>
    <span class="eyebrow"><?= $archivedTotal ?> retained records</span>
    <h1>Past notices,<br>still on the record.</h1>
    <p>Expired advisories, concluded activities and previous academic calendars remain searchable for students, staff and researchers.</p>
  </div>
</section>

<div class="wrap">
  <div class="listing-layout">
    <aside class="filter-rail">
      <div class="filter-card">
        <h4>Filter by unit</h4>
        <a class="filter-link <?= $unitSlug === '' ? 'is-active' : '' ?>" href="archive.php<?= $q ? '?q=' . urlencode($q) : '' ?>">
          <span class="dot" style="--unit:var(--accent)"></span> All units
        </a>
        <?php foreach ($units as $unit): ?>
          <a class="filter-link <?= $unitSlug === $unit['slug'] ? 'is-active' : '' ?>" href="archive.php?unit=<?= e($unit['slug']) ?><?= $q ? '&q=' . urlencode($q) : '' ?>" style="--unit:<?= e($unit['color']) ?>">
            <span class="dot"></span> <?= e($unit['unit_name']) ?>
          </a>
        <?php endforeach; ?>
      </div>
      <div class="filter-card">
        <h4>Archive policy</h4>
        <p style="font-size:11.5px;line-height:1.65;color:var(--text-3)">Notices are archived automatically when their expiration date passes. Archived content is read-only and remains available for reference.</p>
      </div>
    </aside>

    <div>
      <div class="listing-head">
        <div>
          <h2>Archived announcements</h2>
          <span class="result-count"><?= (int) $result['total'] ?> record<?= $result['total'] === 1 ? '' : 's' ?><?= $q ? ' for “' . e($q) . '”' : '' ?></span>
        </div>
        <form class="search-inline" method="get" action="archive.php">
          <?php if ($unitSlug): ?><input type="hidden" name="unit" value="<?= e($unitSlug) ?>"><?php endif; ?>
          <?= icon('search', '', 15) ?>
          <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search the archive" aria-label="Search the archive">
        </form>
      </div>

      <?php if ($result['rows']): ?>
        <div class="ann-grid" data-stagger>
          <?php foreach ($result['rows'] as $row): ?>
            <article class="ann-card" style="--unit:<?= e($row['unit_color'] ?: '#5eead4') ?>" data-reveal>
              <a class="ann-link" href="announcement_details.php?id=<?= (int) $row['id'] ?>">
                <div class="ann-cover" style="aspect-ratio:16/5.6">
                  <div class="ann-cover-top">
                    <span class="ann-cat"><?= e($row['category_name'] ?? 'Archived') ?></span>
                    <span class="ann-cover-date">Archived</span>
                  </div>
                  <span class="ann-glyph" style="opacity:.12"><?= icon('archive', '', 110) ?></span>
                </div>
                <div class="ann-body">
                  <span class="ann-unit"><span class="dot"></span><?= e($row['unit_name']) ?></span>
                  <h3 class="ann-title" style="font-size:15.5px"><?= e($row['title']) ?></h3>
                  <p class="ann-excerpt"><?= e(excerpt($row['summary'] ?: $row['content'], 130)) ?></p>
                  <div class="ann-foot">
                    <span class="ann-deadline"><?= icon('archive', '', 13) ?>Posted <?= e(fmt_date($row['publish_date'] ?: $row['created_at'])) ?></span>
                    <span class="ann-arrow"><?= icon('arrow-up-right', '', 15) ?></span>
                  </div>
                </div>
              </a>
            </article>
          <?php endforeach; ?>
        </div>
        <?= pagination_html($pager) ?>
      <?php else: ?>
        <div class="search-empty">
          <?= render_empty_state('archive', 'The archive is empty', $q ? 'No archived notice matches that keyword. Try a different search.' : 'Announcements move here automatically once they expire.', 'announcements.php', 'Browse current announcements') ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
