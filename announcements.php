<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

$page_title = 'All announcements';
$ambient    = 'calm';
sync_announcements();

$q        = trim((string) ($_GET['q'] ?? ''));
$unitSlug = trim((string) ($_GET['unit'] ?? ''));
$catSlug  = trim((string) ($_GET['category'] ?? ''));
$priority = trim((string) ($_GET['priority'] ?? ''));
$sort     = trim((string) ($_GET['sort'] ?? 'latest'));
$page     = max(1, (int) ($_GET['page'] ?? 1));
$perPage  = 9;

$filters = [
    'public'       => true,
    'keyword'      => $q,
    'unit_slug'    => $unitSlug,
    'category_slug'=> $catSlug,
    'priority'     => $priority,
    'sort'         => $sort,
    'limit'        => $perPage,
    'offset'       => ($page - 1) * $perPage,
];
$result = announcement_search($filters);
$pager  = paginate($result['total'], $page, $perPage);
$rows   = $result['rows'];

$units = units_all();
$unitCounts = [];
foreach (all("SELECT u.slug, COUNT(a.id) AS total FROM sas_units u LEFT JOIN announcements a ON a.unit_id = u.id AND a.status = 'published' GROUP BY u.id, u.slug") as $r) {
    $unitCounts[$r['slug']] = (int) $r['total'];
}
$categories = all("SELECT c.*, COUNT(a.id) AS total FROM announcement_categories c LEFT JOIN announcements a ON a.category_id = c.id AND a.status = 'published' GROUP BY c.id ORDER BY c.category_name");
$currentUnit = $unitSlug ? unit_by_slug($unitSlug) : null;
$totalPublished = (int) scalar("SELECT COUNT(*) FROM announcements WHERE status = 'published'");

include __DIR__ . '/includes/public_header.php';
?>

<section class="page-hero">
  <div class="wrap">
    <div class="crumbs">
      <a href="index.php">Home</a><span class="sep">/</span><span>Announcements</span>
      <?php if ($currentUnit): ?><span class="sep">/</span><span><?= e($currentUnit['unit_name']) ?></span><?php endif; ?>
    </div>
    <span class="eyebrow"><?= $totalPublished ?> live notices · <?= count($units) ?> units</span>
    <h1><?= $currentUnit ? e($currentUnit['unit_name']) : 'Every verified notice,<br>in one index.' ?></h1>
    <p><?= $currentUnit ? e(excerpt($currentUnit['description'], 220)) : 'Search the complete catalog of published announcements. Filter by unit, category or priority — every entry has passed the SAS review workflow.' ?></p>
  </div>
</section>

<div class="wrap">
  <div class="listing-layout">
    <aside class="filter-rail">
      <div class="filter-card">
        <h4>Units</h4>
        <a class="filter-link <?= $unitSlug === '' ? 'is-active' : '' ?>" href="<?= e(page_url(['unit' => null, 'page' => null])) ?>">
          <span class="dot" style="--unit:var(--accent)"></span> All units
          <span class="count"><?= $totalPublished ?></span>
        </a>
        <?php foreach ($units as $unit): ?>
          <a class="filter-link <?= $unitSlug === $unit['slug'] ? 'is-active' : '' ?>" href="<?= e(page_url(['unit' => $unit['slug'], 'page' => null])) ?>" style="--unit:<?= e($unit['color']) ?>">
            <span class="dot"></span> <?= e($unit['unit_name']) ?>
            <span class="count"><?= (int) ($unitCounts[$unit['slug']] ?? 0) ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <div class="filter-card">
        <h4>Category</h4>
        <a class="filter-link <?= $catSlug === '' ? 'is-active' : '' ?>" href="<?= e(page_url(['category' => null, 'page' => null])) ?>"><span class="dot" style="--unit:var(--accent)"></span> Every category</a>
        <?php foreach ($categories as $cat): ?>
          <a class="filter-link <?= $catSlug === $cat['slug'] ? 'is-active' : '' ?>" href="<?= e(page_url(['category' => $cat['slug'], 'page' => null])) ?>" style="--unit:<?= e($cat['color']) ?>">
            <span class="dot"></span> <?= e($cat['category_name']) ?>
            <span class="count"><?= (int) $cat['total'] ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <?php if ($unitSlug || $catSlug || $priority || $q): ?>
        <a class="filter-clear" href="announcements.php">Clear all filters</a>
      <?php endif; ?>
    </aside>

    <div>
      <div class="listing-head">
        <div>
          <h2><?= $currentUnit ? 'Unit announcements' : 'Announcement catalog' ?></h2>
          <span class="result-count"><?= (int) $result['total'] ?> result<?= $result['total'] === 1 ? '' : 's' ?><?= $q ? ' for “' . e($q) . '”' : '' ?></span>
        </div>
        <div class="row" style="gap:8px;flex-wrap:wrap">
          <form class="search-inline" method="get" action="announcements.php">
            <?php if ($unitSlug): ?><input type="hidden" name="unit" value="<?= e($unitSlug) ?>"><?php endif; ?>
            <?php if ($catSlug): ?><input type="hidden" name="category" value="<?= e($catSlug) ?>"><?php endif; ?>
            <?= icon('search', '', 15) ?>
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search this index" aria-label="Search announcements">
          </form>
          <form method="get" action="announcements.php">
            <?php if ($unitSlug): ?><input type="hidden" name="unit" value="<?= e($unitSlug) ?>"><?php endif; ?>
            <?php if ($catSlug): ?><input type="hidden" name="category" value="<?= e($catSlug) ?>"><?php endif; ?>
            <?php if ($q): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
            <select class="select sort-select" name="sort" onchange="this.form.submit()" aria-label="Sort announcements">
              <option value="latest" <?= $sort === 'latest' ? 'selected' : '' ?>>Newest first</option>
              <option value="deadline" <?= $sort === 'deadline' ? 'selected' : '' ?>>By deadline</option>
              <option value="priority" <?= $sort === 'priority' ? 'selected' : '' ?>>Priority</option>
              <option value="views" <?= $sort === 'views' ? 'selected' : '' ?>>Most viewed</option>
            </select>
          </form>
        </div>
      </div>

      <?php if ($rows): ?>
        <div class="ann-grid" data-stagger>
          <?php foreach ($rows as $row): ?>
            <?= announcement_card($row) ?>
          <?php endforeach; ?>
        </div>
        <?= pagination_html($pager) ?>
      <?php else: ?>
        <div class="search-empty">
          <?= render_empty_state('search', 'No announcements matched', 'Try a shorter keyword, clear a filter, or browse an SAS unit directly.', 'announcements.php', 'Reset the index') ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
