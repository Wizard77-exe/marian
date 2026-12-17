<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_login();
$user = current_user();
$page_title = 'Notifications';
$page_crumb = 'Account';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'read_all') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [(int) $user['id']]);
        flash('ok', 'All notifications marked as read.');
    }
    redirect('notifications.php');
}

if (isset($_GET['read'])) {
    $nid = (int) $_GET['read'];
    $note = one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$nid, (int) $user['id']]);
    if ($note) {
        q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$nid]);
        redirect($note['link'] ?: 'notifications.php');
    }
    redirect('notifications.php');
}

$rows = all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 60', [(int) $user['id']]);
$unread = unread_notifications((int) $user['id']);

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">In-system updates</span>
    <h1 style="margin-top:10px">Notifications</h1>
    <p><?= $unread ?> unread notification<?= $unread === 1 ? '' : 's' ?>. Decisions, reminders and workflow updates land here.</p>
  </div>
  <div class="page-head-actions">
    <?php if ($unread): ?>
      <form method="post" action="notifications.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="read_all">
        <button class="btn" type="submit"><?= icon('check', '', 15) ?> Mark all as read</button>
      </form>
    <?php endif; ?>
    <a class="btn" href="<?= can('review') ? 'pending_approvals.php' : 'my_announcements.php' ?>"><?= icon('arrow-right', '', 15) ?> Open workspace</a>
  </div>
</div>

<?php if ($rows): ?>
  <div class="notif-list" data-stagger>
    <?php foreach ($rows as $note): ?>
      <div class="notif-row <?= (int) $note['is_read'] === 0 ? 'is-unread' : '' ?>" data-reveal>
        <span class="notif-ico" data-type="<?= e($note['type']) ?>"><?= icon($note['type'] === 'warning' ? 'alert' : ($note['type'] === 'success' ? 'check' : ($note['type'] === 'error' ? 'x-circle' : 'info')), '', 15) ?></span>
        <div class="notif-body">
          <p><?= e($note['message']) ?></p>
          <time><?= e(fmt_datetime($note['created_at'])) ?> · <?= e(time_ago($note['created_at'])) ?></time>
        </div>
        <?php if ((int) $note['is_read'] === 0): ?><span class="unread-dot" title="Unread"></span><?php endif; ?>
        <?php if ($note['link']): ?>
          <a class="btn btn-sm btn-ghost" href="notifications.php?read=<?= (int) $note['id'] ?>">Open <?= icon('arrow-right', '', 13) ?></a>
        <?php else: ?>
          <a class="btn btn-sm btn-ghost" href="notifications.php?read=<?= (int) $note['id'] ?>">Mark read</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <div class="panel" data-reveal>
    <?= render_empty_state('bell', 'Nothing here yet', 'When an announcement is approved, returned or published, the system will notify you here.', 'dashboard.php', 'Back to dashboard') ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
