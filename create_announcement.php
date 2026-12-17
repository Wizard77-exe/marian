<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';
require_once __DIR__ . '/includes/announcement_form.php';

require_cap('create');
$user = current_user();

$page_title = 'Create announcement';
$page_crumb = 'Authoring';

$units = units_all();
$categories = categories_all();

$values = [
    'title'        => '',
    'summary'      => '',
    'content'      => '',
    'category_id'  => 0,
    'unit_id'      => (int) ($user['unit_id'] ?? 0),
    'priority'     => 'normal',
    'event_date'   => '',
    'deadline'     => '',
    'location'     => '',
    'publish_date' => date('Y-m-d'),
    'expiry_date'  => '',
    'is_featured'  => 0,
    'start_time'   => '',
    'end_time'     => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    [$fields, $errors] = read_announcement_form($user);
    $values = array_merge($values, $fields);
    $submit = ($_POST['action'] ?? 'draft') === 'submit';

    if (!$errors) {
        $status = $submit ? 'pending' : 'draft';
        $id = insert_row('announcements', [
            'unit_id'      => $fields['unit_id'],
            'category_id'  => $fields['category_id'],
            'user_id'      => (int) $user['id'],
            'title'        => $fields['title'],
            'slug'         => unique_slug($fields['title']),
            'summary'      => $fields['summary'] ?: null,
            'content'      => $fields['content'],
            'priority'     => $fields['priority'],
            'status'       => $status,
            'event_date'   => $fields['event_date'],
            'deadline'     => $fields['deadline'],
            'location'     => $fields['location'],
            'publish_date' => $fields['publish_date'],
            'expiry_date'  => $fields['expiry_date'],
            'is_featured'  => $fields['is_featured'],
            'views'        => 0,
            'created_at'   => date('Y-m-d H:i:s'),
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);

        $upload = upload_attachment($id, $_FILES['attachment'] ?? []);
        if (!$upload['ok']) {
            flash('warning', $upload['error'] . ' The announcement itself was saved.');
        }

        $mediaUpload = upload_media($id, $_FILES['media'] ?? []);
        if ($mediaUpload['errors']) {
            flash('warning', implode(' ', $mediaUpload['errors']) . ' The announcement itself was saved.');
        }

        save_announcement_event($id, $fields);

        log_audit($submit ? 'submit' : 'create', 'announcement', $id,
            ($submit ? 'Submitted' : 'Created draft') . ' “' . $fields['title'] . '”.');

        if ($submit) {
            notify_role(ROLE_APPROVER, $user['full_name'] . ' submitted “' . $fields['title'] . '” for approval.', 'pending_approvals.php', 'info');
            flash('ok', 'Submitted for approval. The SAS coordinator will review it.');
        } else {
            flash('ok', 'Draft saved. You can keep editing it from My announcements.');
        }
        redirect('preview_announcement.php?id=' . $id);
    }
}

$GLOBALS['form_errors'] = $errors;

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Authoring studio</span>
    <h1 style="margin-top:10px">Compose an announcement</h1>
    <p>Write for students. Be specific about dates, requirements and where to go. Save a draft any time; submit when it is ready for review.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="my_announcements.php"><?= icon('arrow-left', '', 15) ?> My announcements</a>
  </div>
</div>

<?php if ($errors): ?>
  <div class="banner" data-type="danger">
    <?= icon('alert', '', 17) ?>
    <div><b>Some fields need attention.</b> Check the highlighted inputs below and try again.</div>
  </div>
<?php endif; ?>

<div class="editor-layout">
  <form method="post" action="create_announcement.php" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <?= announcement_form_fields($values, $units, $categories, $user) ?>
    <div class="form-actions" style="border:1px solid var(--line);border-top:0;border-radius:0 0 var(--r-md) var(--r-md)">
      <button class="btn" type="submit" name="action" value="draft" data-lock-button><?= icon('edit', '', 15) ?> Save draft</button>
      <span class="spacer"></span>
      <button class="btn btn-primary" type="submit" name="action" value="submit" data-lock-button>
        <?= icon('send', '', 15) ?> Submit for approval
      </button>
    </div>
  </form>

  <aside class="editor-side">
    <div class="side-panel">
      <h3>Publishing unit</h3>
      <div class="unit-mini" style="--unit:<?= e($user['unit_color'] ?: '#5eead4') ?>">
        <span class="unit-ico" style="width:38px;height:38px;border-radius:11px;display:grid;place-items:center;color:var(--unit);background:color-mix(in srgb, var(--unit) 12%, transparent);border:1px solid color-mix(in srgb, var(--unit) 28%, transparent)">
          <?= icon(unit_icon_name(['slug' => $user['unit_slug'] ?? '', 'icon' => 'building']), '', 18) ?>
        </span>
        <div>
          <b><?= e($user['unit_name'] ?: 'All units (administrator)') ?></b>
          <small><?= $user['role'] === ROLE_ADMIN ? 'Administrator can publish for any unit' : 'Assigned from your account' ?></small>
        </div>
      </div>
    </div>

    <div class="side-panel">
      <h3>Readiness checklist</h3>
      <div class="checklist">
        <div class="check-item is-done"><?= icon('check-circle', '', 14) ?> Title is specific and searchable</div>
        <div class="check-item is-done"><?= icon('check-circle', '', 14) ?> Unit assigned automatically</div>
        <div class="check-item"><?= icon('info', '', 14) ?> Add a deadline or event date if relevant</div>
        <div class="check-item"><?= icon('info', '', 14) ?> Attach the memorandum or form</div>
        <div class="check-item"><?= icon('info', '', 14) ?> Set an expiration date for time-bound notices</div>
      </div>
    </div>

    <div class="side-panel" style="background:linear-gradient(160deg, rgba(var(--accent-rgb),.08), transparent);border-color:rgba(var(--accent-rgb),.2)">
      <h3>What happens next</h3>
      <p style="font-size:11.5px;line-height:1.65;color:var(--text-2)">
        Submitting moves the announcement to <strong>pending review</strong>. The SAS coordinator can approve it,
        return it with comments, or reject it. Approved notices publish on the date you set and archive automatically after expiry.
      </p>
    </div>

    <div class="side-panel">
      <h3>Writing standard</h3>
      <p style="font-size:11.5px;line-height:1.65;color:var(--text-3)">
        Lead with the action. State who qualifies, what to prepare, where to go, and the exact cut-off.
        Avoid internal acronyms students may not recognize.
      </p>
    </div>
  </aside>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
