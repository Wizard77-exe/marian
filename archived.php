<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_login();
if (!can('archive') && !is_admin()) {
    flash('error', 'Archive management is limited to approvers and administrators.');
    redirect('dashboard.php');
}
sync_announcements();

$page_title = 'Archived announcements';
$page_crumb = 'Publishing';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_id'])) {
    verify_csrf();
    $ann = announcement_find((int) $_POST['restore_id']);
    if ($ann && $ann['status'] === 'archived') {
        update_row('announcements', (int) $ann['id'], [
            'status'       => 'approved',
            'publish_date' => date('Y-m-d'),
            'expiry_date'  => null,
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);
        log_audit('restore', 'announcement', (int) $ann['id'], 'Restored “' . $ann['title'] . '” from the archive.');
        notify_user((int) $ann['user_id'], 'Your announcement “' . $ann['title'] . '” was restored and republished.', 'my_announcements.php', 'success');
        flash('ok', 'Announcement restored. It will publish immediately.');
    }
    redirect('archived.php');
}

$q    = trim((string) ($_GET['q'] ?? ''));
$unit = trim((string) ($_GET['unit'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$per  = 15;

$result = announcement_search(['status' => 'archived', 'keyword' => $q, 'unit_slug' => $unit, 'limit' => $per, 'offset' => ($page - 1) * $per, 'sort' => 'oldest']);
$pager = paginate($result['total'], $page, $per);
$permanent = 0;
foreach ($result['rows'] as $row) {
    if (!empty($row['expiry_date']) && $row['expiry_date'] < date('Y-m-d', strtotime('-90 days'))) {
        $permanent++;
    }
}

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Records retention</span>
    <h1 style="margin-top:10px">Archive</h1>
    <p>Expired notices are moved here automatically. Restoring a record republishes it and clears its expiration date.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="reports.php"><?= icon('chart', '', 15) ?> Reports</a>
  </div>
</div>

<div class="report-summary">
  <div class="mini-stat"><b data-count="<?= (int) scalar("SELECT COUNT(*) FROM announcements WHERE status='archived'") ?>">0</b><span>Archived records</span></div>
  <div class="mini-stat"><b data-count="<?= $permanent ?>">0</b><span>Older than 90 days</span></div>
  <div class="mini-stat"><b data-count="<?= (int) scalar("SELECT COUNT(*) FROM announcement_attachments") ?>">0</b><span>Stored files</span></div>
  <div class="mini-stat"><b data-count="<?= (int) scalar("SELECT COUNT(*) FROM events WHERE start_date < ?", [date('Y-m-d')]) ?>">0</b><span>Past events</span></div>
</div>

<div class="table-card" data-reveal>
  <div class="table-toolbar">
    <h3><?= (int) $result['total'] ?> archived record(s)</h3>
    <form class="filters-inline" method="get" action="archived.php">
      <span class="input-icon"><?= icon('search', '', 14) ?><input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="Search archive" aria-label="Search archive"></span>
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
        <thead><tr><th>Announcement</th><th>Unit</th><th>Published</th><th>Expired</th><th>Reads</th><th style="text-align:right">Action</th></tr></thead>
        <tbody>
          <?php foreach ($result['rows'] as $row): ?>
            <tr>
              <td><div class="cell-title"><b><?= e($row['title']) ?></b><small><?= e($row['category_name']) ?></small></div></td>
              <td><span class="cell-unit" style="--unit:<?= e($row['unit_color'] ?: '#5eead4') ?>"><span class="dot"></span><?= e($row['unit_name']) ?></span></td>
              <td><span style="font-size:11.5px"><?= e(fmt_date($row['publish_date'] ?: $row['created_at'])) ?></span></td>
              <td><span class="dim" style="font-size:11.5px"><?= e($row['expiry_date'] ? fmt_date($row['expiry_date']) : 'Manual archive') ?></span></td>
              <td><span class="mono" style="font-size:10px"><?= (int) $row['views'] ?></span></td>
              <td>
                <div class="row-actions" style="opacity:1">
                  <a class="row-action" href="announcement_details.php?id=<?= (int) $row['id'] ?>" title="Read"><?= icon('eye', '', 15) ?></a>
                  <form method="post" action="archived.php" data-confirm="Restore “<?= e($row['title']) ?>”? It will be republished immediately and its expiration cleared." data-confirm-title="Restore announcement" data-confirm-ok="Restore">
                    <?= csrf_field() ?>
                    <input type="hidden" name="restore_id" value="<?= (int) $row['id'] ?>">
                    <button class="row-action is-ok" type="submit" title="Restore"><?= icon('refresh', '', 15) ?></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="mono">Page <?= $pager['page'] ?> of <?= $pager['pages'] ?></span><?= pagination_html($pager) ?></div>
  <?php else: ?>
    <?= render_empty_state('archive', 'The archive is empty', 'Nothing has expired or been archived yet. Notices move here automatically after their expiration date.', 'published.php', 'View published') ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
