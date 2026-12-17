<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_login();
$user = current_user();
if (!in_array($user['role'], [ROLE_ADMIN, ROLE_APPROVER], true)) {
    flash('error', 'Reports are available to approvers and administrators.');
    redirect('dashboard.php');
}
sync_announcements();

$page_title = 'Reports';
$page_crumb = 'Insights';

$unit   = trim((string) ($_GET['unit'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$from   = trim((string) ($_GET['from'] ?? ''));
$to     = trim((string) ($_GET['to'] ?? ''));
$q      = trim((string) ($_GET['q'] ?? ''));

$where = ['1 = 1'];
$args  = [];
$join = ' FROM announcements a
          LEFT JOIN sas_units u ON u.id = a.unit_id
          LEFT JOIN announcement_categories c ON c.id = a.category_id
          LEFT JOIN users us ON us.id = a.user_id';

if ($unit !== '') { $where[] = 'u.slug = ?'; $args[] = $unit; }
if ($status !== '' && in_array($status, ['draft', 'pending', 'approved', 'published', 'returned', 'rejected', 'archived'], true)) {
    $where[] = 'a.status = ?';
    $args[] = $status;
}
if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'a.publish_date >= ?'; $args[] = $from; }
if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $where[] = 'a.publish_date <= ?'; $args[] = $to; }
if ($q !== '') {
    $where[] = '(a.title LIKE ? OR a.content LIKE ?)';
    $args[] = '%' . $q . '%';
    $args[] = '%' . $q . '%';
}
$whereSql = implode(' AND ', $where);

$rows = all(
    'SELECT a.*, u.unit_name, u.slug AS unit_slug, u.color AS unit_color,
            c.category_name, us.full_name AS author_name
     ' . $join . ' WHERE ' . $whereSql . '
     ORDER BY COALESCE(NULLIF(a.publish_date, \'\'), a.created_at) DESC, a.id DESC LIMIT 2000',
    $args
);

/* CSV export */
if (($_GET['export'] ?? '') === 'csv') {
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sas-announcement-report-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ID', 'Title', 'Unit', 'Category', 'Status', 'Priority', 'Published', 'Deadline', 'Expires', 'Views', 'Author']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'], $r['title'], $r['unit_name'], $r['category_name'], $r['status'], $r['priority'],
            $r['publish_date'], $r['deadline'], $r['expiry_date'], $r['views'], $r['author_name'],
        ]);
    }
    fclose($out);
    log_audit('export', 'report', null, 'Exported ' . count($rows) . ' announcement records to CSV.');
    exit;
}

$byStatus = [];
$byUnit = [];
$byMonth = [];
$monthKeys = [];
for ($i = 7; $i >= 0; $i--) {
    $key = date('Y-m', strtotime('-' . $i . ' months'));
    $monthKeys[$key] = date('M', strtotime($key . '-01'));
    $byMonth[$key] = 0;
}
foreach ($rows as $r) {
    $byStatus[$r['status']] = ($byStatus[$r['status']] ?? 0) + 1;
    $uSlug = $r['unit_slug'] ?: 'unassigned';
    if (!isset($byUnit[$uSlug])) {
        $byUnit[$uSlug] = ['name' => $r['unit_name'] ?: 'Unassigned', 'color' => $r['unit_color'] ?: '#5eead4', 'total' => 0, 'published' => 0, 'pending' => 0];
    }
    $byUnit[$uSlug]['total']++;
    if ($r['status'] === 'published') $byUnit[$uSlug]['published']++;
    if ($r['status'] === 'pending') $byUnit[$uSlug]['pending']++;
    $mKey = substr((string) ($r['publish_date'] ?: $r['created_at']), 0, 7);
    if (array_key_exists($mKey, $byMonth)) {
        $byMonth[$mKey]++;
    }
}
uasort($byUnit, fn($a, $b) => $b['total'] <=> $a['total']);
$maxUnit = 1;
foreach ($byUnit as $u) { $maxUnit = max($maxUnit, $u['total']); }
$donut = donut_items($byStatus);
$chart = ['labels' => array_values($monthKeys), 'values' => array_values($byMonth)];

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Analytics &amp; exports</span>
    <h1 style="margin-top:10px">Announcement reports</h1>
    <p>Publication volume, unit distribution and workflow health. Filter the register, then export exactly what you see.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="<?= e(page_url(['export' => 'csv'])) ?>"><?= icon('download', '', 15) ?> Export CSV</a>
    <button class="btn" type="button" onclick="window.print()"><?= icon('file', '', 15) ?> Print view</button>
  </div>
</div>

<form class="report-filters" method="get" action="reports.php">
  <div class="field"><label for="unit">SAS unit</label>
    <select class="select" id="unit" name="unit">
      <option value="">All units</option>
      <?php foreach (units_all() as $u): ?><option value="<?= e($u['slug']) ?>" <?= $unit === $u['slug'] ? 'selected' : '' ?>><?= e($u['unit_name']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field"><label for="status">Status</label>
    <select class="select" id="status" name="status">
      <option value="">Any status</option>
      <?php foreach (['draft', 'pending', 'approved', 'published', 'returned', 'rejected', 'archived'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(status_meta($s)['label']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field"><label for="from">Published from</label><input class="input" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="field"><label for="to">Published to</label><input class="input" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="field" style="flex:1"><label for="q">Keyword</label><input class="input" type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Title or content"></div>
  <button class="btn btn-primary" type="submit"><?= icon('filter', '', 15) ?> Apply filters</button>
  <a class="btn" href="reports.php">Reset</a>
</form>

<div class="report-summary">
  <div class="mini-stat"><b data-count="<?= count($rows) ?>">0</b><span>Matching records</span></div>
  <div class="mini-stat"><b data-count="<?= $byStatus['published'] ?? 0 ?>">0</b><span>Published</span></div>
  <div class="mini-stat"><b data-count="<?= $byStatus['pending'] ?? 0 ?>">0</b><span>Pending</span></div>
  <div class="mini-stat"><b data-count="<?= ($byStatus['returned'] ?? 0) + ($byStatus['rejected'] ?? 0) ?>">0</b><span>Returned / rejected</span></div>
</div>

<div class="report-grid">
  <section class="panel" data-reveal>
    <div class="panel-head">
      <div><div class="panel-title">Publication trend</div><div class="panel-sub">Filtered records by publication month</div></div>
      <span class="chip">8 months</span>
    </div>
    <div class="panel-body"><div class="chart-box" data-chart="area" data-series='<?= json_encode($chart) ?>'></div></div>
  </section>

  <section class="panel" data-reveal>
    <div class="panel-head">
      <div><div class="panel-title">Status distribution</div><div class="panel-sub">Workflow position of filtered records</div></div>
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
          <?php if (!$donut['items']): ?><span class="dim" style="font-size:11px">No records match.</span><?php endif; ?>
        </div>
      </div>
    </div>
  </section>
</div>

<div class="report-grid" style="margin-top:16px">
  <section class="panel" data-reveal>
    <div class="panel-head">
      <div><div class="panel-title">Volume by SAS unit</div><div class="panel-sub">All matching records</div></div>
    </div>
    <div class="panel-body">
      <div class="bars">
        <?php foreach ($byUnit as $u): ?>
          <div class="bar-row" style="--unit:<?= e($u['color']) ?>">
            <div>
              <div class="bar-meta"><span class="bar-label"><span class="dot" style="background:<?= e($u['color']) ?>"></span><span><?= e($u['name']) ?></span></span></div>
              <div class="bar-track"><div class="bar-fill" data-w="<?= max(2, round(($u['total'] / $maxUnit) * 100)) ?>%"></div></div>
            </div>
            <span class="bar-value"><?= (int) $u['total'] ?></span>
          </div>
        <?php endforeach; ?>
        <?php if (!$byUnit): ?><p class="dim" style="font-size:12px">No records match the current filters.</p><?php endif; ?>
      </div>
    </div>
  </section>

  <section class="panel" data-reveal>
    <div class="panel-head">
      <div><div class="panel-title">Unit summary</div><div class="panel-sub">Publication and workflow counts</div></div>
    </div>
    <div class="table-wrap" style="max-height:360px">
      <table class="data">
        <thead><tr><th>Unit</th><th>Total</th><th>Live</th><th>Pending</th></tr></thead>
        <tbody>
          <?php foreach ($byUnit as $u): ?>
            <tr>
              <td><span class="cell-unit" style="--unit:<?= e($u['color']) ?>"><span class="dot"></span><?= e($u['name']) ?></span></td>
              <td><span class="mono" style="font-size:10px"><?= (int) $u['total'] ?></span></td>
              <td><span class="mono" style="font-size:10px;color:var(--ok)"><?= (int) $u['published'] ?></span></td>
              <td><span class="mono" style="font-size:10px;color:var(--warn)"><?= (int) $u['pending'] ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<section class="panel" style="margin-top:16px" data-reveal>
  <div class="panel-head">
    <div><div class="panel-title">Matching records</div><div class="panel-sub">Up to 2,000 rows · use CSV export for the full set</div></div>
    <span class="mono" style="font-size:9px;letter-spacing:.12em;text-transform:uppercase;color:var(--text-3)"><?= e(setting('reports_signatory', 'SAS Coordinator')) ?></span>
  </div>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Announcement</th><th>Unit</th><th>Status</th><th>Published</th><th>Expires</th><th>Views</th></tr></thead>
      <tbody>
        <?php foreach (array_slice($rows, 0, 40) as $r): ?>
          <tr>
            <td><div class="cell-title"><b><?= e($r['title']) ?></b><small><?= e($r['category_name']) ?></small></div></td>
            <td><span class="cell-unit" style="--unit:<?= e($r['unit_color'] ?: '#5eead4') ?>"><span class="dot"></span><?= e($r['unit_name']) ?></span></td>
            <td><?= status_badge((string) $r['status']) ?></td>
            <td><span style="font-size:11.5px"><?= e($r['publish_date'] ? fmt_date($r['publish_date']) : '—') ?></span></td>
            <td><span class="dim" style="font-size:11.5px"><?= e($r['expiry_date'] ? fmt_date($r['expiry_date']) : '—') ?></span></td>
            <td><span class="mono" style="font-size:10px"><?= (int) $r['views'] ?></span></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" style="text-align:center;padding:30px;color:var(--text-3)">No records match the selected filters.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <div class="table-foot">
    <span class="mono">Showing <?= min(40, count($rows)) ?> of <?= count($rows) ?> matching record(s)</span>
    <span class="dim" style="font-size:11px">Generated <?= e(fmt_datetime(date('Y-m-d H:i:s'))) ?></span>
  </div>
</section>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
