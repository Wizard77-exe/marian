<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

sync_announcements();

$slug = trim((string) ($_GET['unit'] ?? ''));
$unit = $slug ? unit_by_slug($slug) : null;

if (!$unit || $unit['status'] !== 'active') {
    http_response_code(404);
    $page_title = 'Unit not found';
    include __DIR__ . '/includes/public_header.php';
    echo '<div class="wrap" style="padding:80px 0">' . render_empty_state('building', 'This SAS unit is not available',
        'The unit may have been deactivated or renamed. Browse the full announcement index instead.', 'announcements.php#units', 'See all units') . '</div>';
    include __DIR__ . '/includes/public_footer.php';
    exit;
}

$page      = max(1, (int) ($_GET['page'] ?? 1));
$perPage   = 9;
$result    = announcement_search([
    'public'    => true,
    'unit_slug' => $unit['slug'],
    'limit'     => $perPage,
    'offset'    => ($page - 1) * $perPage,
]);
$pager     = paginate($result['total'], $page, $perPage);
$published = (int) $result['total'];

$deadlineCount = (int) scalar("SELECT COUNT(*) FROM announcements WHERE unit_id = ? AND status = 'published' AND deadline >= ?", [$unit['id'], date('Y-m-d')]);

$events = all(
    "SELECT e.*, a.title AS ann_title FROM events e
       JOIN announcements a ON a.id = e.announcement_id
      WHERE a.unit_id = ? AND a.status = 'published' AND e.start_date >= ?
      ORDER BY e.start_date LIMIT 4",
    [$unit['id'], date('Y-m-d')]
);

$services = array_values(array_filter(array_map('trim', preg_split('/\n/', (string) $unit['services']) ?: [])));
$forms = [];
foreach (all("SELECT at.*, a.title AS ann_title FROM announcement_attachments at JOIN announcements a ON a.id = at.announcement_id WHERE a.unit_id = ? AND a.status = 'published' ORDER BY at.id DESC LIMIT 6", [$unit['id']]) as $att) {
    $forms[] = $att;
}

$page_title = $unit['unit_name'];
$page_desc  = excerpt($unit['description'], 180);
$ambient    = 'calm';

include __DIR__ . '/includes/public_header.php';
?>

<div class="wrap">
  <div class="page-hero" style="padding-bottom:22px">
    <div class="crumbs">
      <a href="index.php">Home</a><span class="sep">/</span>
      <a href="index.php#units">SAS Units</a><span class="sep">/</span><span><?= e($unit['unit_name']) ?></span>
    </div>

    <div class="unit-hero" style="--unit:<?= e($unit['color']) ?>" data-reveal>
      <div>
        <span class="unit-ico"><?= icon(unit_icon_name($unit), '', 25) ?></span>
        <span class="eyebrow">Office profile</span>
        <h1><?= e($unit['unit_name']) ?></h1>
        <p><?= e($unit['description']) ?></p>
        <div class="unit-facts">
          <div class="unit-fact"><b><?= $published ?></b><span>Live announcements</span></div>
          <div class="unit-fact"><b><?= $deadlineCount ?></b><span>Open deadlines</span></div>
          <div class="unit-fact"><b><?= count($forms) ?></b><span>Downloadable forms</span></div>
        </div>
      </div>
      <div class="unit-side">
        <?php if ($unit['location']): ?>
          <div class="unit-contact"><?= icon('pin', '', 15) ?><div><b style="font-family:var(--font-mono);font-size:8px;text-transform:uppercase;letter-spacing:.14em;color:var(--text-3);display:block;margin-bottom:2px">Office</b><?= e($unit['location']) ?></div></div>
        <?php endif; ?>
        <?php if ($unit['contact_details']): ?>
          <div class="unit-contact"><?= icon('mail', '', 15) ?><div><b style="font-family:var(--font-mono);font-size:8px;text-transform:uppercase;letter-spacing:.14em;color:var(--text-3);display:block;margin-bottom:2px">Contact</b><?= e($unit['contact_details']) ?></div></div>
        <?php endif; ?>
        <?php if ($unit['office_hours']): ?>
          <div class="unit-contact"><?= icon('clock', '', 15) ?><div><b style="font-family:var(--font-mono);font-size:8px;text-transform:uppercase;letter-spacing:.14em;color:var(--text-3);display:block;margin-bottom:2px">Hours</b><?= e($unit['office_hours']) ?></div></div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="detail-layout" style="padding-top:10px">
    <div>
      <div class="section-title">
        <h2>Announcements from this unit</h2>
        <span class="mono"><?= $published ?> published</span>
      </div>

      <?php if ($result['rows']): ?>
        <div class="ann-grid" data-stagger>
          <?php foreach ($result['rows'] as $row): ?><?= announcement_card($row) ?><?php endforeach; ?>
        </div>
        <?= pagination_html($pager) ?>
      <?php else: ?>
        <?= render_empty_state('megaphone', 'No published notices yet', 'This unit has not published an announcement. Check back soon or browse the full index.', 'announcements.php', 'All announcements') ?>
      <?php endif; ?>
    </div>

    <aside>
      <?php if ($services): ?>
        <div class="side-card">
          <h4>Services offered</h4>
          <div class="detail-list">
            <?php foreach ($services as $service): ?>
              <div class="detail-item" style="--unit:<?= e($unit['color']) ?>"><?= icon('check-circle', '', 15) ?><div><?= e($service) ?></div></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($events): ?>
        <div class="side-card">
          <h4>Upcoming from this office</h4>
          <div class="date-list" style="margin-top:-6px">
            <?php foreach ($events as $ev): ?>
              <div class="date-row" style="padding:12px 0;--unit:<?= e($unit['color']) ?>">
                <span class="date-block" style="width:48px"><b style="font-size:19px"><?= e(date('d', strtotime($ev['start_date']))) ?></b><span><?= e(strtoupper(date('M', strtotime($ev['start_date'])))) ?></span></span>
                <span class="date-info">
                  <h4 style="font-size:12.5px"><?= e($ev['title']) ?></h4>
                  <p style="font-size:11px"><?= e($ev['start_time'] ?: 'All day') ?><?= $ev['location'] ? ' · ' . e($ev['location']) : '' ?></p>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($forms): ?>
        <div class="side-card">
          <h4>Documents &amp; forms</h4>
          <div class="attach-list">
            <?php foreach ($forms as $att): ?>
              <a class="attach-item" href="download.php?id=<?= (int) $att['id'] ?>">
                <span class="attach-ico"><?= icon(attachment_icon($att), '', 14) ?></span>
                <span style="flex:1;min-width:0"><b style="font-size:11.5px"><?= e($att['file_name']) ?></b><small><?= e(human_size((int) $att['file_size'])) ?></small></span>
                <?= icon('download', '', 14) ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="side-card" style="background:linear-gradient(150deg, color-mix(in srgb, <?= e($unit['color']) ?> 12%, transparent), transparent);border-color:color-mix(in srgb, <?= e($unit['color']) ?> 25%, transparent)">
        <h4>Official unit page</h4>
        <p style="font-size:11.5px;line-height:1.6">Every notice on this page was created by an authorized <?= e($unit['unit_name']) ?> content manager and approved before publication.</p>
      </div>
    </aside>
  </div>
</div>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
