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

$page_title = 'Scheduled publication';
$page_crumb = 'Publishing';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['publish_id'])) {
    verify_csrf();
    $ann = announcement_find((int) $_POST['publish_id']);
    if ($ann && $ann['status'] === 'approved') {
        update_row('announcements', (int) $ann['id'], [
            'status'       => 'published',
            'publish_date' => date('Y-m-d'),
            'published_at' => date('Y-m-d H:i:s'),
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);
        log_audit('publish', 'announcement', (int) $ann['id'], 'Published “' . $ann['title'] . '” ahead of schedule.');
        notify_user((int) $ann['user_id'], 'Your announcement “' . $ann['title'] . '” is now live.', 'my_announcements.php', 'success');
        flash('ok', 'Announcement published immediately.');
    }
    redirect('schedule.php');
}

$rows = all(
    "SELECT a.*, u.unit_name, u.color AS unit_color, us.full_name AS author_name
       FROM announcements a
       LEFT JOIN sas_units u ON u.id = a.unit_id
       LEFT JOIN users us ON us.id = a.user_id
      WHERE a.status = 'approved'
      ORDER BY a.publish_date ASC, a.id ASC"
);

$recentlyPublished = all(
    "SELECT a.*, u.unit_name, u.color AS unit_color FROM announcements a LEFT JOIN sas_units u ON u.id = a.unit_id
      WHERE a.status = 'published' AND a.published_at >= ? ORDER BY a.published_at DESC LIMIT 5",
    [date('Y-m-d H:i:s', strtotime('-14 days'))]
);

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Publishing engine</span>
    <h1 style="margin-top:10px">Scheduled publication</h1>
    <p>Approved notices waiting for their publication date. The system publishes them automatically at the start of the scheduled day.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="published.php"><?= icon('send', '', 15) ?> Published</a>
  </div>
</div>

<?php if ($rows): ?>
  <div class="banner" data-type="info">
    <?= icon('calendar', '', 17) ?>
    <div><b><?= count($rows) ?> notice<?= count($rows) === 1 ? '' : 's' ?> in the pipeline.</b> Publishing early is recorded in the audit trail and notifies the author.</div>
  </div>

  <div class="table-card" data-reveal>
    <div class="table-wrap">
      <table class="data">
        <thead>
          <tr><th>Announcement</th><th>Unit</th><th>Author</th><th>Scheduled for</th><th>Expires</th><th style="text-align:right">Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php $days = days_until($row['publish_date']); ?>
            <tr>
              <td><div class="cell-title"><b><?= e($row['title']) ?></b><small><?= e(ucfirst($row['priority'])) ?> priority</small></div></td>
              <td><span class="cell-unit" style="--unit:<?= e($row['unit_color'] ?: '#5eead4') ?>"><span class="dot"></span><?= e($row['unit_name']) ?></span></td>
              <td><span style="font-size:11.5px"><?= e($row['author_name']) ?></span></td>
              <td>
                <div style="display:flex;flex-direction:column;gap:3px">
                  <span style="font-size:12px;color:var(--text)"><?= e(fmt_date($row['publish_date'], true)) ?></span>
                  <span class="chip chip-dot" style="font-size:8.5px;padding:3px 8px;width:max-content"><?= $days !== null && $days > 0 ? 'in ' . $days . ' day' . ($days === 1 ? '' : 's') : 'due now' ?></span>
                </div>
              </td>
              <td><span class="dim" style="font-size:11.5px"><?= e($row['expiry_date'] ? fmt_date($row['expiry_date']) : '—') ?></span></td>
              <td>
                <div class="row-actions" style="opacity:1">
                  <a class="row-action" href="preview_announcement.php?id=<?= (int) $row['id'] ?>" title="Preview"><?= icon('eye', '', 15) ?></a>
                  <form method="post" action="schedule.php" data-confirm="Publish “<?= e($row['title']) ?>” now, ahead of its scheduled date?" data-confirm-title="Publish now" data-confirm-ok="Publish now">
                    <?= csrf_field() ?>
                    <input type="hidden" name="publish_id" value="<?= (int) $row['id'] ?>">
                    <button class="btn btn-sm btn-primary" type="submit"><?= icon('send', '', 13) ?> Publish now</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php else: ?>
  <div class="panel" data-reveal>
    <?= render_empty_state('calendar', 'Nothing scheduled', 'Approved announcements with a future publication date will wait here. Approve content in the review desk to fill the pipeline.', 'pending_approvals.php', 'Open the review desk') ?>
  </div>
<?php endif; ?>

<?php if ($recentlyPublished): ?>
  <div class="page-section">
    <div class="section-title"><h2>Published in the last 14 days</h2><span class="mono">Automatic</span></div>
    <div class="queue">
      <?php foreach ($recentlyPublished as $row): ?>
        <a class="queue-item" href="announcement_details.php?id=<?= (int) $row['id'] ?>">
          <?= icon('send', '', 15) ?>
          <span class="queue-body"><b><?= e($row['title']) ?></b><small><?= e($row['unit_name']) ?> · <?= e(fmt_datetime($row['published_at'])) ?></small></span>
          <span class="queue-arrow"><?= icon('external', '', 14) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
