<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_login();
if (!can('publish')) {
    flash('error', 'Publishing controls are limited to approvers and administrators.');
    redirect('dashboard.php');
}
sync_announcements();

$user = current_user();
$page_title = 'Published announcements';
$page_crumb = 'Publishing';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['archive_id'])) {
    verify_csrf();
    $ann = announcement_find((int) $_POST['archive_id']);
    if ($ann && in_array($ann['status'], ['published', 'approved'], true)) {
        update_row('announcements', (int) $ann['id'], ['status' => 'archived', 'updated_at' => date('Y-m-d H:i:s')]);
        log_audit('archive', 'announcement', (int) $ann['id'], 'Archived “' . $ann['title'] . '”.');
        notify_user((int) $ann['user_id'], 'Your announcement “' . $ann['title'] . '” was archived.', 'my_announcements.php', 'info');
        flash('ok', 'Announcement archived and retained for reference.');
    }
    redirect('published.php');
}

$q      = trim((string) ($_GET['q'] ?? ''));
$unit   = trim((string) ($_GET['unit'] ?? ''));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$per    = 12;
$filters = ['status' => 'published', 'keyword' => $q, 'unit_slug' => $unit, 'limit' => $per, 'offset' => ($page - 1) * $per, 'sort' => 'latest'];
$result = announcement_search($filters);
$pager  = paginate($result['total'], $page, $per);

$scheduled = (int) scalar("SELECT COUNT(*) FROM announcements WHERE status = 'approved' AND publish_date > ?", [date('Y-m-d')]);
$publishedTotal = (int) scalar("SELECT COUNT(*) FROM announcements WHERE status = 'published'");
$expiring = (int) scalar("SELECT COUNT(*) FROM announcements WHERE status = 'published' AND expiry_date IS NOT NULL AND expiry_date <= ?", [date('Y-m-d', strtotime('+7 days'))]);
$views = sum_views();

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Live library</span>
    <h1 style="margin-top:10px">Published announcements</h1>
    <p>Everything students can currently see, with archive controls and quick access to the public page.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="schedule.php"><?= icon('calendar', '', 15) ?> Scheduled <?php if ($scheduled): ?><span class="nav-count"><?= $scheduled ?></span><?php endif; ?></a>
    <a class="btn" href="archived.php"><?= icon('archive', '', 15) ?> Archive</a>
  </div>
</div>

<div class="report-summary">
  <div class="mini-stat"><b data-count="<?= $publishedTotal ?>">0</b><span>Published</span></div>
  <div class="mini-stat"><b data-count="<?= $scheduled ?>">0</b><span>Scheduled next</span></div>
  <div class="mini-stat"><b data-count="<?= $expiring ?>">0</b><span>Expiring in 7 days</span></div>
  <div class="mini-stat"><b data-count="<?= $views ?>" data-count-duration="1600">0</b><span>Student reads</span></div>
</div>

<div class="table-card" data-reveal>
  <div class="table-toolbar">
    <h3><?= (int) $result['total'] ?> live record(s)</h3>
    <form class="filters-inline" method="get" action="published.php">
      <span class="input-icon"><?= icon('search', '', 14) ?><input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="Search published" aria-label="Search published announcements"></span>
      <select class="select" name="unit" onchange="this.form.submit()" aria-label="Filter by unit">
        <option value="">All units</option>
        <?php foreach (units_all() as $u): ?>
          <option value="<?= e($u['slug']) ?>" <?= $unit === $u['slug'] ? 'selected' : '' ?>><?= e($u['unit_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-sm" type="submit"><?= icon('filter', '', 13) ?> Filter</button>
    </form>
  </div>

  <?php if ($result['rows']): ?>
    <div class="table-wrap">
      <table class="data">
        <thead>
          <tr>
            <th>Announcement</th>
            <th>Unit</th>
            <th>Published</th>
            <th>Expires</th>
            <th>Reads</th>
            <th style="text-align:right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['rows'] as $row): ?>
            <tr class="<?= $row['priority'] === 'urgent' ? 'is-urgent' : '' ?>">
              <td>
                <div class="cell-title">
                  <b><?= e($row['title']) ?></b>
                  <small><?= e($row['category_name']) ?><?= $row['deadline'] ? ' · deadline ' . e(fmt_date($row['deadline'])) : '' ?></small>
                </div>
              </td>
              <td><span class="cell-unit" style="--unit:<?= e($row['unit_color'] ?: '#5eead4') ?>"><span class="dot"></span><?= e($row['unit_name']) ?></span></td>
              <td><span style="font-size:11.5px"><?= e(fmt_date($row['publish_date'] ?: $row['published_at'])) ?></span></td>
              <td><span class="dim" style="font-size:11.5px"><?= e($row['expiry_date'] ? fmt_date($row['expiry_date']) : 'No expiry') ?></span></td>
              <td><span class="mono" style="font-size:10px"><?= (int) $row['views'] ?></span></td>
              <td>
                <div class="row-actions">
                  <a class="row-action" href="announcement_details.php?id=<?= (int) $row['id'] ?>" title="Open public page"><?= icon('external', '', 15) ?></a>
                  <?php if (can('review')): ?>
                    <a class="row-action" href="review_announcement.php?id=<?= (int) $row['id'] ?>" title="Inspect"><?= icon('clipboard', '', 15) ?></a>
                  <?php endif; ?>
                  <form method="post" action="published.php" data-confirm="Archive “<?= e($row['title']) ?>”? It will leave the public portal but stay searchable in the archive." data-confirm-title="Archive announcement" data-confirm-ok="Archive">
                    <?= csrf_field() ?>
                    <input type="hidden" name="archive_id" value="<?= (int) $row['id'] ?>">
                    <button class="row-action" type="submit" title="Archive"><?= icon('archive', '', 15) ?></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot">
      <span class="mono">Page <?= $pager['page'] ?> of <?= $pager['pages'] ?></span>
      <?= pagination_html($pager) ?>
    </div>
  <?php else: ?>
    <?= render_empty_state('send', 'Nothing published in this view', 'Approved announcements publish automatically on their scheduled dates. Check the scheduled queue.', 'schedule.php', 'View scheduled') ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
