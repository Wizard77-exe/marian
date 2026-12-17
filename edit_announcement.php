<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';
require_once __DIR__ . '/includes/announcement_form.php';

require_login();
$user = current_user();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$ann = $id ? announcement_find($id) : null;

if (!$ann || !can_edit_announcement($ann)) {
    flash('error', 'That announcement cannot be edited with your account or in its current state.');
    redirect('my_announcements.php');
}

$page_title = 'Edit announcement';
$page_crumb = 'Authoring';
$units = units_all();
$categories = categories_all();

/* Remove an attachment through a signed GET action. */
if (isset($_GET['remove_attachment'])) {
    $token = (string) ($_GET['_token'] ?? '');
    if (hash_equals(csrf_token(), $token)) {
        $att = one('SELECT * FROM announcement_attachments WHERE id = ? AND announcement_id = ?', [(int) $_GET['remove_attachment'], $id]);
        if ($att) {
            delete_attachment((int) $att['id']);
            log_audit('edit', 'announcement', $id, 'Removed attachment “' . $att['file_name'] . '”.');
            flash('ok', 'Attachment removed.');
        }
    }
    redirect('edit_announcement.php?id=' . $id);
}

/* Remove an inline photo/audio/video through a signed GET action. */
if (isset($_GET['remove_media'])) {
    $token = (string) ($_GET['_token'] ?? '');
    if (hash_equals(csrf_token(), $token)) {
        $media = one('SELECT * FROM announcement_media WHERE id = ? AND announcement_id = ?', [(int) $_GET['remove_media'], $id]);
        if ($media) {
            delete_media((int) $media['id']);
            log_audit('edit', 'announcement', $id, 'Removed inline ' . media_kind_of($media) . ' “' . $media['file_name'] . '”.');
            flash('ok', 'Media removed from the post.');
        }
    }
    redirect('edit_announcement.php?id=' . $id);
}

$existingAttachments = announcement_attachments($id);
$existingMedia = announcement_media($id);
$existingEvent = one('SELECT * FROM events WHERE announcement_id = ?', [$id]);

$values = [
    'id'           => $id,
    'title'        => $ann['title'],
    'summary'      => $ann['summary'] ?? '',
    'content'      => $ann['content'],
    'category_id'  => (int) $ann['category_id'],
    'unit_id'      => (int) $ann['unit_id'],
    'priority'     => $ann['priority'],
    'event_date'   => $ann['event_date'] ?? '',
    'deadline'     => $ann['deadline'] ?? '',
    'location'     => $ann['location'] ?? '',
    'publish_date' => $ann['publish_date'] ?: date('Y-m-d'),
    'expiry_date'  => $ann['expiry_date'] ?? '',
    'is_featured'  => (int) $ann['is_featured'],
    'start_time'   => $existingEvent['start_time'] ?? '',
    'end_time'     => $existingEvent['end_time'] ?? '',
    'attachments'  => $existingAttachments,
    'media'        => $existingMedia,
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (isset($_POST['delete_attachment'])) {
        $att = one('SELECT * FROM announcement_attachments WHERE id = ? AND announcement_id = ?', [(int) $_POST['delete_attachment'], $id]);
        if ($att) {
            delete_attachment((int) $att['id']);
            log_audit('edit', 'announcement', $id, 'Removed attachment “' . $att['file_name'] . '”.');
            flash('ok', 'Attachment removed.');
        }
        redirect('edit_announcement.php?id=' . $id);
    }

    [$fields, $errors] = read_announcement_form($user, $ann);
    $values = array_merge($values, $fields);
    $action = (string) ($_POST['action'] ?? 'save');
    $submit = $action === 'submit';

    if (!$errors) {
        $newStatus = $submit ? 'pending' : $ann['status'];
        if (!$submit && in_array($ann['status'], ['returned', 'rejected'], true)) {
            $newStatus = 'draft';
        }
        if ($user['role'] === ROLE_ADMIN && $ann['status'] === 'published' && !$submit) {
            $newStatus = 'published';
        }

        $update = [
            'unit_id'      => $fields['unit_id'],
            'category_id'  => $fields['category_id'],
            'title'        => $fields['title'],
            'summary'      => $fields['summary'] ?: null,
            'content'      => $fields['content'],
            'priority'     => $fields['priority'],
            'status'       => $newStatus,
            'event_date'   => $fields['event_date'],
            'deadline'     => $fields['deadline'],
            'location'     => $fields['location'],
            'publish_date' => $fields['publish_date'],
            'expiry_date'  => $fields['expiry_date'],
            'is_featured'  => $fields['is_featured'],
            'updated_at'   => date('Y-m-d H:i:s'),
        ];
        if ($ann['slug'] === '' || $ann['slug'] === null) {
            $update['slug'] = unique_slug($fields['title'], $id);
        }
        update_row('announcements', $id, $update);

        $upload = upload_attachment($id, $_FILES['attachment'] ?? []);
        if (!$upload['ok']) {
            flash('warning', $upload['error']);
        }

        $mediaUpload = upload_media($id, $_FILES['media'] ?? []);
        if ($mediaUpload['errors']) {
            flash('warning', implode(' ', $mediaUpload['errors']));
        }

        save_announcement_event($id, $fields);

        log_audit($submit ? 'submit' : 'edit', 'announcement', $id,
            ($submit ? 'Resubmitted' : 'Edited') . ' “' . $fields['title'] . '”.');

        if ($submit) {
            notify_role(ROLE_APPROVER, $user['full_name'] . ' submitted “' . $fields['title'] . '” for approval.', 'pending_approvals.php', 'info');
            flash('ok', 'Resubmitted. The SAS coordinator has been notified.');
        } else {
            flash('ok', 'Changes saved.');
        }
        redirect('preview_announcement.php?id=' . $id);
    }
    $values['attachments'] = announcement_attachments($id);
    $values['media'] = announcement_media($id);
}

$GLOBALS['form_errors'] = $errors;
$reviewHistory = announcement_reviews($id);

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Editing · <?= e(status_meta((string) $ann['status'])['label']) ?></span>
    <h1 style="margin-top:10px"><?= e(excerpt($ann['title'], 72)) ?></h1>
    <p>Last updated <?= e(fmt_datetime($ann['updated_at'] ?: $ann['created_at'])) ?>. <?= $user['role'] === ROLE_ADMIN ? 'Administrator edits are audit-logged.' : 'Only drafts and returned notices can be edited.' ?></p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="preview_announcement.php?id=<?= $id ?>"><?= icon('eye', '', 15) ?> Preview</a>
  </div>
</div>

<?php if ($reviewHistory && in_array($ann['status'], ['returned', 'rejected'], true)): ?>
  <div class="banner" data-type="warning">
    <?= icon('refresh', '', 17) ?>
    <div><b>Reviewer feedback</b><br>
      <?= e($reviewHistory[0]['comments'] ?: 'No comments were recorded.') ?>
      <div class="mono" style="font-size:8.5px;letter-spacing:.1em;text-transform:uppercase;color:var(--text-3);margin-top:6px">
        <?= e($reviewHistory[0]['reviewer_name']) ?> · <?= e(fmt_datetime($reviewHistory[0]['review_date'])) ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="editor-layout">
  <div>
    <form method="post" action="edit_announcement.php?id=<?= $id ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <?= announcement_form_fields($values, $units, $categories, $user) ?>
      <div class="form-actions" style="border:1px solid var(--line);border-top:0;border-radius:0 0 var(--r-md) var(--r-md)">
        <button class="btn" type="submit" name="action" value="save" data-lock-button><?= icon('check', '', 15) ?> Save changes</button>
        <span class="spacer"></span>
        <?php if (in_array($ann['status'], ['draft', 'returned', 'rejected', 'approved'], true)): ?>
          <button class="btn btn-primary" type="submit" name="action" value="submit" data-lock-button><?= icon('send', '', 15) ?> Submit for approval</button>
        <?php endif; ?>
      </div>
    </form>

    <?php if ($reviewHistory): ?>
      <div class="side-panel" style="margin-top:16px">
        <h3>Review history</h3>
        <div class="timeline">
          <?php foreach ($reviewHistory as $rev):
              $tone = $rev['decision'] === 'approved' ? 'is-ok' : ($rev['decision'] === 'returned' ? 'is-warn' : 'is-danger');
          ?>
            <div class="tl-item">
              <span class="tl-dot <?= $tone ?>"><?= icon($rev['decision'] === 'approved' ? 'check' : ($rev['decision'] === 'returned' ? 'refresh' : 'x'), '', 11) ?></span>
              <div class="tl-body">
                <b><?= e(ucfirst($rev['decision'])) ?> by <?= e($rev['reviewer_name'] ?: 'Approver') ?></b>
                <?php if ($rev['comments']): ?><p><?= e($rev['comments']) ?></p><?php endif; ?>
                <time><?= e(fmt_datetime($rev['review_date'])) ?></time>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <aside class="editor-side">
    <div class="side-panel">
      <h3>Current state</h3>
      <div class="row" style="justify-content:space-between;margin-bottom:14px">
        <?= status_badge((string) $ann['status']) ?>
        <?= priority_badge((string) $ann['priority']) ?>
      </div>
      <?= announcement_status_flow((string) $ann['status']) ?>
    </div>

    <div class="side-panel">
      <h3>Linked calendar event</h3>
      <?php if ($ann['event_date']): ?>
        <div class="detail-item"><?= icon('calendar', '', 15) ?><div><b><?= e(fmt_date($ann['event_date'], true)) ?></b><?= e($ann['location'] ?: 'Venue not specified') ?></div></div>
      <?php else: ?>
        <p style="font-size:11.5px;color:var(--text-3)">No event date set. Adding one publishes the activity to the campus calendar.</p>
      <?php endif; ?>
    </div>

    <div class="side-panel">
      <h3>Attachments</h3>
      <?php if ($existingAttachments): ?>
        <div class="attach-list">
          <?php foreach ($existingAttachments as $att): ?>
            <a class="attach-item" href="download.php?id=<?= (int) $att['id'] ?>">
              <span class="attach-ico"><?= icon(attachment_icon($att), '', 14) ?></span>
              <span style="flex:1;min-width:0"><b style="font-size:11px"><?= e($att['file_name']) ?></b><small><?= e(human_size((int) $att['file_size'])) ?></small></span>
              <?= icon('download', '', 14) ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p style="font-size:11.5px;color:var(--text-3)">No files yet. Upload a poster, PDF or form in the editor.</p>
      <?php endif; ?>
    </div>
  </aside>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
