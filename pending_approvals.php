<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_reviewer();
sync_announcements();

$page_title = 'Pending approvals';
$page_crumb = 'Review desk';

$rows = all(
    "SELECT a.*, u.unit_name, u.color AS unit_color, c.category_name, us.full_name AS author_name
       FROM announcements a
       LEFT JOIN sas_units u ON u.id = a.unit_id
       LEFT JOIN announcement_categories c ON c.id = a.category_id
       LEFT JOIN users us ON us.id = a.user_id
      WHERE a.status = 'pending'
      ORDER BY a.updated_at ASC, a.id ASC"
);

$oldest = $rows ? strtotime((string) $rows[0]['updated_at']) : null;
$waitDays = $oldest ? max(0, (int) floor((time() - $oldest) / 86400)) : 0;
$urgentPending = count(array_filter($rows, fn($r) => $r['priority'] === 'urgent'));

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Approval workflow</span>
    <h1 style="margin-top:10px">Pending approvals</h1>
    <p>Read the full notice before deciding. Every decision records your name, comments and timestamp.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="published.php"><?= icon('send', '', 15) ?> Published library</a>
  </div>
</div>

<div class="report-summary">
  <div class="mini-stat"><b data-count="<?= count($rows) ?>">0</b><span>Awaiting review</span></div>
  <div class="mini-stat"><b data-count="<?= $urgentPending ?>">0</b><span>Marked urgent</span></div>
  <div class="mini-stat"><b><?= $waitDays ?></b><span>Days oldest wait</span></div>
  <div class="mini-stat"><b data-count="<?= (int) scalar("SELECT COUNT(*) FROM announcement_reviews WHERE decision = 'approved' AND review_date >= ?", [date('Y-m-01')]) ?>">0</b><span>Approved this month</span></div>
</div>

<?php if ($rows): ?>
  <div class="banner" data-type="info">
    <?= icon('info', '', 17) ?>
    <div>Approving makes the notice eligible to publish on its scheduled date. Return it with clear instructions if anything needs correction — the unit will see your comments.</div>
  </div>

  <div class="table-card" data-reveal>
    <div class="table-wrap">
      <table class="data">
        <thead>
          <tr>
            <th>Announcement</th>
            <th>Unit</th>
            <th>Author</th>
            <th>Priority</th>
            <th>Waiting</th>
            <th style="text-align:right">Decision</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr class="<?= $row['priority'] === 'urgent' ? 'is-urgent' : '' ?>">
              <td>
                <div class="cell-title">
                  <b><?= e($row['title']) ?></b>
                  <small><?= icon('tags', '', 11) ?><?= e($row['category_name']) ?><?= $row['deadline'] ? ' · deadline ' . e(fmt_date($row['deadline'])) : '' ?></small>
                </div>
              </td>
              <td><span class="cell-unit" style="--unit:<?= e($row['unit_color'] ?: '#5eead4') ?>"><span class="dot"></span><?= e($row['unit_name']) ?></span></td>
              <td><span style="font-size:11.5px"><?= e($row['author_name']) ?></span></td>
              <td><?= priority_badge((string) $row['priority']) ?></td>
              <td><span class="dim" style="font-size:11.5px"><?= e(time_ago($row['updated_at'] ?: $row['created_at'])) ?></span></td>
              <td>
                <div class="row-actions" style="opacity:1">
                  <a class="row-action" href="preview_announcement.php?id=<?= (int) $row['id'] ?>" title="Preview"><?= icon('eye', '', 15) ?></a>
                  <a class="btn btn-sm btn-primary" href="review_announcement.php?id=<?= (int) $row['id'] ?>"><?= icon('clipboard', '', 13) ?> Review</a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot">
      <span class="mono"><?= count($rows) ?> submission(s) in the queue</span>
      <span class="dim" style="font-size:11px">Oldest first · <?= e(role_label((string) current_user()['role'])) ?></span>
    </div>
  </div>
<?php else: ?>
  <div class="panel" data-reveal>
    <?= render_empty_state('check-circle', 'The queue is clear', 'Every submitted announcement has been reviewed. New submissions will appear here automatically.', 'published.php', 'Open the published library') ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
