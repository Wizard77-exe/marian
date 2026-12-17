<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_login();
$user = current_user();
if (!in_array($user['role'], [ROLE_ADMIN, ROLE_APPROVER], true)) {
    redirect('my_announcements.php');
}
sync_announcements();

$page_title = 'All announcements';
$page_crumb = 'Content';

$q      = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$unit   = trim((string) ($_GET['unit'] ?? ''));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$per    = 15;
$view   = (string) ($_GET['view'] ?? '');

$filters = ['keyword' => $q, 'unit_slug' => $unit, 'limit' => $per, 'offset' => ($page - 1) * $per, 'sort' => 'latest'];
if ($status && in_array($status, ['draft', 'pending', 'approved', 'published', 'returned', 'rejected', 'archived'], true)) {
    $filters['status'] = $status;
}
$result = announcement_search($filters);
$rows = $result['rows'];

/* Approvers should not see unpublished drafts before submission. */
if ($user['role'] === ROLE_APPROVER) {
    $rows = array_values(array_filter($rows, fn($r) => $r['status'] !== 'draft'));
}
$pager = paginate($result['total'], $page, $per);
$counts = counts_by_status();

$tabs = ['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'published' => 'Published', 'returned' => 'Returned', 'archived' => 'Archived'];

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Content ledger</span>
    <h1 style="margin-top:10px">All announcements</h1>
    <p>A single register of every announcement in the system, across all eleven SAS units.</p>
  </div>
  <div class="page-head-actions">
    <?php if (can('create')): ?><a class="btn btn-primary" href="create_announcement.php"><?= icon('plus', '', 15) ?> New announcement</a><?php endif; ?>
    <a class="btn" href="reports.php"><?= icon('chart', '', 15) ?> Reports</a>
  </div>
</div>

<div class="report-summary">
  <div class="mini-stat"><b data-count="<?= array_sum($counts) ?>">0</b><span>Total records</span></div>
  <div class="mini-stat"><b data-count="<?= $counts['published'] ?? 0 ?>">0</b><span>Published</span></div>
  <div class="mini-stat"><b data-count="<?= $counts['pending'] ?? 0 ?>">0</b><span>Pending</span></div>
  <div class="mini-stat"><b data-count="<?= ($counts['returned'] ?? 0) + ($counts['rejected'] ?? 0) ?>">0</b><span>Returned / rejected</span></div>
</div>

<div class="table-card" data-reveal>
  <div class="table-toolbar">
    <div class="filters-inline">
      <?php foreach ($tabs as $key => $label): ?>
        <a class="btn btn-sm <?= $status === $key ? 'btn-soft' : 'btn-ghost' ?>" href="<?= e(page_url(['status' => $key ?: null, 'page' => null, 'view' => null])) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <form class="filters-inline" method="get" action="all_announcements.php">
      <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
      <span class="input-icon"><?= icon('search', '', 14) ?><input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="Search title or content" aria-label="Search"></span>
      <select class="select" name="unit" onchange="this.form.submit()" aria-label="Filter by unit">
        <option value="">All units</option>
        <?php foreach (units_all() as $u): ?>
          <option value="<?= e($u['slug']) ?>" <?= $unit === $u['slug'] ? 'selected' : '' ?>><?= e($u['unit_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-sm" type="submit"><?= icon('filter', '', 13) ?> Filter</button>
    </form>
  </div>

  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>Announcement</th><th>Unit</th><th>Author</th><th>Status</th><th>Priority</th><th>Updated</th><th style="text-align:right">Actions</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr class="<?= $row['priority'] === 'urgent' ? 'is-urgent' : '' ?>">
              <td><div class="cell-title"><b><?= e($row['title']) ?></b><small><?= e($row['category_name']) ?> · <?= e(fmt_date($row['publish_date'] ?: $row['created_at'])) ?></small></div></td>
              <td><span class="cell-unit" style="--unit:<?= e($row['unit_color'] ?: '#5eead4') ?>"><span class="dot"></span><?= e($row['unit_name']) ?></span></td>
              <td><span style="font-size:11.5px"><?= e($row['author_name'] ?: '—') ?></span></td>
              <td><?= status_badge((string) $row['status']) ?></td>
              <td><?= priority_badge((string) $row['priority']) ?></td>
              <td><span class="dim" style="font-size:11.5px"><?= e(time_ago($row['updated_at'] ?: $row['created_at'])) ?></span></td>
              <td>
                <div class="row-actions">
                  <a class="row-action" href="preview_announcement.php?id=<?= (int) $row['id'] ?>" title="Preview"><?= icon('eye', '', 15) ?></a>
                  <?php if ($row['status'] === 'pending' && can_review()): ?>
                    <a class="row-action is-ok" href="review_announcement.php?id=<?= (int) $row['id'] ?>" title="Review"><?= icon('clipboard', '', 15) ?></a>
                  <?php endif; ?>
                  <?php if (is_admin()): ?>
                    <a class="row-action" href="edit_announcement.php?id=<?= (int) $row['id'] ?>" title="Edit"><?= icon('edit', '', 15) ?></a>
                  <?php endif; ?>
                  <?php if ($row['status'] === 'published'): ?>
                    <a class="row-action" href="announcement_details.php?id=<?= (int) $row['id'] ?>" title="Public page"><?= icon('external', '', 15) ?></a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="mono"><?= (int) $result['total'] ?> record(s)</span><?= pagination_html($pager) ?></div>
  <?php else: ?>
    <?= render_empty_state('megaphone', 'No records matched', 'Adjust the filters or search keyword to widen the view.', 'all_announcements.php', 'Reset filters') ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
