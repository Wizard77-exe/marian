<?php
declare(strict_types=1);

/**
 * Thin, portable PDO layer.
 * All application queries use prepared statements with ? placeholders and
 * SQL that works on both MySQL (XAMPP) and SQLite (local preview).
 */

function config(?string $key = null)
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config/config.php';
    }
    return $key === null ? $config : ($config[$key] ?? null);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $driver = config('driver');

    try {
        if ($driver === 'sqlite') {
            $pdo = new PDO('sqlite:' . config('sqlite_path'));
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA journal_mode = WAL');
        } else {
            $my  = config('mysql');
            $dsn = "mysql:host={$my['host']};port={$my['port']};dbname={$my['name']};charset={$my['charset']}";
            $pdo = new PDO($dsn, $my['user'], $my['pass']);
        }
    } catch (PDOException $e) {
        db_setup_page(
            'Database connection unavailable',
            'MySQL could not be reached. Start MySQL in the XAMPP control panel, check the credentials in config/config.php, then open install.php to build the database.',
            $e->getMessage()
        );
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    try {
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    } catch (Throwable $e) {
        // Driver does not support the attribute; safe to ignore.
    }

    // The installer connects before its tables exist, so it opts out of this check.
    if (!defined('SAS_INSTALLING')) {
        try {
            $pdo->query('SELECT 1 FROM users LIMIT 1');
        } catch (PDOException $e) {
            db_setup_page(
                'The database is connected, but empty',
                'The sas_cms database exists but its tables do not. Open install.php once to create the tables and load the demo content.',
                $e->getMessage()
            );
        }
    }

    return $pdo;
}

/**
 * Friendly setup screen for connection/schema problems (instead of an empty 500).
 */
function db_setup_page(string $heading, string $hint, string $detail = ''): never
{
    http_response_code(503);
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . $h($heading) . ' · SAS CMS</title><style>';
    echo 'body{background:radial-gradient(60% 60% at 50% 0%,#0e2a2e 0%,#05060a 65%);color:#e6edf7;'
       . 'font-family:ui-sans-serif,system-ui,-apple-system,sans-serif;display:grid;place-items:center;'
       . 'min-height:100vh;margin:0;padding:24px;line-height:1.65}'
       . '.card{max-width:620px;width:100%;padding:38px 34px;border:1px solid #ffffff1f;border-radius:22px;'
       . 'background:linear-gradient(160deg,#ffffff0d,#ffffff05);box-shadow:0 30px 80px #00000080}'
       . '.dot{width:10px;height:10px;border-radius:50%;background:#5eead4;box-shadow:0 0 18px #5eead4;display:inline-block;margin-right:10px}'
       . '.eyebrow{font-size:12px;letter-spacing:.18em;text-transform:uppercase;color:#8ea3b8}'
       . 'h1{font-size:26px;line-height:1.25;margin:18px 0 12px;letter-spacing:-.02em}'
       . 'p{color:#b9c7d6;margin:0 0 14px}'
       . 'a.btn{display:inline-block;margin-top:14px;padding:12px 22px;border-radius:999px;background:#5eead4;'
       . 'color:#04120f;font-weight:650;text-decoration:none}'
       . 'code{background:#ffffff10;padding:2px 7px;border-radius:6px;font-size:13px}'
       . 'details{margin-top:20px;font-size:12.5px;color:#8ea3b8}'
       . 'summary{cursor:pointer}pre{white-space:pre-wrap;word-break:break-word;margin:10px 0 0;color:#9fb3c6}';
    echo '</style></head><body><main class="card">';
    echo '<span class="eyebrow"><span class="dot"></span>SAS CMS · setup</span>';
    echo '<h1>' . $h($heading) . '</h1>';
    echo '<p>' . $h($hint) . '</p>';
    echo '<p>Need a checklist? Open <code>diagnose.php</code> for the environment report.</p>';
    echo '<a class="btn" href="install.php">Open the installer</a>';
    if ($detail !== '') {
        echo '<details><summary>Technical detail</summary><pre>' . $h($detail) . '</pre></details>';
    }
    echo '</main></body></html>';
    exit;
}

/** Run a prepared statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute(array_values($params));
    return $stmt;
}

/** All rows. */
function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

/** First row or null. */
function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** Single scalar value. */
function scalar(string $sql, array $params = [])
{
    $value = q($sql, $params)->fetchColumn();
    return $value === false ? null : $value;
}

/** Insert an associative array and return the new id. */
function insert_row(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql  = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES ('
          . implode(', ', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

/** Update by id. */
function update_row(string $table, int $id, array $data): void
{
    $sets = [];
    foreach (array_keys($data) as $col) {
        $sets[] = $col . ' = ?';
    }
    $params   = array_values($data);
    $params[] = $id;
    q('UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
}
