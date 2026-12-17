<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

$page_title = 'Campus calendar';
$ambient    = 'calm';
sync_announcements();

$month = (string) ($_GET['m'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$monthStart   = strtotime($month . '-01');
$daysInMonth  = (int) date('t', $monthStart);
$firstWeekday = (int) date('N', $monthStart);
$prevMonth    = date('Y-m', strtotime($month . '-01 -1 month'));
$nextMonth    = date('Y-m', strtotime($month . '-01 +1 month'));
$isCurrent    = $month === date('Y-m');

$rows = all(
    "SELECT e.*, a.title AS ann_title, a.id AS ann_id, u.unit_name, u.color
       FROM events e
       JOIN announcements a ON a.id = e.announcement_id
       LEFT JOIN sas_units u ON u.id = a.unit_id
      WHERE a.status = 'published' AND e.start_date BETWEEN ? AND ?
      ORDER BY e.start_date, e.start_time",
    [date('Y-m-01', $monthStart), date('Y-m-t', $monthStart)]
);

$deadlines = all(
    "SELECT a.id, a.title, a.deadline, u.unit_name, u.color
       FROM announcements a LEFT JOIN sas_units u ON u.id = a.unit_id
      WHERE a.status = 'published' AND a.deadline BETWEEN ? AND ?
      ORDER BY a.deadline",
    [date('Y-m-01', $monthStart), date('Y-m-t', $monthStart)]
);

/* day => items */
$byDay = [];
foreach ($rows as $ev) {
    $day = (int) substr($ev['start_date'], 8, 2);
    $byDay[$day][] = [
        'title' => $ev['ann_title'],
        'time'  => $ev['start_time'],
        'color' => $ev['color'] ?: '#5eead4',
        'unit'  => $ev['unit_name'],
        'id'    => (int) $ev['ann_id'],
        'kind'  => 'Activity',
    ];
}
foreach ($deadlines as $dl) {
    $day = (int) substr($dl['deadline'], 8, 2);
    $byDay[$day][] = [
        'title' => $dl['title'],
        'time'  => null,
        'color' => $dl['color'] ?: '#5eead4',
        'unit'  => $dl['unit_name'],
        'id'    => (int) $dl['id'],
        'kind'  => 'Deadline',
    ];
}

$upcoming = all(
    "SELECT e.*, a.title AS ann_title, a.id AS ann_id, u.unit_name, u.color
       FROM events e JOIN announcements a ON a.id = e.announcement_id
       LEFT JOIN sas_units u ON u.id = a.unit_id
      WHERE a.status = 'published' AND e.start_date >= ?
      ORDER BY e.start_date LIMIT 7",
    [date('Y-m-d')]
);

$monthCount = count($rows) + count($deadlines);

include __DIR__ . '/includes/public_header.php';
?>

<section class="page-hero">
  <div class="wrap">
    <div class="crumbs"><a href="index.php">Home</a><span class="sep">/</span><span>Calendar</span></div>
    <span class="eyebrow"><?= $monthCount ?> dates this month</span>
    <h1>Important dates,<br>without the guesswork.</h1>
    <p>Admission, scholarship, organization, library, sports, cultural, guidance and medical activities — consolidated into one campus calendar.</p>
  </div>
</section>

<div class="wrap">
  <div class="cal-layout">
    <div>
      <div class="cal-shell" data-reveal>
        <div class="cal-toolbar">
          <div>
            <h2><?= e(date('F Y', $monthStart)) ?></h2>
            <span class="mono" style="font-size:9px;letter-spacing:.12em;text-transform:uppercase;color:var(--text-3)">
              <?= $monthCount ?> scheduled item<?= $monthCount === 1 ? '' : 's' ?>
              <?= $isCurrent ? ' · current month' : '' ?>
            </span>
          </div>
          <div class="cal-nav">
            <?php if (!$isCurrent): ?><a class="btn btn-sm" href="calendar.php?m=<?= e(date('Y-m')) ?>">Today</a><?php endif; ?>
            <a class="icon-btn" href="calendar.php?m=<?= e($prevMonth) ?>" aria-label="Previous month"><?= icon('arrow-left', '', 15) ?></a>
            <a class="icon-btn" href="calendar.php?m=<?= e($nextMonth) ?>" aria-label="Next month"><?= icon('arrow-right', '', 15) ?></a>
          </div>
        </div>

        <div class="cal-grid">
          <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dow): ?>
            <div class="cal-dow"><?= $dow ?></div>
          <?php endforeach; ?>

          <?php for ($i = 1; $i < $firstWeekday; $i++): ?>
            <div class="cal-cell is-muted"></div>
          <?php endfor; ?>

          <?php for ($day = 1; $day <= $daysInMonth; $day++):
              $date = date('Y-m-', $monthStart) . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
              $isToday = $date === date('Y-m-d');
              $items = $byDay[$day] ?? [];
          ?>
            <div class="cal-cell <?= $isToday ? 'is-today' : '' ?>">
              <span class="cal-num"><?= $day ?></span>
              <div class="cal-events">
                <?php foreach (array_slice($items, 0, 3) as $item): ?>
                  <a class="cal-event" href="announcement_details.php?id=<?= $item['id'] ?>" style="--unit:<?= e($item['color']) ?>" title="<?= e($item['title']) ?>">
                    <?= $item['kind'] === 'Deadline' ? '⏳ ' : '' ?><?= e($item['title']) ?>
                  </a>
                <?php endforeach; ?>
                <?php if (count($items) > 3): ?>
                  <span class="cal-event" style="--unit:var(--text-3);color:var(--text-3)">+<?= count($items) - 3 ?> more</span>
                <?php endif; ?>
              </div>
            </div>
          <?php endfor; ?>

          <?php
          $cellsUsed = ($firstWeekday - 1) + $daysInMonth;
          $trailing = (7 - ($cellsUsed % 7)) % 7;
          for ($i = 0; $i < $trailing; $i++): ?>
            <div class="cal-cell is-muted"></div>
          <?php endfor; ?>
        </div>

        <div class="cal-legend">
          <span><i style="background:var(--accent)"></i> Event</span>
          <span>⏳ Application or submission deadline</span>
          <span><i style="background:var(--accent);border-radius:50%"></i> Today</span>
          <span style="margin-left:auto">Click any entry for the full notice</span>
        </div>
      </div>
    </div>

    <aside class="cal-side">
      <div class="side-card">
        <h4>Coming up</h4>
        <?php if ($upcoming): ?>
          <div class="date-list" style="margin-top:-4px">
            <?php foreach ($upcoming as $ev): ?>
              <a class="date-row" href="announcement_details.php?id=<?= (int) $ev['ann_id'] ?>" style="padding:12px 0;gap:12px;--unit:<?= e($ev['color'] ?: 'var(--accent)') ?>">
                <span class="date-block" style="width:48px"><b style="font-size:19px"><?= e(date('d', strtotime($ev['start_date']))) ?></b><span><?= e(strtoupper(date('M', strtotime($ev['start_date'])))) ?></span></span>
                <span class="date-info">
                  <h4 style="font-size:12.5px"><?= e($ev['ann_title']) ?></h4>
                  <p style="font-size:10.5px"><?= e($ev['unit_name']) ?><?= $ev['start_time'] ? ' · ' . e($ev['start_time']) : '' ?></p>
                </span>
              </a>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <p style="font-size:12px">No upcoming events published yet.</p>
        <?php endif; ?>
      </div>

      <div class="side-card" style="background:linear-gradient(150deg, rgba(var(--accent-rgb),.08), transparent);border-color:rgba(var(--accent-rgb),.2)">
        <h4>About this calendar</h4>
        <p style="font-size:11.5px;line-height:1.65">Dates come directly from approved announcements. A deadline appears when a unit sets an application or submission cut-off; activities appear with their venue and time.</p>
        <a class="btn btn-sm btn-soft" href="announcements.php?sort=deadline" style="margin-top:14px">Deadline index <?= icon('arrow-right', '', 13) ?></a>
      </div>
    </aside>
  </div>
</div>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
