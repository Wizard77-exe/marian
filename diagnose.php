<?php
declare(strict_types=1);

@ini_set('display_errors', '1');
@ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

/**
 * SAS CMS — setup checker.
 * Open this page when the site does not load. It reports the PHP environment,
 * database connectivity and whether the tables exist. Safe to delete afterwards.
 */

$rows   = [];
$errors = [];

function add_row(array &$rows, string $label, string $value, string $state = 'ok'): void
{
    $rows[] = ['label' => $label, 'value' => $value, 'state' => $state];
}

add_row($rows, 'PHP version', PHP_VERSION, version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'fail');
add_row($rows, 'Server API', PHP_SAPI);
add_row($rows, 'PDO drivers', implode(', ', PDO::getAvailableDrivers()) ?: 'none');
add_row($rows, 'pdo_mysql', extension_loaded('pdo_mysql') ? 'loaded' : 'MISSING', extension_loaded('pdo_mysql') ? 'ok' : 'fail');
add_row($rows, 'mbstring', extension_loaded('mbstring') ? 'loaded' : 'MISSING', extension_loaded('mbstring') ? 'ok' : 'fail');
add_row($rows, 'fileinfo (uploads)', extension_loaded('fileinfo') ? 'loaded' : 'MISSING', extension_loaded('fileinfo') ? 'ok' : 'fail');
add_row($rows, 'display_errors', (string) ini_get('display_errors'));
add_row($rows, 'error_log', ini_get('error_log') ?: '(default)');
add_row($rows, 'config/config.php readable', is_readable(__DIR__ . '/config/config.php') ? 'yes' : 'NO', is_readable(__DIR__ . '/config/config.php') ? 'ok' : 'fail');
add_row($rows, 'uploads/ writable', is_writable(__DIR__ . '/uploads') ? 'yes' : 'NO', is_writable(__DIR__ . '/uploads') ? 'ok' : 'fail');

try {
    session_start();
    add_row($rows, 'PHP sessions', session_status() === PHP_SESSION_ACTIVE ? 'working' : 'not started', session_status() === PHP_SESSION_ACTIVE ? 'ok' : 'fail');
} catch (Throwable $e) {
    add_row($rows, 'PHP sessions', $e->getMessage(), 'fail');
    $errors[] = 'Sessions: ' . $e->getMessage();
}

$config = null;
$driver = 'unknown';
try {
    $config = require __DIR__ . '/config/config.php';
    $driver = (string) ($config['driver'] ?? 'unknown');
    add_row($rows, 'Database driver', $driver);
} catch (Throwable $e) {
    add_row($rows, 'Database driver', 'config could not be loaded: ' . $e->getMessage(), 'fail');
}

if (is_array($config)) {
    $pdo = null;
    try {
        if ($driver === 'sqlite') {
            $path = (string) ($config['sqlite_path'] ?? '');
            add_row($rows, 'SQLite file', $path);
            add_row($rows, 'SQLite file exists', is_file($path) ? 'yes' : 'no (install.php will create it)');
            $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } else {
            $my = $config['mysql'] ?? [];
            add_row($rows, 'MySQL target', ($my['user'] ?? '?') . '@' . ($my['host'] ?? '?') . ':' . ($my['port'] ?? '?') . '/' . ($my['name'] ?? '?'));
            $dsn = 'mysql:host=' . ($my['host'] ?? '127.0.0.1')
                 . ';port=' . ($my['port'] ?? '3306')
                 . ';dbname=' . ($my['name'] ?? 'sas_cms')
                 . ';charset=' . ($my['charset'] ?? 'utf8mb4');
            $pdo = new PDO($dsn, (string) ($my['user'] ?? ''), (string) ($my['pass'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        }
        add_row($rows, 'Database connection', 'connected', 'ok');

        $tables = ['users', 'sas_units', 'announcements', 'announcement_reviews', 'events', 'notifications', 'audit_logs'];
        $missing = [];
        foreach ($tables as $table) {
            try {
                $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 1');
            } catch (Throwable $e) {
                $missing[] = $table;
            }
        }
        add_row(
            $rows,
            'Tables',
            $missing === [] ? 'all present' : 'missing: ' . implode(', ', $missing),
            $missing === [] ? 'ok' : 'fail'
        );

        if ($missing === []) {
            $count = (int) $pdo->query('SELECT COUNT(*) FROM announcements')->fetchColumn();
            add_row($rows, 'Announcements in database', (string) $count, $count > 0 ? 'ok' : 'warn');
            if ($count === 0) {
                $errors[] = 'Tables exist but there is no content. Open install.php once to load the demo data.';
            }
        } else {
            $errors[] = 'The database is connected but tables are missing. Open install.php once.';
        }
    } catch (Throwable $e) {
        add_row($rows, 'Database connection', $e->getMessage(), 'fail');
        $errors[] = 'Database: ' . $e->getMessage();
    }
}

if ($driver === 'mysql') {
    add_row($rows, 'MySQL service', 'if the connection failed, start MySQL in the XAMPP control panel');
}

$lastError = error_get_last();
if ($lastError !== null && in_array($lastError['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
    $errors[] = 'Last PHP error: ' . $lastError['message'] . ' in ' . $lastError['file'] . ':' . $lastError['line'];
}

$report = "PHP " . PHP_VERSION . " | driver " . $driver . " | " . date('c') . "\n";
foreach ($rows as $row) {
    $report .= $row['label'] . ': ' . $row['value'] . "\n";
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SAS CMS · Diagnostics</title>
<style>
  :root{color-scheme:dark}
  body{margin:0;padding:40px 20px;background:radial-gradient(70% 50% at 50% 0%,#0d2b2f,#05060a 70%);color:#e7eef7;
       font-family:ui-sans-serif,system-ui,-apple-system,sans-serif;line-height:1.6}
  .wrap{max-width:860px;margin:0 auto}
  .eyebrow{font-size:12px;letter-spacing:.18em;text-transform:uppercase;color:#8ea3b8}
  h1{font-size:28px;letter-spacing:-.02em;margin:10px 0 6px}
  p.lead{color:#a9bccd;margin:0 0 26px}
  table{width:100%;border-collapse:collapse;background:#ffffff08;border:1px solid #ffffff1a;border-radius:14px;overflow:hidden}
  th,td{text-align:left;padding:11px 14px;border-bottom:1px solid #ffffff12;font-size:14px;vertical-align:top}
  th{width:230px;color:#9fb3c6;font-weight:600}
  tr:last-child td,tr:last-child th{border-bottom:0}
  td code{background:#ffffff12;padding:1px 6px;border-radius:5px;font-size:12.5px;word-break:break-word}
  .ok{color:#5eead4}.fail{color:#ff8fa3}.warn{color:#ffd479}
  .box{margin-top:24px;padding:18px 20px;border-radius:14px;border:1px solid #ffffff1a;background:#ffffff08}
  .box h2{margin:0 0 8px;font-size:16px}
  .box ul{margin:0;padding-left:20px;color:#b9c7d6}
  .box li{margin:4px 0}
  a{color:#5eead4}
  pre{white-space:pre-wrap;background:#00000059;border:1px solid #ffffff12;border-radius:10px;padding:14px;font-size:12.5px}
</style>
</head>
<body>
<div class="wrap">
  <span class="eyebrow">SAS CMS · setup</span>
  <h1>Diagnostics</h1>
  <p class="lead">Environment, database and table checks. Delete this file after setup.</p>

  <table>
    <?php foreach ($rows as $row): ?>
      <tr>
        <th><?= htmlspecialchars($row['label'], ENT_QUOTES, 'UTF-8') ?></th>
        <td class="<?= htmlspecialchars($row['state'], ENT_QUOTES, 'UTF-8') ?>">
          <?= htmlspecialchars($row['value'], ENT_QUOTES, 'UTF-8') ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>

  <?php if ($errors !== []): ?>
    <div class="box">
      <h2>What to fix</h2>
      <ul>
        <?php foreach ($errors as $error): ?>
          <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php else: ?>
    <div class="box">
      <h2>All checks passed</h2>
      <p>Open <a href="index.php">the public homepage</a> or <a href="login.php">sign in</a>.</p>
    </div>
  <?php endif; ?>

  <p style="margin-top:22px"><a href="install.php">Run the installer</a> · <a href="index.php">Public homepage</a></p>

  <details style="margin-top:26px;color:#8ea3b8">
    <summary style="cursor:pointer">Copyable report</summary>
    <pre><?= htmlspecialchars($report, ENT_QUOTES, 'UTF-8') ?></pre>
  </details>
</div>
</body>
</html>
