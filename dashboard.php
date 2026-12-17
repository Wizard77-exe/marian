<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_login();
$user = current_user();
$role = (string) $user['role'];
$uid  = (int) $user['id'];
$unitId = $user['unit_id'] ? (int) $user['unit_id'] : null;

sync_announcements();

$isAdmin    = $role === ROLE_ADMIN;
$isApprover = $role === ROLE_APPROVER;
$isManager  = $role === ROLE_MANAGER;

$page_title = 'Dashboard';
$page_crumb = 'Overview';

if ($isManager) {
    $counts = own_status_counts($uid);
    $total = array_sum($counts);
    $published = $counts['published'] ?? 0;
    $pending = $counts['pending'] ?? 0;
    $drafts = $counts['draft'] ?? 0;
    $returned = $counts['returned'] ?? 0;
    $chart = monthly_publications(8, $unitId);
    $recent = all(
        'SELECT a.*, c.category_name, u.unit_name, u.color AS unit_color
           FROM announcements a
           LEFT JOIN announcement_categories c ON c.id = a.category_id
           LEFT JOIN sas_units u ON u.id = a.unit_id
          WHERE a.user_id = ? ORDER BY a.updated_at DESC, a.id DESC LIMIT 6',
        [$uid]
    );
    $returnedRows = all("SELECT * FROM announcements WHERE user_id = ? AND status = 'returned' ORDER BY updated_at DESC LIMIT 3", [$uid]);
    $sparkBase = daily_activity(12);
} elseif ($isApprover) {
    $counts = counts_by_status();
    $total = array_sum($counts);
    $published = $counts['published'] ?? 0;
    $pending = $counts['pending'] ?? 0;
    $drafts = $counts['draft'] ?? 0;
    $returned = $counts['returned'] ?? 0;
    $chart = monthly_publications(8);
    $recent = all(
        "SELECT a.*, c.category_name, u.unit_name, u.color AS unit_color, us.full_name AS author_name
           FROM announcements a
           LEFT JOIN announcement_categories c ON c.id = a.category_id
           LEFT JOIN sas_units u ON u.id = a.unit_id
           LEFT JOIN users us ON us.id = a.user_id
          WHERE a.status = 'pending' ORDER BY a.updated_at ASC, a.id ASC LIMIT 5"
    );
    $returnedRows = [];
    $sparkBase = daily_activity(12);
} else {
    $counts = counts_by_status();
    $total = array_sum($counts);
    $published = $counts['published'] ?? 0;
    $pending = $counts['pending'] ?? 0;
    $drafts = $counts['draft'] ?? 0;
    $returned = $counts['returned'] ?? 0;
    $chart = monthly_publications(8);
    $recent = all(
        "SELECT a.*, u.unit_name, u.color AS unit_color, us.full_name AS author_name
           FROM announcements a
           LEFT JOIN sas_units u ON u.id = a.unit_id
           LEFT JOIN users us ON us.id = a.user_id
          ORDER BY a.updated_at DESC, a.id DESC LIMIT 6"
    );
    $returnedRows = [];
    $sparkBase = daily_activity(12);
}

$unitBars = published_by_unit();
$maxUnit = 1;
foreach ($unitBars as $b) { $maxUnit = max($maxUnit, (int) $b['total']); }
$donut = donut_items($counts);

$feed = all(
    'SELECT l.*, u.full_name, u.role FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id
      ORDER BY l.created_at DESC, l.id DESC LIMIT 7'
);

$activeUsers = (int) scalar("SELECT COUNT(*) FROM users WHERE status = 'active'");
$activeUnits = (int) scalar("SELECT COUNT(*) FROM sas_units WHERE status = 'active'");
$views = sum_views($isManager ? $unitId : null);

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim((string) $user['full_name']))[0];
$today = date('l, F j, Y');

$approvedMonth = 0;
foreach (all("SELECT review_date FROM announcement_reviews WHERE decision = 'approved' AND review_date >= ?", [date('Y-m-01')]) as $r) {
    $approvedMonth++;
}

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow"><?= e($today) ?></span>
    <h1 style="margin-top:10px"><?= e($greeting) ?>, <?= e($firstName) ?>.</h1>
    <p>
      <?php if ($isManager): ?>
        Your unit publishes through the SAS review workflow. Keep drafts moving and watch for returned notices.
      <?php elseif ($isApprover): ?>
        <?= $pending ?> notice<?= $pending === 1 ? '' : 's' ?> waiting for your decision. Review carefully — students see what you approve.
      <?php else: ?>
        Campus-wide overview of content, accounts and the publication pipeline.
      <?php endif; ?>
    </p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="index.php"><?= icon('external', '', 15) ?> Public portal</a>
    <?php if ($isManager || $isAdmin): ?>
      <a class="btn btn-primary" href="create_announcement.php"><?= icon('plus', '', 15) ?> New announcement</a>
    <?php elseif ($isApprover): ?>
      <a class="btn btn-primary" href="pending_approvals.php"><?= icon('clipboard', '', 15) ?> Review queue</a>
    <?php endif; ?>
  </div>
</div>

<div class="kpi-grid" data-stagger>
  <?php if ($isManager): ?>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">My announcements</span><span class="kpi-ico"><?= icon('megaphone', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $total ?>">0</div>
      <div class="kpi-foot"><span class="delta is-flat"><?= $published ?> live</span><span>across all states</span></div>
      <div class="kpi-spark" data-spark='{"values":<?= json_encode($sparkBase) ?>}'></div>
    </article>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Published</span><span class="kpi-ico"><?= icon('send', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $published ?>">0</div>
      <div class="kpi-foot"><span class="delta is-up"><?= $published > 0 ? 'Live' : 'None yet' ?></span><span>visible to students</span></div>
      <div class="kpi-spark" data-spark='{"values":<?= json_encode($chart['values']) ?>}'></div>
    </article>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Waiting for approval</span><span class="kpi-ico"><?= icon('clock', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $pending ?>">0</div>
      <div class="kpi-foot"><span class="delta is-flat">In review</span><span>with the SAS coordinator</span></div>
    </article>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Returned to me</span><span class="kpi-ico"><?= icon('refresh', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $returned ?>">0</div>
      <div class="kpi-foot"><span class="delta <?= $returned ? 'is-down' : 'is-flat' ?>"><?= $returned ? 'Needs revision' : 'Clear' ?></span><span><?= $drafts ?> draft<?= $drafts === 1 ? '' : 's' ?> saved</span></div>
    </article>
  <?php elseif ($isApprover): ?>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Pending review</span><span class="kpi-ico"><?= icon('clock', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $pending ?>">0</div>
      <div class="kpi-foot"><span class="delta <?= $pending ? 'is-down' : 'is-up' ?>"><?= $pending ? 'Action needed' : 'Queue clear' ?></span><span>waiting for a decision</span></div>
    </article>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Published library</span><span class="kpi-ico"><?= icon('send', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $published ?>">0</div>
      <div class="kpi-foot"><span class="delta is-up"><?= $approvedMonth ?> approved</span><span>this month</span></div>
      <div class="kpi-spark" data-spark='{"values":<?= json_encode($chart['values']) ?>}'></div>
    </article>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Returned &amp; rejected</span><span class="kpi-ico"><?= icon('refresh', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $returned + ($counts['rejected'] ?? 0) ?>">0</div>
      <div class="kpi-foot"><span class="delta is-flat">With comments</span><span>sent back to units</span></div>
    </article>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Total reads</span><span class="kpi-ico"><?= icon('eye', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $views ?>" data-count-suffix="">0</div>
      <div class="kpi-foot"><span class="delta is-up">Across units</span><span>student views</span></div>
    </article>
  <?php else: ?>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Total announcements</span><span class="kpi-ico"><?= icon('megaphone', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $total ?>">0</div>
      <div class="kpi-foot"><span class="delta is-up"><?= $published ?> live</span><span>across <?= $activeUnits ?> units</span></div>
      <div class="kpi-spark" data-spark='{"values":<?= json_encode($sparkBase) ?>}'></div>
    </article>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Pending approval</span><span class="kpi-ico"><?= icon('clock', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $pending ?>">0</div>
      <div class="kpi-foot"><span class="delta <?= $pending ? 'is-down' : 'is-up' ?>"><?= $pending ? 'In the queue' : 'Queue clear' ?></span><span>awaiting decision</span></div>
    </article>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Active accounts</span><span class="kpi-ico"><?= icon('users', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $activeUsers ?>">0</div>
      <div class="kpi-foot"><span class="delta is-flat"><?= $activeUnits ?> units</span><span>authorized staff</span></div>
    </article>
    <article class="kpi" data-reveal>
      <div class="kpi-top"><span class="kpi-label">Student reads</span><span class="kpi-ico"><?= icon('eye', '', 15) ?></span></div>
      <div class="kpi-value" data-count="<?= $views ?>">0</div>
      <div class="kpi-foot"><span class="delta is-up">Engagement</span><span>on published notices</span></div>
      <div class="kpi-spark" data-spark='{"values":<?= json_encode($chart['values']) ?>}'></div>
    </article>
  <?php endif; ?>
</div>

<?php if ($isApprover && $pending > 0): ?>
  <div class="banner" data-type="warning" style="margin-top:18px">
    <?= icon('alert', '', 17) ?>
    <div><b><?= $pending ?> submission<?= $pending === 1 ? '' : 's' ?> awaiting review.</b> Approving publishes the notice on its scheduled date; returning sends it back with your comments.
      <a href="pending_approvals.php" style="color:var(--accent);text-decoration:underline;text-underline-offset:3px">Open the queue →</a>
    </div>
  </div>
<?php endif; ?>

<?php if ($isManager && $returnedRows): ?>
  <div class="banner" data-type="warning" style="margin-top:18px">
    <?= icon('refresh', '', 17) ?>
    <div><b><?= count($returnedRows) ?> notice<?= count($returnedRows) === 1 ? '' : 's' ?> returned for revision.</b>
      Read the reviewer's comments, update the content, and resubmit.
      <a href="my_announcements.php?status=returned" style="color:var(--accent);text-decoration:underline;text-underline-offset:3px">Review feedback →</a>
    </div>
  </div>
<?php endif; ?>

<div class="dash-grid">
  <div class="dash-stack">
    <section class="panel" data-reveal>
      <div class="panel-head">
        <div>
          <div class="panel-title"><?= $isManager ? 'My publication rhythm' : 'Publication activity' ?></div>
          <div class="panel-sub">Published announcements over the last 8 months</div>
        </div>
        <span class="chip chip-accent chip-dot">Live</span>
      </div>
      <div class="panel-body">
        <div class="chart-box" data-chart="area" data-series='<?= json_encode($chart) ?>'></div>
        <div class="chart-legend">
          <span><i style="background:var(--accent)"></i>Published per month</span>
          <span style="margin-left:auto" class="mono"><?= array_sum($chart['values']) ?> total</span>
        </div>
      </div>
    </section>

    <section class="panel" data-reveal>
      <div class="panel-head">
        <div>
          <div class="panel-title"><?= $isApprover ? 'Review queue' : 'Recently touched' ?></div>
          <div class="panel-sub"><?= $isApprover ? 'Oldest submissions first' : 'The latest changes in your scope' ?></div>
        </div>
        <a class="btn btn-sm" href="<?= $isApprover ? 'pending_approvals.php' : ($isManager ? 'my_announcements.php' : 'all_announcements.php') ?>">View all <?= icon('arrow-right', '', 13) ?></a>
      </div>
      <div class="panel-body" style="padding-top:14px">
        <?php if ($recent): ?>
          <div class="queue">
            <?php foreach ($recent as $row): ?>
              <a class="queue-item" href="<?= $isApprover ? 'review_announcement.php?id=' . (int) $row['id'] : 'preview_announcement.php?id=' . (int) $row['id'] ?>" style="--unit:<?= e($row['unit_color'] ?: '#5eead4') ?>">
                <span class="avatar avatar-sm"><?= e(initials((string) ($row['unit_name'] ?? 'SAS'))) ?></span>
                <span class="queue-body">
                  <b><?= e($row['title']) ?></b>
                  <small><span class="dot" style="width:5px;height:5px;border-radius:50%;background:<?= e($row['unit_color'] ?: '#5eead4') ?>"></span><?= e($row['unit_name']) ?> · <?= e(time_ago($row['updated_at'] ?: $row['created_at'])) ?></small>
                </span>
                <span class="row" style="gap:6px">
                  <?= status_badge((string) $row['status']) ?>
                  <span class="queue-arrow"><?= icon('chevron-right', '', 14) ?></span>
                </span>
              </a>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <?= render_empty_state('inbox', $isApprover ? 'The review queue is clear' : 'Nothing here yet', $isApprover ? 'Every submission has been reviewed. New content will appear here.' : 'Create your first announcement to start the workflow.', $isManager ? 'create_announcement.php' : null, 'Create an announcement') ?>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="dash-stack">
    <section class="panel" data-reveal>
      <div class="panel-head">
        <div>
          <div class="panel-title">Pipeline mix</div>
          <div class="panel-sub">Where content currently sits</div>
        </div>
      </div>
      <div class="panel-body">
        <div class="donut-wrap">
          <div class="donut-rel" data-chart="donut" data-series='<?= json_encode(['items' => $donut['items']]) ?>'>
            <svg class="donut-svg" viewBox="0 0 100 100" aria-hidden="true"></svg>
            <div class="donut-center"><div><b data-donut-total>0</b><span>Records</span></div></div>
          </div>
          <div class="donut-legend">
            <?php foreach ($donut['items'] as $item): ?>
              <div class="donut-key"><i style="background:<?= e($item['color']) ?>"></i><?= e($item['label']) ?><b><?= (int) $item['value'] ?></b></div>
            <?php endforeach; ?>
            <?php if (!$donut['items']): ?><span class="dim" style="font-size:11px">No records yet.</span><?php endif; ?>
          </div>
        </div>
      </div>
    </section>

    <?php if (!$isManager): ?>
      <section class="panel" data-reveal>
        <div class="panel-head">
          <div>
            <div class="panel-title">Published by unit</div>
            <div class="panel-sub">Live volume across the 11 offices</div>
          </div>
        </div>
        <div class="panel-body" style="padding-top:16px">
          <div class="bars">
            <?php foreach ($unitBars as $bar):
                $pct = max(2, round(((int) $bar['total'] / $maxUnit) * 100));
            ?>
              <div class="bar-row" style="--unit:<?= e($bar['color']) ?>">
                <div>
                  <div class="bar-meta">
                    <span class="bar-label"><span class="dot" style="background:<?= e($bar['color']) ?>"></span><span><?= e($bar['unit_name']) ?></span></span>
                  </div>
                  <div class="bar-track"><div class="bar-fill" data-w="<?= $pct ?>%"></div></div>
                </div>
                <span class="bar-value"><?= (int) $bar['total'] ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <section class="panel" data-reveal>
      <div class="panel-head">
        <div>
          <div class="panel-title"><?= $isAdmin ? 'Audit trail' : 'Recent movements' ?></div>
          <div class="panel-sub">Accountable by design</div>
        </div>
        <?php if ($isAdmin): ?><a class="btn btn-sm btn-ghost" href="audit_logs.php">All logs</a><?php endif; ?>
      </div>
      <div class="panel-body" style="padding-top:12px">
        <?php if ($feed): ?>
          <div class="feed">
            <?php foreach ($feed as $entry): ?>
              <div class="feed-item" data-action="<?= e($entry['action']) ?>">
                <span class="feed-dot"><?= icon($entry['action'] === 'approve' ? 'check' : ($entry['action'] === 'return' ? 'refresh' : ($entry['action'] === 'submit' ? 'send' : 'activity')), '', 13) ?></span>
                <div class="feed-body">
                  <p><b><?= e($entry['full_name'] ?: 'System') ?></b> <?= e(excerpt($entry['description'], 110)) ?></p>
                  <time><?= e(time_ago($entry['created_at'])) ?></time>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <p class="dim" style="font-size:12px;padding:12px 0">No activity recorded yet.</p>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
