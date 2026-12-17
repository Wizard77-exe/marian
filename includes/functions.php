<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('sas_cms');
    @session_start();
}

date_default_timezone_set((string) config('timezone'));

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

const ROLE_ADMIN    = 'admin';
const ROLE_MANAGER  = 'manager';
const ROLE_APPROVER = 'approver';
const ROLE_STUDENT  = 'student';

/* =========================================================================
   Output helpers
   ========================================================================= */

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Escape and convert newlines to paragraphs. */
function nl2p(?string $text): string
{
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }
    $parts = preg_split('/\n{2,}/', $text) ?: [];
    $html  = '';
    foreach ($parts as $p) {
        $html .= '<p>' . nl2br(e($p), false) . '</p>';
    }
    return $html;
}

function excerpt(?string $text, int $limit = 160): string
{
    $text = trim(preg_replace('/\s+/', ' ', (string) $text) ?? '');
    if (mb_strlen($text) <= $limit) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $limit - 1)) . '…';
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

/* =========================================================================
   Authentication & roles
   ========================================================================= */

function current_user(): ?array
{
    static $user = null;
    static $loaded = false;
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    $id = (int) ($_SESSION['uid'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    $user = one(
        'SELECT u.*, s.unit_name, s.slug AS unit_slug, s.color AS unit_color
           FROM users u
           LEFT JOIN sas_units s ON s.id = u.unit_id
          WHERE u.id = ? AND u.status = ?',
        [$id, 'active']
    );
    if (!$user) {
        unset($_SESSION['uid']);
    }
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    update_row('users', (int) $user['id'], ['last_login' => date('Y-m-d H:i:s')]);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
}

function require_login(): void
{
    if (!is_logged_in()) {
        $next = basename($_SERVER['SCRIPT_NAME'] ?? 'dashboard.php');
        redirect('login.php?next=' . urlencode($next));
    }
}

function role_label(string $role): string
{
    return match ($role) {
        ROLE_ADMIN    => 'System Administrator',
        ROLE_MANAGER  => 'Unit Content Manager',
        ROLE_APPROVER => 'SAS Coordinator / Approver',
        ROLE_STUDENT  => 'Student Viewer',
        default       => ucfirst($role),
    };
}

function capabilities(string $role): array
{
    return match ($role) {
        ROLE_ADMIN    => ['manage_users', 'manage_units', 'manage_categories', 'manage_settings',
                          'create', 'edit_any', 'review', 'publish', 'archive', 'view_admin'],
        ROLE_MANAGER  => ['create', 'edit_own', 'submit', 'view_admin'],
        ROLE_APPROVER => ['review', 'publish', 'archive', 'view_admin'],
        default       => [],
    };
}

function can(string $capability): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    return in_array($capability, capabilities((string) $user['role']), true);
}

function require_cap(string $capability): void
{
    require_login();
    if (!can($capability)) {
        http_response_code(403);
        $page_title = 'Access restricted';
        include __DIR__ . '/app_header.php';
        echo '<div class="page-narrow">' . render_empty_state('shield', 'Access restricted',
            'Your role does not include permission for this action. Contact the system administrator if you believe this is an error.',
            'dashboard.php', 'Return to dashboard') . '</div>';
        include __DIR__ . '/app_footer.php';
        exit;
    }
}

function is_admin(): bool
{
    $u = current_user();
    return $u && $u['role'] === ROLE_ADMIN;
}

function can_review(): bool
{
    $u = current_user();
    if (!$u) {
        return false;
    }
    if ($u['role'] === ROLE_APPROVER) {
        return true;
    }
    return $u['role'] === ROLE_ADMIN && setting('admin_can_approve', '1') === '1';
}

function require_reviewer(): void
{
    require_login();
    if (!can_review()) {
        http_response_code(403);
        exit('Review authority is not assigned to this account.');
    }
}

function can_edit_announcement(array $ann): bool
{
    $u = current_user();
    if (!$u) {
        return false;
    }
    if ($u['role'] === ROLE_ADMIN) {
        return true;
    }
    if ($u['role'] !== ROLE_MANAGER || (int) $ann['user_id'] !== (int) $u['id']) {
        return false;
    }
    return in_array($ann['status'], ['draft', 'returned', 'rejected'], true);
}

function own_status_counts(int $userId): array
{
    $out = [];
    foreach (all('SELECT status, COUNT(*) AS total FROM announcements WHERE user_id = ? GROUP BY status', [$userId]) as $row) {
        $out[$row['status']] = (int) $row['total'];
    }
    return $out;
}

/* =========================================================================
   CSRF & flash messages
   ========================================================================= */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string) ($_POST['_csrf'] ?? '');
    if ($token === '' || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Your session token expired. Go back, refresh the page, and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

/* =========================================================================
   Announcement vocabulary
   ========================================================================= */

function status_meta(string $status): array
{
    return match ($status) {
        'draft'     => ['label' => 'Draft',     'tone' => 'muted',  'icon' => 'edit'],
        'pending'   => ['label' => 'Pending',   'tone' => 'warn',   'icon' => 'clock'],
        'approved'  => ['label' => 'Approved',  'tone' => 'info',   'icon' => 'check-circle'],
        'published' => ['label' => 'Published', 'tone' => 'ok',     'icon' => 'send'],
        'returned'  => ['label' => 'Returned',  'tone' => 'warn',   'icon' => 'refresh'],
        'rejected'  => ['label' => 'Rejected',  'tone' => 'danger', 'icon' => 'x-circle'],
        'archived'  => ['label' => 'Archived',  'tone' => 'muted',  'icon' => 'archive'],
        default     => ['label' => ucfirst($status), 'tone' => 'muted', 'icon' => 'file'],
    };
}

function priority_meta(string $priority): array
{
    return match ($priority) {
        'urgent'    => ['label' => 'Urgent',    'tone' => 'danger'],
        'important' => ['label' => 'Important', 'tone' => 'warn'],
        default     => ['label' => 'Normal',    'tone' => 'muted'],
    };
}

/* =========================================================================
   Publishing engine — runs on every authenticated/public request
   ========================================================================= */

function sync_announcements(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $now = date('Y-m-d H:i:s');
    $today = date('Y-m-d');

    // Approved content whose publication moment has arrived.
    q("UPDATE announcements
          SET status = 'published', published_at = ?
        WHERE status = 'approved'
          AND publish_date IS NOT NULL
          AND publish_date <= ?", [$now, $today]);

    // Published content past its expiry date.
    q("UPDATE announcements
          SET status = 'archived'
        WHERE status = 'published'
          AND expiry_date IS NOT NULL
          AND expiry_date < ?", [$today]);
}

/* =========================================================================
   Audit trail & notifications
   ========================================================================= */

function log_audit(string $action, string $entity, ?int $entityId, string $description): void
{
    $user = current_user();
    insert_row('audit_logs', [
        'user_id'    => $user['id'] ?? null,
        'action'     => $action,
        'entity'     => $entity,
        'entity_id'  => $entityId,
        'description'=> $description,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'cli',
        'created_at' => date('Y-m-d H:i:s'),
    ]);
}

function notify_user(?int $userId, string $message, string $link = '', string $type = 'info'): void
{
    if (!$userId) {
        return;
    }
    insert_row('notifications', [
        'user_id'    => $userId,
        'message'    => $message,
        'link'       => $link,
        'type'       => $type,
        'is_read'    => 0,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
}

function notify_role(string $role, string $message, string $link = '', string $type = 'info'): void
{
    foreach (all('SELECT id FROM users WHERE role = ? AND status = ?', [$role, 'active']) as $u) {
        notify_user((int) $u['id'], $message, $link, $type);
    }
}

function unread_notifications(?int $userId = null): int
{
    $userId = $userId ?? (int) (current_user()['id'] ?? 0);
    return (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
}

function user_notifications(int $userId, int $limit = 8): array
{
    return all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . (int) $limit, [$userId]);
}

/* =========================================================================
   Content lookups
   ========================================================================= */

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'announcement';
}

function unique_slug(string $title, ?int $ignoreId = null): string
{
    $base = slugify($title);
    $slug = $base;
    $i = 2;
    while (true) {
        $row = $ignoreId
            ? one('SELECT id FROM announcements WHERE slug = ? AND id <> ?', [$slug, $ignoreId])
            : one('SELECT id FROM announcements WHERE slug = ?', [$slug]);
        if (!$row) {
            return $slug;
        }
        $slug = $base . '-' . $i++;
    }
}

function units_all(bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM sas_units' . ($activeOnly ? ' WHERE status = ?' : '') . ' ORDER BY sort_order, unit_name';
    return all($sql, $activeOnly ? ['active'] : []);
}

function categories_all(bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM announcement_categories' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY category_name';
    return all($sql, []);
}

function unit_by_slug(string $slug): ?array
{
    return one('SELECT * FROM sas_units WHERE slug = ?', [$slug]);
}

/**
 * Flexible announcement search used by both portals.
 *
 * Supported keys: status (string|array), unit_id, unit_slug, category_id,
 * keyword, priority, user_id, featured, include_expired, sort, limit, offset,
 * public (bool), deadline_from, month.
 */
function announcement_search(array $f = []): array
{
    $where = ['1 = 1'];
    $args  = [];

    $join = ' FROM announcements a
              LEFT JOIN sas_units u ON u.id = a.unit_id
              LEFT JOIN announcement_categories c ON c.id = a.category_id
              LEFT JOIN users us ON us.id = a.user_id';

    if (!empty($f['public'])) {
        $where[] = "a.status = 'published'";
        $where[] = '(a.publish_date IS NULL OR a.publish_date <= ?)';
        $args[]  = date('Y-m-d');
        if (empty($f['include_expired'])) {
            $where[] = '(a.expiry_date IS NULL OR a.expiry_date >= ?)';
            $args[]  = date('Y-m-d');
        }
    }

    if (!empty($f['status'])) {
        $statuses = (array) $f['status'];
        $statuses = array_values(array_filter($statuses, 'is_string'));
        if ($statuses) {
            $where[] = 'a.status IN (' . implode(', ', array_fill(0, count($statuses), '?')) . ')';
            $args    = array_merge($args, $statuses);
        }
    }

    foreach (['unit_id', 'category_id', 'user_id'] as $key) {
        if (!empty($f[$key])) {
            $where[] = 'a.' . $key . ' = ?';
            $args[]  = (int) $f[$key];
        }
    }

    if (!empty($f['unit_slug'])) {
        $where[] = 'u.slug = ?';
        $args[]  = (string) $f['unit_slug'];
    }

    if (!empty($f['category_slug'])) {
        $where[] = 'c.slug = ?';
        $args[]  = (string) $f['category_slug'];
    }

    if (!empty($f['priority'])) {
        $where[] = 'a.priority = ?';
        $args[]  = (string) $f['priority'];
    }

    if (!empty($f['featured'])) {
        $where[] = 'a.is_featured = 1';
    }

    if (!empty($f['keyword'])) {
        $kw = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $f['keyword']) . '%';
        $where[] = '(a.title LIKE ? OR a.content LIKE ? OR u.unit_name LIKE ? OR c.category_name LIKE ?)';
        array_push($args, $kw, $kw, $kw, $kw);
    }

    if (!empty($f['month']) && preg_match('/^\d{4}-\d{2}$/', (string) $f['month'])) {
        $where[] = "(a.event_date LIKE ? OR a.deadline LIKE ?)";
        $args[]  = $f['month'] . '%';
        $args[]  = $f['month'] . '%';
    }

    $whereSql = implode(' AND ', $where);

    $sort = match ($f['sort'] ?? '') {
        'deadline' => 'CASE WHEN a.deadline IS NULL THEN 1 ELSE 0 END, a.deadline ASC, a.id DESC',
        'oldest'   => 'a.publish_date ASC, a.id ASC',
        'priority' => "CASE a.priority WHEN 'urgent' THEN 0 WHEN 'important' THEN 1 ELSE 2 END, a.publish_date DESC, a.id DESC",
        'views'    => 'a.views DESC, a.id DESC',
        default    => "COALESCE(NULLIF(a.publish_date, ''), a.created_at) DESC, a.id DESC",
    };

    $total = (int) scalar('SELECT COUNT(*)' . $join . ' WHERE ' . $whereSql, $args);

    $limit  = (int) ($f['limit'] ?? 9);
    $offset = (int) ($f['offset'] ?? 0);

    $rows = all(
        'SELECT a.*, u.unit_name, u.slug AS unit_slug, u.color AS unit_color, u.icon AS unit_icon,
                c.category_name, c.slug AS category_slug, c.color AS category_color,
                us.full_name AS author_name
         ' . $join . '
         WHERE ' . $whereSql . '
         ORDER BY ' . $sort . '
         LIMIT ' . $limit . ' OFFSET ' . $offset,
        $args
    );

    return ['rows' => $rows, 'total' => $total];
}

function announcement_find(int $id): ?array
{
    return one(
        'SELECT a.*, u.unit_name, u.slug AS unit_slug, u.color AS unit_color, u.icon AS unit_icon,
                u.contact_details, u.location AS unit_location, u.office_hours,
                c.category_name, c.slug AS category_slug,
                us.full_name AS author_name
           FROM announcements a
           LEFT JOIN sas_units u ON u.id = a.unit_id
           LEFT JOIN announcement_categories c ON c.id = a.category_id
           LEFT JOIN users us ON us.id = a.user_id
          WHERE a.id = ?',
        [$id]
    );
}

function announcement_attachments(int $id): array
{
    return all('SELECT * FROM announcement_attachments WHERE announcement_id = ? ORDER BY id', [$id]);
}

function announcement_reviews(int $id): array
{
    return all(
        'SELECT r.*, u.full_name AS reviewer_name, u.role AS reviewer_role
           FROM announcement_reviews r
           LEFT JOIN users u ON u.id = r.reviewer_id
          WHERE r.announcement_id = ?
          ORDER BY r.review_date DESC, r.id DESC',
        [$id]
    );
}

function announcement_events(int $id): array
{
    return all('SELECT * FROM events WHERE announcement_id = ? ORDER BY start_date', [$id]);
}

function counts_by_status(?int $unitId = null): array
{
    $sql = 'SELECT status, COUNT(*) AS total FROM announcements';
    $args = [];
    if ($unitId) {
        $sql .= ' WHERE unit_id = ?';
        $args[] = $unitId;
    }
    $sql .= ' GROUP BY status';
    $out = [];
    foreach (all($sql, $args) as $row) {
        $out[$row['status']] = (int) $row['total'];
    }
    return $out;
}

function sum_views(?int $unitId = null): int
{
    return (int) ($unitId
        ? scalar('SELECT COALESCE(SUM(views), 0) FROM announcements WHERE unit_id = ?', [$unitId])
        : scalar('SELECT COALESCE(SUM(views), 0) FROM announcements'));
}

/* =========================================================================
   Formatting
   ========================================================================= */

function fmt_date(?string $date, bool $long = false): string
{
    if (!$date || $date === '0000-00-00') {
        return '—';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return '—';
    }
    return $long ? date('F j, Y', $ts) : date('M j, Y', $ts);
}

function fmt_datetime(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('M j, Y · g:i A', $ts) : '—';
}

function days_until(?string $date): ?int
{
    if (!$date) {
        return null;
    }
    $ts = strtotime($date . ' 23:59:59');
    if ($ts === false) {
        return null;
    }
    return (int) ceil(($ts - time()) / 86400);
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '—';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . 'm ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . 'h ago';
    }
    if ($diff < 604800) {
        return floor($diff / 86400) . 'd ago';
    }
    return date('M j, Y', $ts);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = '';
    foreach ($parts as $i => $part) {
        if ($i > 1) {
            break;
        }
        $out .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $out ?: '·';
}

function human_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' MB';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024) . ' KB';
    }
    return $bytes . ' B';
}

/* =========================================================================
   Attachments
   ========================================================================= */

function upload_attachment(int $announcementId, array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'row' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'The file could not be uploaded. Please try again.'];
    }
    if (($file['size'] ?? 0) > (int) config('upload_max')) {
        return ['ok' => false, 'error' => 'Attachments must be 5 MB or smaller.'];
    }

    $original = basename((string) ($file['name'] ?? 'attachment'));
    $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowed  = (array) config('allowed_ext');
    if (!in_array($ext, $allowed, true)) {
        return ['ok' => false, 'error' => 'Unsupported file type. Allowed: ' . implode(', ', $allowed) . '.'];
    }

    $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
    $mime  = $finfo ? (string) finfo_file($finfo, $file['tmp_name']) : (string) ($file['type'] ?? '');
    if ($finfo) {
        finfo_close($finfo);
    }
    $badMime = in_array($mime, ['application/x-php', 'text/x-php', 'application/x-httpd-php'], true);
    if ($badMime) {
        return ['ok' => false, 'error' => 'That file type is not permitted.'];
    }

    $dir = rtrim((string) config('uploads_dir'), '/') . '/announcements/' . $announcementId;
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Upload directory could not be created.'];
    }

    $safe = preg_replace('/[^a-z0-9\-_\.]+/i', '-', pathinfo($original, PATHINFO_FILENAME)) ?: 'file';
    $name = $safe . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $dir . '/' . $name;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'The file could not be saved on the server.'];
    }

    $relative = 'uploads/announcements/' . $announcementId . '/' . $name;
    $id = insert_row('announcement_attachments', [
        'announcement_id' => $announcementId,
        'file_name'       => $original,
        'file_path'       => $relative,
        'file_type'       => $mime !== '' ? $mime : $ext,
        'file_size'       => (int) $file['size'],
        'uploaded_at'     => date('Y-m-d H:i:s'),
    ]);

    return ['ok' => true, 'row' => one('SELECT * FROM announcement_attachments WHERE id = ?', [$id])];
}

function delete_attachment(int $attachmentId): void
{
    $att = one('SELECT * FROM announcement_attachments WHERE id = ?', [$attachmentId]);
    if (!$att) {
        return;
    }
    $path = __DIR__ . '/../' . $att['file_path'];
    if (is_file($path)) {
        @unlink($path);
    }
    q('DELETE FROM announcement_attachments WHERE id = ?', [$attachmentId]);
}

function attachment_icon(array $att): string
{
    $mime = (string) ($att['file_type'] ?? '');
    if (str_contains($mime, 'pdf')) {
        return 'file';
    }
    if (str_starts_with($mime, 'image/')) {
        return 'image';
    }
    return 'paperclip';
}

/* =========================================================================
   Inline media — photos, audio and video that live inside the post body
   ========================================================================= */

function announcement_media(int $id): array
{
    return all('SELECT * FROM announcement_media WHERE announcement_id = ? ORDER BY sort_order, id', [$id]);
}

/** Which media kind an extension belongs to, or null when it is not allowed. */
function media_type_for(string $ext): ?string
{
    foreach ((array) config('media_types') as $type => $exts) {
        if (in_array($ext, (array) $exts, true)) {
            return (string) $type;
        }
    }
    return null;
}

function media_kind_of(array $media): string
{
    $type = (string) ($media['media_type'] ?? 'image');
    return in_array($type, ['image', 'audio', 'video'], true) ? $type : 'image';
}

function media_icon_name(array $media): string
{
    return ['image' => 'image', 'audio' => 'music', 'video' => 'video'][media_kind_of($media)] ?? 'image';
}

/** Normalise $_FILES['media'] (a multiple upload) into a flat list of files. */
function media_file_list(array $files): array
{
    if (!isset($files['name'])) {
        return [];
    }
    if (!is_array($files['name'])) {
        return [$files];
    }
    $out = [];
    foreach (array_keys($files['name']) as $i) {
        $out[] = [
            'name'     => $files['name'][$i],
            'type'     => $files['type'][$i] ?? '',
            'tmp_name' => $files['tmp_name'][$i] ?? '',
            'error'    => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $files['size'][$i] ?? 0,
        ];
    }
    return $out;
}

/**
 * Store inline media for an announcement.
 * Returns ['saved' => int, 'errors' => string[]]. Rejected files never block the
 * announcement itself from being saved.
 */
function upload_media(int $announcementId, array $files): array
{
    $max    = (int) config('media_max');
    $folder = rtrim((string) config('uploads_dir'), '/') . '/announcements/' . $announcementId;
    $saved  = 0;
    $errors = [];

    foreach (media_file_list($files) as $file) {
        $original = basename((string) ($file['name'] ?? 'media'));
        $error    = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            $errors[] = $original . ' is larger than the server accepts. Raise upload_max_filesize and post_max_size in php.ini.';
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            $errors[] = $original . ' could not be uploaded. Please try again.';
            continue;
        }

        $ext  = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $type = media_type_for($ext);
        if ($type === null) {
            $errors[] = $original . ': unsupported media type. Use JPG, PNG, WEBP, GIF, MP3, M4A, WAV, OGG, MP4, WEBM or MOV.';
            continue;
        }
        if ((int) ($file['size'] ?? 0) > $max) {
            $errors[] = $original . ' is larger than ' . human_size($max) . '.';
            continue;
        }

        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
        $mime  = $finfo ? (string) finfo_file($finfo, (string) $file['tmp_name']) : (string) ($file['type'] ?? '');
        if ($finfo) {
            finfo_close($finfo);
        }
        $expected = $type === 'image' ? 'image/' : ($type === 'audio' ? 'audio/' : 'video/');
        if ($mime !== '' && !str_starts_with($mime, $expected)) {
            $errors[] = $original . ' does not look like a valid ' . $type . ' file.';
            continue;
        }

        if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            $errors[] = 'The media folder could not be created.';
            break;
        }

        $safe = preg_replace('/[^a-z0-9\-_\.]+/i', '-', pathinfo($original, PATHINFO_FILENAME)) ?: 'media';
        $name = $safe . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file((string) $file['tmp_name'], $folder . '/' . $name)) {
            $errors[] = $original . ' could not be saved on the server.';
            continue;
        }

        insert_row('announcement_media', [
            'announcement_id' => $announcementId,
            'media_type'      => $type,
            'file_name'       => $original,
            'file_path'       => 'uploads/announcements/' . $announcementId . '/' . $name,
            'mime_type'       => $mime !== '' ? $mime : $ext,
            'file_size'       => (int) ($file['size'] ?? 0),
            'sort_order'      => 0,
            'created_at'      => date('Y-m-d H:i:s'),
        ]);
        $saved++;
    }

    return ['saved' => $saved, 'errors' => $errors];
}

function delete_media(int $mediaId): void
{
    $media = one('SELECT * FROM announcement_media WHERE id = ?', [$mediaId]);
    if (!$media) {
        return;
    }
    $path = __DIR__ . '/../' . $media['file_path'];
    if (is_file($path)) {
        @unlink($path);
    }
    q('DELETE FROM announcement_media WHERE id = ?', [$mediaId]);
}

function delete_announcement_media(int $announcementId): void
{
    foreach (announcement_media($announcementId) as $media) {
        delete_media((int) $media['id']);
    }
}

/* =========================================================================
   Pagination & URLs
   ========================================================================= */

function paginate(int $total, int $page, int $per): array
{
    $per    = max(1, $per);
    $pages  = max(1, (int) ceil($total / $per));
    $page   = min(max(1, $page), $pages);
    return [
        'total' => $total,
        'page'  => $page,
        'pages' => $pages,
        'per'   => $per,
        'from'  => $total ? (($page - 1) * $per) + 1 : 0,
        'to'    => min($total, $page * $per),
    ];
}

/** Current URL with query overrides. */
function page_url(array $override = []): string
{
    $script = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $query  = $_GET;
    foreach ($override as $k => $v) {
        if ($v === null || $v === '') {
            unset($query[$k]);
        } else {
            $query[$k] = $v;
        }
    }
    $qs = http_build_query($query);
    return $script . ($qs ? '?' . $qs : '');
}

/* =========================================================================
   Settings
   ========================================================================= */

function settings_all(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    try {
        foreach (all('SELECT skey, svalue FROM settings') as $row) {
            $cache[$row['skey']] = $row['svalue'];
        }
    } catch (Throwable $e) {
        $cache = [];
    }
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    return settings_all()[$key] ?? $default;
}

function setting_set(string $key, string $value): void
{
    $existing = one('SELECT skey FROM settings WHERE skey = ?', [$key]);
    if ($existing) {
        q('UPDATE settings SET svalue = ? WHERE skey = ?', [$value, $key]);
    } else {
        insert_row('settings', ['skey' => $key, 'svalue' => $value]);
    }
}
