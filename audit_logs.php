<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_cap('view_admin');
if (!is_admin()) {
    flash('error', 'Audit logs are restricted to system administrators.');
    redirect('dashboard.php');
}

$page_title = 'Audit logs';
$page_crumb = 'Insights';

$action = trim((string) ($_GET['action'] ?? ''));
$q      = trim((string) ($_GET['q'] ?? ''));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$per    = 25;

$where = ['1 = 1'];
$args  = [];
if ($action !== '') { $where[] = 'l.action = ?'; $args[] = $action; }
if ($q !== '') {
    $where[] = '(l.description LIKE ? OR u.full_name LIKE ? OR l.ip_address LIKE ?)';
    $like = '%' . $q . '%';
    array_push($args, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);

$total = (int) scalar('SELECT COUNT(*) FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id WHERE ' . $whereSql, $args);
$pager = paginate($total, $page, $per);
$rows = all(
    'SELECT l.*, u.full_name, u.role FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id
      WHERE ' . $whereSql . '
      ORDER BY l.created_at DESC, l.id DESC LIMIT ' . (int) $per . ' OFFSET ' . (int) (($page - 1) * $per),
    $args
);

$actions = [];
foreach (all('SELECT action, COUNT(*) AS total FROM audit_logs GROUP BY action ORDER BY total DESC') as $a) {
    $actions[$a['action']] = (int) $a['total'];
}

$actionIcons = [
    'create' => 'plus', 'edit' => 'edit', 'submit' => 'send', 'approve' => 'check-circle',
    'return' => 'refresh', 'reject' => 'x-circle', 'publish' => 'megaphone', 'archive' => 'archive',
    'restore' => 'refresh', 'login' => 'key', 'logout' => 'logout', 'login_failed' => 'alert',
    'delete' => 'trash', 'update' => 'edit', 'setup' => 'settings', 'export' => 'download', 'download' => 'download',
];

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Accountability</span>
    <h1 style="margin-top:10px">Audit logs</h1>
    <p>Every significant action — sign-in, creation, review, publication and archiving — with the actor, timestamp and IP address.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn" href="users.php"><?= icon('users', '', 15) ?> Accounts</a>
  </div>
</div>

<div class="report-summary">
  <div class="mini-stat"><b data-count="<?= (int) array_sum($actions) ?>">0</b><span>Total events</span></div>
  <div class="mini-stat"><b data-count="<?= $actions['approve'] ?? 0 ?>">0</b><span>Approvals</span></div>
  <div class="mini-stat"><b data-count="<?= $actions['publish'] ?? 0 ?>">0</b><span>Publications</span></div>
  <div class="mini-stat"><b data-count="<?= $actions['login_failed'] ?? 0 ?>">0</b><span>Failed sign-ins</span></div>
</div>

<div class="table-card" data-reveal>
  <div class="table-toolbar">
    <h3><?= $total ?> log entr<?= $total === 1 ? 'y' : 'ies' ?></h3>
    <form class="filters-inline" method="get" action="audit_logs.php">
      <span class="input-icon"><?= icon('search', '', 14) ?><input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="Search actor, description, IP" aria-label="Search logs"></span>
      <select class="select" name="action" onchange="this.form.submit()" aria-label="Filter action">
        <option value="">All actions</option>
        <?php foreach ($actions as $key => $count): ?>
          <option value="<?= e($key) ?>" <?= $action === $key ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $key))) ?> (<?= $count ?>)</option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-sm" type="submit"><?= icon('filter', '', 13) ?> Filter</button>
    </form>
  </div>

  <?php if ($rows): ?>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>Event</th><th>Actor</th><th>Description</th><th>IP address</th><th>Timestamp</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $log): ?>
            <tr>
              <td>
                <span class="row" style="gap:8px">
                  <span class="feed-dot" style="width:26px;height:26px;border-radius:8px"><?= icon($actionIcons[$log['action']] ?? 'activity', '', 12) ?></span>
                  <span class="chip" style="font-size:8.5px"><?= e(ucfirst(str_replace('_', ' ', (string) $log['action']))) ?></span>
                </span>
              </td>
              <td>
                <div class="cell-title" style="min-width:120px">
                  <b style="font-size:11.5px"><?= e($log['full_name'] ?: 'System') ?></b>
                  <small><?= e($log['role'] ? role_label((string) $log['role']) : 'automated') ?></small>
                </div>
              </td>
              <td><span style="font-size:11.5px;color:var(--text-2)"><?= e($log['description']) ?></span></td>
              <td><span class="mono" style="font-size:9.5px;color:var(--text-3)"><?= e($log['ip_address']) ?></span></td>
              <td><span class="dim" style="font-size:10.5px"><?= e(fmt_datetime($log['created_at'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="mono">Page <?= $pager['page'] ?> of <?= $pager['pages'] ?></span><?= pagination_html($pager) ?></div>
  <?php else: ?>
    <?= render_empty_state('shield', 'No audit entries match', 'Adjust the filters or search keyword to inspect a different slice of the trail.', 'audit_logs.php', 'Reset logs') ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
