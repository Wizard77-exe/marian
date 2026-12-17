<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';
require_once __DIR__ . '/includes/announcement_form.php';

require_login();
$user = current_user();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$ann = $id ? announcement_find($id) : null;

if (!$ann) {
    flash('error', 'Announcement not found.');
    redirect('dashboard.php');
}

$isOwner = (int) $ann['user_id'] === (int) $user['id'];
if (!$isOwner && !in_array($user['role'], [ROLE_ADMIN, ROLE_APPROVER], true)) {
    flash('error', 'You do not have access to that announcement.');
    redirect('dashboard.php');
}

$page_title = 'Preview announcement';
$page_crumb = 'Authoring';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_for_review'])) {
    verify_csrf();
    if (can_edit_announcement($ann) && in_array($ann['status'], ['draft', 'returned', 'rejected'], true)) {
        update_row('announcements', $id, ['status' => 'pending', 'updated_at' => date('Y-m-d H:i:s')]);
        log_audit('submit', 'announcement', $id, 'Submitted “' . $ann['title'] . '” for approval.');
        notify_role(ROLE_APPROVER, $user['full_name'] . ' submitted “' . $ann['title'] . '” for approval.', 'pending_approvals.php', 'info');
        flash('ok', 'Submitted for approval.');
    }
    redirect('preview_announcement.php?id=' . $id);
}

$attachments = announcement_attachments($id);
$media = announcement_media($id);
$events = announcement_events($id);
$reviews = announcement_reviews($id);

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Preview · <?= e(status_meta((string) $ann['status'])['label']) ?></span>
    <h1 style="margin-top:10px"><?= e(excerpt($ann['title'], 76)) ?></h1>
    <p>This is exactly how the notice will read on the public portal. <?= $ann['status'] === 'published' ? 'It is live now.' : 'It is not visible to students yet.' ?></p>
  </div>
  <div class="page-head-actions">
    <?php if (can_edit_announcement($ann)): ?>
      <a class="btn" href="edit_announcement.php?id=<?= $id ?>"><?= icon('edit', '', 15) ?> Edit</a>
    <?php endif; ?>
    <?php if (in_array($ann['status'], ['draft', 'returned', 'rejected'], true) && can_edit_announcement($ann)): ?>
      <form method="post" action="preview_announcement.php?id=<?= $id ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn btn-primary" type="submit" name="submit_for_review" value="1"><?= icon('send', '', 15) ?> Submit for approval</button>
      </form>
    <?php elseif ($ann['status'] === 'published'): ?>
      <a class="btn btn-primary" href="announcement_details.php?id=<?= $id ?>"><?= icon('external', '', 15) ?> Open public page</a>
    <?php elseif (can_review()): ?>
      <a class="btn btn-primary" href="review_announcement.php?id=<?= $id ?>"><?= icon('clipboard', '', 15) ?> Review</a>
    <?php endif; ?>
  </div>
</div>

<div class="review-layout">
  <div class="review-doc">
    <div class="review-doc-head">
      <div class="row" style="gap:8px;flex-wrap:wrap">
        <span class="chip chip-accent"><?= e($ann['category_name'] ?? 'Announcement') ?></span>
        <?= priority_badge((string) $ann['priority']) ?>
        <?= status_badge((string) $ann['status']) ?>
      </div>
      <h2><?= e($ann['title']) ?></h2>
      <div class="review-meta">
        <span><?= icon('building', '', 13) ?><?= e($ann['unit_name']) ?></span>
        <span><?= icon('user', '', 13) ?><?= e($ann['author_name'] ?: 'Unknown author') ?></span>
        <span><?= icon('calendar', '', 13) ?>Publish <?= e(fmt_date($ann['publish_date'], true)) ?></span>
        <?php if ($ann['deadline']): ?><span><?= icon('clock', '', 13) ?>Deadline <?= e(fmt_date($ann['deadline'], true)) ?></span><?php endif; ?>
        <?php if ($ann['expiry_date']): ?><span><?= icon('archive', '', 13) ?>Expires <?= e(fmt_date($ann['expiry_date'], true)) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="review-body">
      <?php if ($ann['summary']): ?>
        <p style="font-family:var(--font-display);font-size:16.5px;line-height:1.55;letter-spacing:-.02em;color:var(--text);margin-bottom:22px"><?= e($ann['summary']) ?></p>
      <?php endif; ?>
      <div class="prose"><?= nl2p($ann['content']) ?></div>

      <?= inline_media_html($media) ?>

      <?php if ($events): ?>
        <div style="margin-top:24px;padding-top:18px;border-top:1px solid var(--line)">
          <div class="meta-grid">
            <?php foreach ($events as $ev): ?>
              <div class="meta-cell"><b>Event</b><span><?= e(fmt_date($ev['start_date'], true)) ?><?= $ev['start_time'] ? ' · ' . e($ev['start_time']) : '' ?><?= $ev['end_time'] ? '–' . e($ev['end_time']) : '' ?></span></div>
              <div class="meta-cell"><b>Venue</b><span><?= e($ev['location'] ?: 'Not specified') ?></span></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($attachments): ?>
        <div style="margin-top:24px;padding-top:18px;border-top:1px solid var(--line)">
          <div class="mono" style="font-size:9px;letter-spacing:.14em;text-transform:uppercase;color:var(--text-3);margin-bottom:10px">Attachments</div>
          <div class="attach-list">
            <?php foreach ($attachments as $att): ?>
              <a class="attach-item" href="download.php?id=<?= (int) $att['id'] ?>">
                <span class="attach-ico"><?= icon(attachment_icon($att), '', 14) ?></span>
                <span style="flex:1;min-width:0"><b><?= e($att['file_name']) ?></b><small><?= e(human_size((int) $att['file_size'])) ?></small></span>
                <?= icon('download', '', 14) ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <aside class="review-panel">
    <div class="side-panel">
      <h3>Workflow</h3>
      <?= announcement_status_flow((string) $ann['status']) ?>
      <p style="font-size:11px;color:var(--text-3);margin-top:14px;line-height:1.55">
        <?php if ($ann['status'] === 'draft'): ?>Not submitted yet. Submit when the content is complete.
        <?php elseif ($ann['status'] === 'pending'): ?>Waiting for the SAS coordinator. You will be notified of the decision.
        <?php elseif ($ann['status'] === 'approved'): ?>Approved. It publishes automatically on <?= e(fmt_date($ann['publish_date'], true)) ?>.
        <?php elseif ($ann['status'] === 'returned'): ?>Returned for revision. Read the comments, update, then resubmit.
        <?php elseif ($ann['status'] === 'rejected'): ?>Rejected. A new submission or formal resubmission is required.
        <?php elseif ($ann['status'] === 'published'): ?>Live on the public portal. It archives automatically after expiry.
        <?php else: ?>Archived and retained for reference.<?php endif; ?>
      </p>
    </div>

    <?php if ($reviews): ?>
      <div class="side-panel">
        <h3>Review history</h3>
        <div class="timeline">
          <?php foreach ($reviews as $rev):
              $tone = $rev['decision'] === 'approved' ? 'is-ok' : ($rev['decision'] === 'returned' ? 'is-warn' : 'is-danger');
          ?>
            <div class="tl-item">
              <span class="tl-dot <?= $tone ?>"><?= icon($rev['decision'] === 'approved' ? 'check' : ($rev['decision'] === 'returned' ? 'refresh' : 'x'), '', 11) ?></span>
              <div class="tl-body">
                <b><?= e(ucfirst($rev['decision'])) ?> · <?= e($rev['reviewer_name'] ?: 'Approver') ?></b>
                <?php if ($rev['comments']): ?><p><?= e($rev['comments']) ?></p><?php endif; ?>
                <time><?= e(fmt_datetime($rev['review_date'])) ?></time>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="side-panel">
      <h3>Publication window</h3>
      <div class="detail-list">
        <div class="detail-item"><?= icon('send', '', 14) ?><div><b>Publish date</b><?= e(fmt_date($ann['publish_date'], true)) ?></div></div>
        <div class="detail-item"><?= icon('archive', '', 14) ?><div><b>Expiration</b><?= e($ann['expiry_date'] ? fmt_date($ann['expiry_date'], true) : 'No expiry set') ?></div></div>
        <?php if ($ann['deadline']): ?><div class="detail-item"><?= icon('clock', '', 14) ?><div><b>Deadline</b><?= e(fmt_date($ann['deadline'], true)) ?></div></div><?php endif; ?>
      </div>
    </div>
  </aside>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
