<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

$page_title = 'Official campus announcements';
$page_desc  = 'Every official announcement, deadline and activity from the 11 Student Affairs and Services units of Occidental Mindoro State University — Lubang Campus.';
$preload    = true;
$ambient    = 'cinematic';

sync_announcements();

$featured = announcement_search(['public' => true, 'featured' => 1, 'limit' => 3, 'sort' => 'latest']);
$latest   = announcement_search(['public' => true, 'limit' => 6, 'sort' => 'latest']);

$featuredRows = $featured['rows'];
if (count($featuredRows) < 3) {
    $seen = array_column($featuredRows, 'id');
    foreach ($latest['rows'] as $row) {
        if (count($featuredRows) >= 3) {
            break;
        }
        if (!in_array($row['id'], $seen, true)) {
            $featuredRows[] = $row;
            $seen[] = $row['id'];
        }
    }
}

$holo = $featuredRows[0] ?? ($latest['rows'][0] ?? null);
$holoDays = $holo ? days_until($holo['deadline'] ?? null) : null;

$publishedCount = (int) scalar("SELECT COUNT(*) FROM announcements WHERE status = 'published'");
$unitRows = units_all();
$unitCount = count($unitRows);
$deadlineCount = (int) scalar("SELECT COUNT(*) FROM announcements WHERE status = 'published' AND deadline IS NOT NULL AND deadline >= ?", [date('Y-m-d')]);
$archiveCount = (int) scalar("SELECT COUNT(*) FROM announcements WHERE status = 'archived'");

$countByUnit = [];
foreach (published_by_unit() as $row) {
    $countByUnit[$row['slug']] = (int) $row['total'];
}

$ticker = all(
    "SELECT a.id, a.title, a.deadline, a.event_date, a.priority, u.unit_name, u.color
       FROM announcements a LEFT JOIN sas_units u ON u.id = a.unit_id
      WHERE a.status = 'published' AND (a.deadline >= ? OR a.event_date >= ?)
      ORDER BY COALESCE(a.deadline, a.event_date) ASC LIMIT 9",
    [date('Y-m-d'), date('Y-m-d')]
);

$upcoming = all(
    "SELECT e.*, a.title AS ann_title, a.id AS ann_id, u.unit_name, u.color
       FROM events e
       JOIN announcements a ON a.id = e.announcement_id
       LEFT JOIN sas_units u ON u.id = a.unit_id
      WHERE a.status = 'published' AND e.start_date >= ?
      ORDER BY e.start_date ASC LIMIT 5",
    [date('Y-m-d')]
);

$deadlines = all(
    "SELECT a.id, a.title, a.deadline, a.priority, u.unit_name, u.color
       FROM announcements a LEFT JOIN sas_units u ON u.id = a.unit_id
      WHERE a.status = 'published' AND a.deadline >= ?
      ORDER BY a.deadline ASC LIMIT 4",
    [date('Y-m-d')]
);

/* Merge deadlines and events into one chronological agenda. */
$agenda = [];
foreach ($deadlines as $d) {
    $agenda[] = ['date' => $d['deadline'], 'title' => $d['title'], 'unit' => $d['unit_name'], 'color' => $d['color'], 'type' => 'Deadline', 'id' => $d['id'], 'priority' => $d['priority']];
}
foreach ($upcoming as $u) {
    $agenda[] = ['date' => $u['start_date'], 'title' => $u['ann_title'], 'unit' => $u['unit_name'], 'color' => $u['color'], 'type' => 'Activity', 'id' => $u['ann_id'], 'priority' => 'normal'];
}
usort($agenda, fn($a, $b) => strcmp($a['date'], $b['date']));
$agenda = array_slice($agenda, 0, 5);

/* Mini calendar of the current month */
$monthStart = strtotime(date('Y-m-01'));
$daysInMonth = (int) date('t', $monthStart);
$firstWeekday = (int) date('N', $monthStart); // 1 = Monday
$eventDays = [];
$monthEvents = all(
    "SELECT e.start_date FROM events e JOIN announcements a ON a.id = e.announcement_id
      WHERE a.status = 'published' AND e.start_date LIKE ?",
    [date('Y-m') . '%']
);
foreach ($monthEvents as $ev) {
    $eventDays[(int) substr($ev['start_date'], 8, 2)] = true;
}
foreach (all("SELECT deadline FROM announcements WHERE status='published' AND deadline LIKE ?", [date('Y-m') . '%']) as $dl) {
    $eventDays[(int) substr($dl['deadline'], 8, 2)] = true;
}

include __DIR__ . '/includes/public_header.php';
?>

<section class="hero">
  <div class="wrap hero-grid">
    <div class="hero-copy">
      <div class="hero-eyebrow">
        <span class="live-chip"><span class="live-dot"></span>Official channel · live</span>
        <span class="eyebrow no-rule">OMSU Lubang · SAS</span>
      </div>

      <h1 data-reveal>
        <span class="line">Every official notice.</span>
        <span class="line text-gradient">One campus signal.</span>
      </h1>

      <p class="hero-lede" data-reveal data-delay="120">
        Announcements, deadlines, scholarships and student activities from all eleven
        Student Affairs and Services units — organized, verified, and published in one place.
      </p>

      <form class="hero-search" action="announcements.php" method="get" role="search" data-reveal data-delay="200">
        <?= icon('search', '', 19) ?>
        <input type="text" name="q" placeholder="Search scholarships, enrollment, library hours…" aria-label="Search announcements" data-quick-search>
        <button class="btn btn-primary" type="submit"><span>Search</span><?= icon('arrow-right', '', 16) ?></button>
      </form>

      <div class="hero-meta" data-reveal data-delay="280">
        <div class="hero-stat"><b data-count="<?= $publishedCount ?>" data-count-duration="1600">0</b><span>Live announcements</span></div>
        <div class="hero-stat-sep"></div>
        <div class="hero-stat"><b data-count="<?= $unitCount ?>" data-count-duration="1200">0</b><span>SAS units</span></div>
        <div class="hero-stat-sep"></div>
        <div class="hero-stat"><b data-count="<?= $deadlineCount ?>" data-count-duration="1400">0</b><span>Upcoming deadlines</span></div>
      </div>
    </div>

    <div class="hero-stage" aria-hidden="true">
      <div class="stage-glow"></div>
      <div class="stage-orbit o1"></div>
      <div class="stage-orbit o2"></div>
      <div class="stage-orbit o3"></div>

      <div class="holo-wrap" data-tilt data-tilt-max="9">
        <div class="holo-card" style="--unit:<?= e($holo['unit_color'] ?? '#2ee6ff') ?>">
          <div class="holo-top">
            <?php if ($holo && ($holo['priority'] ?? '') === 'urgent'): ?>
              <span class="holo-urgent"><?= icon('alert', '', 11) ?>Urgent notice</span>
            <?php else: ?>
              <span class="holo-urgent" style="color:var(--accent);background:rgba(var(--accent-rgb),.1);border-color:rgba(var(--accent-rgb),.3)"><?= icon('sparkles', '', 11) ?>Featured</span>
            <?php endif; ?>
            <span class="holo-live"><span class="live-dot"></span>Verified</span>
          </div>
          <div class="holo-body">
            <div class="holo-unit"><span class="dot"></span><?= e($holo['unit_name'] ?? 'Student Affairs & Services') ?></div>
            <div class="holo-title"><?= e(excerpt($holo['title'] ?? 'No announcements published yet', 96)) ?></div>
          </div>
          <div class="holo-countdown">
            <div class="holo-days">
              <?php if ($holoDays !== null && $holoDays >= 0): ?>
                <b><?= $holoDays ?></b>
                <span>days<br>to deadline</span>
              <?php else: ?>
                <b><?= (int) ($holo['views'] ?? 0) ?></b>
                <span>students<br>reached</span>
              <?php endif; ?>
            </div>
            <?php if ($holo): ?>
              <a class="holo-link" href="announcement_details.php?id=<?= (int) $holo['id'] ?>" tabindex="-1">Read notice <?= icon('arrow-up-right', '', 13) ?></a>
            <?php endif; ?>
          </div>
          <div class="holo-barcode">
            <?php for ($i = 0; $i < 22; $i++): ?><i style="width:<?= (($i * 7) % 3) + 1 ?>px;height:<?= 8 + (($i * 5) % 8) ?>px"></i><?php endfor; ?>
          </div>
        </div>

        <div class="holo-float holo-f1">
          <span class="mini-ico"><?= icon('shield', '', 14) ?></span>
          <div><small>Workflow</small>Approved before publish</div>
        </div>
        <div class="holo-float holo-f2">
          <span class="mini-ico"><?= icon('users', '', 14) ?></span>
          <div><small>Network</small><?= $unitCount ?> units · one portal</div>
        </div>
      </div>

      <span class="stage-caption">SAS · centralized information system</span>
    </div>
  </div>
</section>

<?php if ($ticker): ?>
<div class="ticker" aria-label="Upcoming campus dates">
  <div class="ticker-track">
    <?php for ($pass = 0; $pass < 2; $pass++): ?>
      <?php foreach ($ticker as $t): $date = $t['deadline'] ?: $t['event_date']; ?>
        <a class="ticker-item" href="announcement_details.php?id=<?= (int) $t['id'] ?>" <?= $pass ? 'aria-hidden="true" tabindex="-1"' : '' ?>>
          <span class="ticker-date"><?= e(fmt_date($date)) ?></span>
          <span><?= e(excerpt($t['title'], 64)) ?></span>
          <span class="ticker-sep"></span>
          <span class="ticker-date" style="color:var(--text-3)"><?= e($t['unit_name']) ?></span>
        </a>
      <?php endforeach; ?>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>

<section class="section" id="featured">
  <div class="wrap">
    <div class="section-head" data-reveal>
      <div>
        <span class="eyebrow">The latest signals</span>
        <h2>Announcements that<br>matter right now.</h2>
      </div>
      <a class="section-link" href="announcements.php">Browse all announcements <?= icon('arrow-right', '', 15) ?></a>
    </div>

    <?php if ($featuredRows): ?>
      <div class="feature-grid" data-stagger>
        <?php foreach ($featuredRows as $i => $row): ?>
          <?= announcement_card($row, $i === 0 ? 'hero' : 'side') ?>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <?= render_empty_state('megaphone', 'The channel is quiet', 'No announcements have been published yet. Once a unit publishes its first notice it will appear here.', 'login.php', 'Open the staff portal') ?>
    <?php endif; ?>
  </div>
</section>

<section class="section section-tight" id="units">
  <div class="wrap">
    <div class="section-head" data-reveal>
      <div>
        <span class="eyebrow">Eleven offices, one index</span>
        <h2>Find your unit. Follow its signal.</h2>
        <p>Each SAS unit maintains its own page with announcements, office details, services and downloadable forms.</p>
      </div>
      <a class="section-link" href="announcements.php">All units <?= icon('arrow-right', '', 15) ?></a>
    </div>

    <div class="unit-grid" data-stagger>
      <?php foreach ($unitRows as $unit): ?>
        <a class="unit-tile" href="unit_page.php?unit=<?= e($unit['slug']) ?>" style="--unit:<?= e($unit['color']) ?>" data-reveal>
          <span class="unit-ico"><?= icon(unit_icon_name($unit), '', 20) ?></span>
          <span class="unit-name"><?= e($unit['unit_name']) ?></span>
          <span class="unit-meta">
            <span class="count"><?= (int) ($countByUnit[$unit['slug']] ?? 0) ?> live</span>
            <?= icon('arrow-up-right', 'unit-arrow', 14) ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section" id="dates">
  <div class="wrap">
    <div class="section-head" data-reveal>
      <div>
        <span class="eyebrow">Agenda</span>
        <h2>Deadlines and days worth showing up for.</h2>
      </div>
      <a class="section-link" href="calendar.php">Full calendar <?= icon('calendar', '', 15) ?></a>
    </div>

    <div class="dates-layout">
      <div class="panel panel-pad" data-reveal>
        <div class="section-title" style="margin-bottom:8px">
          <h2 style="font-size:15px">Next on campus</h2>
          <span class="mono">Updated live</span>
        </div>
        <?php if ($agenda): ?>
          <div class="date-list">
            <?php foreach ($agenda as $item): ?>
              <a class="date-row" href="announcement_details.php?id=<?= (int) $item['id'] ?>" style="--unit:<?= e($item['color'] ?: 'var(--accent)') ?>">
                <span class="date-block">
                  <b><?= e(date('d', strtotime($item['date']))) ?></b>
                  <span><?= e(strtoupper(date('M', strtotime($item['date'])))) ?></span>
                </span>
                <span class="date-info">
                  <h4><?= e($item['title']) ?></h4>
                  <p><?= e($item['unit']) ?></p>
                  <span class="date-chip"><?= icon($item['type'] === 'Deadline' ? 'clock' : 'calendar', '', 11) ?><?= e($item['type']) ?></span>
                </span>
              </a>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <?= render_empty_state('calendar', 'No upcoming dates', 'Events and deadlines will appear here as soon as units publish them.') ?>
        <?php endif; ?>
      </div>

      <div class="panel mini-cal" data-reveal>
        <div class="mini-cal-head">
          <b><?= e(date('F Y')) ?></b>
          <span class="mono"><?= count($eventDays) ?> marked</span>
        </div>
        <div class="mini-days">
          <?php foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $d): ?><span><?= $d ?></span><?php endforeach; ?>
        </div>
        <div class="mini-grid">
          <?php for ($i = 1; $i < $firstWeekday; $i++): ?><span class="mini-cell is-muted"></span><?php endfor; ?>
          <?php for ($d = 1; $d <= $daysInMonth; $d++):
              $isToday = date('Y-m-d') === date('Y-m-') . str_pad((string) $d, 2, '0', STR_PAD_LEFT);
              $hasEvent = isset($eventDays[$d]);
          ?>
            <span class="mini-cell <?= $isToday ? 'is-today' : '' ?> <?= $hasEvent ? 'has-event' : '' ?>"><?= $d ?></span>
          <?php endfor; ?>
        </div>
        <div class="mini-cal-foot">
          <div class="mini-legend">
            <span><i></i>Event or deadline</span>
            <span><i style="background:var(--accent-3)"></i>Today</span>
          </div>
          <a class="section-link" href="calendar.php" style="padding:6px 12px;font-size:11px">Open <?= icon('arrow-up-right', '', 12) ?></a>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section section-tight">
  <div class="wrap">
    <div class="archive-cta" data-reveal="scale">
      <div>
        <span class="eyebrow">Institutional memory</span>
        <h2 style="margin-top:14px">The archive remembers.</h2>
        <p>Expired advisories, concluded activities and past academic calendars remain available for reference — <?= $archiveCount ?> archived notices and counting.</p>
        <div style="margin-top:22px;display:flex;gap:10px;flex-wrap:wrap">
          <a class="btn btn-primary" href="archive.php"><?= icon('archive', '', 15) ?> Browse the archive</a>
          <a class="btn" href="announcements.php"><?= icon('megaphone', '', 15) ?> Current announcements</a>
        </div>
      </div>
      <div class="archive-cta-actions">
        <span class="archive-note">SAS CMS / institutional records</span>
        <div class="hero-stat"><b data-count="<?= $archiveCount ?>">0</b><span>Archived announcements</span></div>
        <div class="hero-stat"><b data-count="<?= (int) sum_views() ?>" data-count-duration="1800">0</b><span>Total reads</span></div>
      </div>
    </div>
  </div>
</section>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
