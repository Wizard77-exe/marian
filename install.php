<?php
declare(strict_types=1);

// Setup script: surface problems on screen instead of returning a blank 500.
@ini_set('display_errors', '1');
@ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

/**
 * One-step installer — run in the browser or from the CLI:
 *   php install.php            (build schema + demo content)
 *   php install.php --fresh    (wipe and reseed the database)
 *
 * MySQL: creates the `sas_cms` database if it does not exist, then imports the
 * MySQL schema. SQLite: builds database/sas_cms.sqlite from the portable schema.
 */

define('SAS_INSTALLING', true);

require_once __DIR__ . '/includes/db.php';

$cli   = PHP_SAPI === 'cli';
$fresh = $cli
    ? in_array('--fresh', $argv ?? [], true)
    : (isset($_GET['fresh']) && $_GET['fresh'] === '1');

$log   = [];
$error = null;

try {
    if (config('driver') === 'mysql') {
        $my = config('mysql');
        $root = new PDO(
            "mysql:host={$my['host']};port={$my['port']};charset={$my['charset']}",
            $my['user'],
            $my['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        try {
            $root->exec('CREATE DATABASE IF NOT EXISTS `' . $my['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $log[] = 'Database `' . $my['name'] . '` is ready.';
        } catch (PDOException $e) {
            // Shared hosts and Arch's MariaDB often deny CREATE DATABASE to app users.
            // If the database already exists, continue and import into it.
            $log[] = 'Database creation skipped (' . $e->getMessage() . ') — using the existing `' . $my['name'] . '` database.';
        }
        $schema = (string) file_get_contents(__DIR__ . '/database/schema.mysql.sql');
    } else {
        $dir = dirname((string) config('sqlite_path'));
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $log[] = 'SQLite database file: database/sas_cms.sqlite';
        $schema = (string) file_get_contents(__DIR__ . '/database/schema.sqlite.sql');
    }

    $pdo = db();
    foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', $schema) ?: [])) as $statement) {
        $pdo->exec($statement);
    }
    $log[] = 'Schema tables verified.';

    require_once __DIR__ . '/database/seed.php';
    $log = array_merge($log, seed_database($fresh));
} catch (Throwable $e) {
    $error = $e->getMessage();
}

if ($cli) {
    foreach ($log as $line) {
        echo '  ✓ ' . $line . PHP_EOL;
    }
    if ($error) {
        fwrite(STDERR, '  ✗ ' . $error . PHP_EOL);
        exit(1);
    }
    echo PHP_EOL . '  SAS CMS ready. Accounts: admin/admin123 · approver/approver123 · registrar/manager123' . PHP_EOL;
    exit(0);
}

$accounts = [
    ['admin', 'admin123', 'System Administrator'],
    ['approver', 'approver123', 'SAS Coordinator / Approver'],
    ['registrar', 'manager123', 'Unit Content Manager'],
];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SAS CMS · Installation</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700&family=Inter:wght@300..700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
  :root { color-scheme: dark; }
  body { margin:0; min-height:100vh; display:grid; place-items:center; padding:40px 20px;
         background: radial-gradient(1200px 600px at 20% -10%, #0f2b3a 0%, transparent 60%),
                     radial-gradient(900px 500px at 90% 10%, #2a1147 0%, transparent 55%), #05060a;
         color:#e6edf7; font-family:'Inter', system-ui, sans-serif; }
  .card { width:min(680px, 100%); padding:44px; border-radius:28px; border:1px solid rgba(255,255,255,.09);
          background: linear-gradient(160deg, rgba(255,255,255,.06), rgba(255,255,255,.015));
          box-shadow: 0 40px 100px -40px rgba(0,0,0,.9); backdrop-filter: blur(18px); }
  h1 { font-family:'Sora', sans-serif; font-size:32px; letter-spacing:-.03em; margin:0 0 6px; }
  p.lead { color:#93a4bd; margin:0 0 26px; }
  ul { list-style:none; padding:0; margin:0 0 26px; display:grid; gap:10px; }
  li { font-size:14px; padding:12px 16px; border-radius:12px; background:rgba(255,255,255,.035);
       border:1px solid rgba(255,255,255,.06); display:flex; gap:10px; align-items:center; }
  li b { color:#5eead4; font-weight:500; }
  .err { color:#fda4af; background:rgba(244,63,94,.08); border-color:rgba(244,63,94,.3); }
  table { width:100%; border-collapse:collapse; font-size:13.5px; margin-bottom:26px; }
  th { text-align:left; color:#7c8ca5; font-weight:500; font-size:11px; text-transform:uppercase; letter-spacing:.12em; padding-bottom:8px; }
  td { padding:10px 0; border-top:1px solid rgba(255,255,255,.06); }
  code { font-family:'JetBrains Mono', monospace; color:#7dd3fc; }
  .btn { display:inline-flex; align-items:center; gap:10px; padding:14px 26px; border-radius:999px;
         background:linear-gradient(120deg,#22d3ee,#6366f1 55%,#d946ef); color:#04060c; font-weight:600;
         text-decoration:none; letter-spacing:-.01em; }
  .ghost { color:#8ea1bb; font-size:13px; margin-left:16px; text-decoration:none; }
</style>
</head>
<body>
  <div class="card">
    <div style="font-family:'JetBrains Mono',monospace;font-size:11px;letter-spacing:.22em;text-transform:uppercase;color:#5eead4;margin-bottom:14px">SAS CMS · Setup</div>
    <h1><?= $error ? 'Installation needs attention' : 'Installation complete' ?></h1>
    <p class="lead"><?= $error ? 'Review the message below, fix the configuration, and run the installer again.' : 'The database, demo content, and upload folders are ready.' ?></p>

    <ul>
      <?php foreach ($log as $line): ?>
        <li><b>✓</b><span><?= htmlspecialchars($line, ENT_QUOTES) ?></span></li>
      <?php endforeach; ?>
      <?php if ($error): ?>
        <li class="err"><b>✗</b><span><?= htmlspecialchars($error, ENT_QUOTES) ?></span></li>
      <?php endif; ?>
    </ul>

    <?php if (!$error): ?>
      <table>
        <tr><th>Username</th><th>Password</th><th>Role</th></tr>
        <?php foreach ($accounts as $a): ?>
          <tr><td><code><?= $a[0] ?></code></td><td><code><?= $a[1] ?></code></td><td><?= $a[2] ?></td></tr>
        <?php endforeach; ?>
      </table>
      <a class="btn" href="login.php">Open the sign-in screen →</a>
      <a class="ghost" href="index.php">Visit the public portal</a>
    <?php else: ?>
      <a class="btn" href="install.php">Try again</a>
    <?php endif; ?>
  </div>
</body>
</html>
