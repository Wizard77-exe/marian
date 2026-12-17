<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_login();
$user = current_user();
if (!in_array($user['role'], [ROLE_MANAGER, ROLE_ADMIN], true)) {
    redirect('dashboard.php');
}

$page_title = 'My announcements';
$page_crumb = 'Content';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    verify_csrf();
    $ann = announcement_find((int) $_POST['delete_id']);
    if ($ann && can_edit_announcement($ann) && $ann['status'] === 'draft') {
        foreach (announcement_attachments((int) $ann['id']) as $att) {
            delete_attachment((int) $att['id']);
        }
        delete_announcement_media((int) $ann['id']);
        q('DELETE FROM events WHERE announcement_id = ?', [(int) $ann['id']]);
        q('DELETE FROM announcements WHERE id = ?', [(int) $ann['id']]);
        log_audit('delete', 'announcement', (int) $ann['id'], 'Deleted draft “' . $ann['title'] . '”.');
        flash('ok', 'Draft deleted.');
    } else {
        flash('error', 'Only your own drafts can be deleted.');
    }
    redirect('my_announcements.php');
}

$status = trim((string) ($_GET['status'] ?? ''));
$q      = trim((string) ($_GET['q'] ?? ''));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$per    = 10;

$filters = ['user_id' => (int) $user['id'], 'keyword' => $q, 'limit' => $per, 'offset' => ($page - 1) * $per, 'sort' => 'latest'];
if ($status && in_array($status, ['draft', 'pending', 'approved', 'published', 'returned', 'rejected', 'archived'], true)) {
    $filters['status'] = $status;
} else {
    $status = '';
}
$result = announcement_search($filters);
$pager  = paginate($result['total'], $page, $per);
$counts = own_status_counts((int) $user['id']);

$tabs = [
    ''          => 'All',
    'draft'     => 'Drafts',
    'pending'   => 'Pending',
    'returned'  => 'Returned',
    'published' => 'Published',
    'rejected'  => 'Rejected',
    'archived'  => 'Archived',
];

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Content workspace</span>
    <h1 style="margin-top:10px">My announcements</h1>
    <p>Everything you have authored, from first draft to archived record. <?= $counts['draft'] ?? 0 ?> draft(s) saved.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn btn-primary" href="create_announcement.php"><?= icon('plus', '', 15) ?> New announcement</a>
  </div>
</div>

<div class="table-card" data-reveal>
  <div class="table-toolbar">
    <div class="filters-inline">
      <?php foreach ($tabs as $key => $label): ?>
        <a class="btn btn-sm <?= $status === $key ? 'btn-soft' : 'btn-ghost' ?>" href="<?= e(page_url(['status' => $key ?: null, 'page' => null])) ?>">
          <?= e($label) ?><?php if ($key && !empty($counts[$key])): ?> <span class="mono" style="font-size:9px;opacity:.7"><?= (int) $counts[$key] ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
    <form class="filters-inline" method="get" action="my_announcements.php">
      <?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
      <span class="input-icon">
        <?= icon('search', '', 15) ?>
        <input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="Search my content" aria-label="Search my announcements">
      </span>
    </form>
  </div>

  <?php if ($result['rows']): ?>
    <div class="table-wrap">
      <table class="data">
        <thead>
          <tr>
            <th>Announcement</th>
            <th>Unit</th>
            <th>Status</th>
            <th>Priority</th>
            <th>Updated</th>
            <th style="text-align:right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['rows'] as $row): ?>
            <tr class="<?= $row['priority'] === 'urgent' ? 'is-urgent' : '' ?>">
              <td>
                <div class="cell-title">
                  <b><?= e($row['title']) ?></b>
                  <small><?= icon('calendar', '', 11) ?><?= e(fmt_date($row['publish_date'] ?: $row['created_at'])) ?><?= $row['deadline'] ? ' · deadline ' . e(fmt_date($row['deadline'])) : '' ?></small>
                </div>
              </td>
              <td>
                <span class="cell-unit" style="--unit:<?= e($row['unit_color'] ?: '#5eead4') ?>"><span class="dot"></span><?= e($row['unit_name']) ?></span>
              </td>
              <td><?= status_badge((string) $row['status']) ?></td>
              <td><?= priority_badge((string) $row['priority']) ?></td>
              <td><span class="dim" style="font-size:11.5px"><?= e(time_ago($row['updated_at'] ?: $row['created_at'])) ?></span></td>
              <td>
                <div class="row-actions">
                  <a class="row-action" href="preview_announcement.php?id=<?= (int) $row['id'] ?>" title="Preview"><?= icon('eye', '', 15) ?></a>
                  <?php if (can_edit_announcement($row)): ?>
                    <a class="row-action" href="edit_announcement.php?id=<?= (int) $row['id'] ?>" title="Edit"><?= icon('edit', '', 15) ?></a>
                  <?php endif; ?>
                  <?php if ($row['status'] === 'published'): ?>
                    <a class="row-action" href="announcement_details.php?id=<?= (int) $row['id'] ?>" title="View public page"><?= icon('external', '', 15) ?></a>
                  <?php endif; ?>
                  <?php if ($row['status'] === 'draft'): ?>
                    <form method="post" action="my_announcements.php" data-confirm="Delete this draft permanently? This cannot be undone." data-confirm-title="Delete draft" data-confirm-ok="Delete">
                      <?= csrf_field() ?>
                      <input type="hidden" name="delete_id" value="<?= (int) $row['id'] ?>">
                      <button class="row-action is-danger" title="Delete draft" type="submit"><?= icon('trash', '', 15) ?></button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot">
      <span class="mono"><?= (int) $result['total'] ?> record(s)</span>
      <?= pagination_html($pager) ?>
    </div>
  <?php else: ?>
    <?= render_empty_state('megaphone', 'Nothing in this view', $q ? 'No announcement matches that search.' : 'Start with a draft, then submit it for approval when it is ready.', 'create_announcement.php', 'Create an announcement') ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
