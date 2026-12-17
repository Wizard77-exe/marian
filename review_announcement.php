<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';
require_once __DIR__ . '/includes/announcement_form.php';

require_reviewer();
$user = current_user();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$ann = $id ? announcement_find($id) : null;

if (!$ann) {
    flash('error', 'Announcement not found.');
    redirect('pending_approvals.php');
}

$page_title = 'Review announcement';
$page_crumb = 'Review desk';
$reviews = announcement_reviews($id);
$attachments = announcement_attachments($id);
$media = announcement_media($id);
$events = announcement_events($id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $decision = (string) ($_POST['decision'] ?? '');
    $comments = trim((string) ($_POST['comments'] ?? ''));
    $publishNow = !empty($_POST['publish_now']);

    if (!in_array($decision, ['approved', 'returned', 'rejected'], true)) {
        flash('error', 'Select a valid decision.');
    } elseif (in_array($decision, ['returned', 'rejected'], true) && mb_strlen($comments) < 5) {
        flash('error', 'Add a comment explaining what needs to change before returning or rejecting.');
        redirect('review_announcement.php?id=' . $id);
    } elseif ($ann['status'] !== 'pending') {
        flash('error', 'This announcement is no longer pending; the decision was not recorded.');
        redirect('review_announcement.php?id=' . $id);
    } else {
        $newStatus = $decision;
        if ($decision === 'approved' && $publishNow) {
            $newStatus = 'published';
        }

        update_row('announcements', $id, [
            'status'       => $newStatus,
            'published_at' => $newStatus === 'published' ? date('Y-m-d H:i:s') : $ann['published_at'],
            'publish_date' => $newStatus === 'published' ? date('Y-m-d') : $ann['publish_date'],
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);

        insert_row('announcement_reviews', [
            'announcement_id' => $id,
            'reviewer_id'     => (int) $user['id'],
            'decision'        => $decision,
            'comments'        => $comments !== '' ? $comments : null,
            'review_date'     => date('Y-m-d H:i:s'),
        ]);

        $labels = [
            'approved' => 'approved',
            'returned' => 'returned for revision',
            'rejected' => 'rejected',
        ];
        $message = 'Your announcement “' . $ann['title'] . '” was ' . $labels[$decision] . '.';
        if ($decision === 'approved' && $publishNow) {
            $message = 'Your announcement “' . $ann['title'] . '” was approved and published.';
        }
        notify_user((int) $ann['user_id'], $message, 'my_announcements.php', $decision === 'approved' ? 'success' : ($decision === 'returned' ? 'warning' : 'error'));

        log_audit($decision === 'approved' ? 'approve' : ($decision === 'returned' ? 'return' : 'reject'),
            'announcement', $id,
            ucfirst($decision) . ' “' . $ann['title'] . '”' . ($publishNow ? ' and published immediately' : '') . '.');

        flash('ok', 'Decision recorded: ' . $labels[$decision] . '.');
        redirect('pending_approvals.php');
    }
}

$canAct = $ann['status'] === 'pending' && can_review();

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Reviewing · <?= e($ann['unit_name']) ?></span>
    <h1 style="margin-top:10px"><?= e(excerpt($ann['title'], 76)) ?></h1>
    <p>Submitted by <?= e($ann['author_name'] ?: 'a unit manager') ?> <?= e(time_ago($ann['updated_at'] ?: $ann['created_at'])) ?>. Check accuracy, dates, attachments and unit attribution.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="pending_approvals.php"><?= icon('arrow-left', '', 15) ?> Queue</a>
  </div>
</div>

<?php if (!$canAct): ?>
  <div class="banner" data-type="<?= $ann['status'] === 'pending' ? 'warning' : 'info' ?>">
    <?= icon('info', '', 17) ?>
    <div><b>Read-only view.</b> This announcement is currently <strong><?= e($ann['status']) ?></strong>; actions are available only while it is pending and your account holds review authority.</div>
  </div>
<?php endif; ?>

<div class="review-layout">
  <div>
    <div class="review-doc" data-reveal>
      <div class="review-doc-head">
        <div class="row" style="gap:8px;flex-wrap:wrap">
          <span class="chip chip-accent"><?= e($ann['category_name']) ?></span>
          <?= priority_badge((string) $ann['priority']) ?>
          <?= status_badge((string) $ann['status']) ?>
        </div>
        <h2><?= e($ann['title']) ?></h2>
        <div class="review-meta">
          <span><?= icon('building', '', 13) ?><?= e($ann['unit_name']) ?></span>
          <span><?= icon('user', '', 13) ?><?= e($ann['author_name']) ?></span>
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
          <div class="meta-grid" style="margin-top:24px;padding-top:18px;border-top:1px solid var(--line)">
            <?php foreach ($events as $ev): ?>
              <div class="meta-cell"><b>Calendar event</b><span><?= e(fmt_date($ev['start_date'], true)) ?><?= $ev['start_time'] ? ' · ' . e($ev['start_time']) : '' ?></span></div>
              <div class="meta-cell"><b>Venue</b><span><?= e($ev['location'] ?: 'Not specified') ?></span></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($attachments): ?>
          <div style="margin-top:24px;padding-top:18px;border-top:1px solid var(--line)">
            <div class="mono" style="font-size:9px;letter-spacing:.14em;text-transform:uppercase;color:var(--text-3);margin-bottom:10px">Attachments · verify before approving</div>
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

    <?php if ($reviews): ?>
      <div class="side-panel" style="margin-top:16px">
        <h3>Decision history</h3>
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
  </div>

  <aside class="review-panel">
    <?php if ($canAct): ?>
      <div class="panel panel-pad panel-glow">
        <div class="row" style="justify-content:space-between;margin-bottom:16px">
          <div>
            <div class="panel-title">Record a decision</div>
            <div class="panel-sub">Your name and time are logged.</div>
          </div>
          <?= icon('clipboard', '', 20) ?>
        </div>

        <form method="post" action="review_announcement.php?id=<?= $id ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= $id ?>">

          <div class="decision-group" style="margin-bottom:16px">
            <label class="decision-opt">
              <input type="radio" name="decision" value="approved" checked>
              <span data-d="approved"><?= icon('check', '', 15) ?> Approve</span>
            </label>
            <label class="decision-opt">
              <input type="radio" name="decision" value="returned">
              <span data-d="returned"><?= icon('refresh', '', 15) ?> Return</span>
            </label>
            <label class="decision-opt">
              <input type="radio" name="decision" value="rejected">
              <span data-d="rejected"><?= icon('x', '', 15) ?> Reject</span>
            </label>
          </div>

          <div class="field">
            <label for="comments">Reviewer comments</label>
            <textarea class="textarea" id="comments" name="comments" rows="5" placeholder="Required when returning or rejecting. Be specific and constructive."></textarea>
            <span class="field-hint"><?= icon('info', '', 12) ?> The content manager sees these comments in their notification and review history.</span>
          </div>

          <label class="checkline" style="margin:14px 0 18px">
            <input type="checkbox" name="publish_now" value="1">
            <span>Publish immediately after approval <span class="dim">(skip the scheduled date)</span></span>
          </label>

          <button class="btn btn-primary" type="submit" style="width:100%" data-lock-button>
            <?= icon('shield', '', 15) ?> Record decision
          </button>
        </form>
      </div>

      <div class="side-panel">
        <h3>Verification checklist</h3>
        <div class="checklist">
          <div class="check-item <?= mb_strlen((string) $ann['title']) > 10 ? 'is-done' : '' ?>"><?= icon(mb_strlen((string) $ann['title']) > 10 ? 'check-circle' : 'info', '', 14) ?> Title is clear and specific</div>
          <div class="check-item <?= mb_strlen((string) $ann['content']) > 100 ? 'is-done' : '' ?>"><?= icon(mb_strlen((string) $ann['content']) > 100 ? 'check-circle' : 'info', '', 14) ?> Full details and instructions</div>
          <div class="check-item <?= $ann['deadline'] ? 'is-done' : '' ?>"><?= icon($ann['deadline'] ? 'check-circle' : 'info', '', 14) ?> Deadline included where relevant</div>
          <div class="check-item <?= $attachments ? 'is-done' : '' ?>"><?= icon($attachments ? 'check-circle' : 'info', '', 14) ?> Supporting attachment present</div>
          <div class="check-item <?= $ann['unit_id'] ? 'is-done' : '' ?>"><?= icon($ann['unit_id'] ? 'check-circle' : 'info', '', 14) ?> Correct unit attribution</div>
        </div>
      </div>

      <div class="side-panel" style="background:linear-gradient(160deg, rgba(var(--warn-rgb),.08), transparent);border-color:rgba(var(--warn-rgb),.25)">
        <h3 style="color:var(--warn)">Authority note</h3>
        <p style="font-size:11.5px;line-height:1.6;color:var(--text-2)">You are acting as <strong><?= e(role_label((string) $user['role'])) ?></strong>. Administrator review is permitted only while the SAS coordinator formally assigns that authority.</p>
      </div>
    <?php else: ?>
      <div class="side-panel">
        <h3>Workflow</h3>
        <?= announcement_status_flow((string) $ann['status']) ?>
        <p style="font-size:11.5px;color:var(--text-3);margin-top:14px;line-height:1.6">
          This record is <strong><?= e($ann['status']) ?></strong>. Only pending submissions accept new decisions.
        </p>
      </div>
      <?php if ($ann['status'] === 'published'): ?>
        <a class="btn btn-primary" href="announcement_details.php?id=<?= $id ?>" style="width:100%"><?= icon('external', '', 15) ?> Open public page</a>
      <?php endif; ?>
    <?php endif; ?>
  </aside>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
