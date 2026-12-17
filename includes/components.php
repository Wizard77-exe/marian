<?php
declare(strict_types=1);

require_once __DIR__ . '/icons.php';

/* =========================================================================
   Reusable presentation components
   ========================================================================= */

function render_empty_state(string $icon, string $title, string $text, ?string $href = null, ?string $cta = null): string
{
    $html = '<div class="empty" data-reveal>';
    $html .= '<div class="empty-orb">' . icon($icon, '', 30) . '</div>';
    $html .= '<h3>' . e($title) . '</h3>';
    $html .= '<p>' . e($text) . '</p>';
    if ($href && $cta) {
        $html .= '<a class="btn btn-primary" href="' . e($href) . '">' . e($cta) . icon('arrow-right', 'mr', 16) . '</a>';
    }
    return $html . '</div>';
}

function status_badge(string $status): string
{
    $meta = status_meta($status);
    return '<span class="status" data-tone="' . e($meta['tone']) . '">' . e($meta['label']) . '</span>';
}

function priority_badge(string $priority): string
{
    $meta = priority_meta($priority);
    return '<span class="priority" data-tone="' . e($meta['tone']) . '">' . e($meta['label']) . '</span>';
}

function avatar_html(string $name, string $class = ''): string
{
    return '<span class="avatar ' . e($class) . '">' . e(initials($name)) . '</span>';
}

function unit_style(array $row): string
{
    $color = $row['unit_color'] ?? ($row['color'] ?? '#5eead4');
    return 'style="--unit:' . e((string) $color) . '"';
}

function announcement_card(array $a, string $variant = ''): string
{
    $color = $a['unit_color'] ?? '#5eead4';
    $unitIcon = unit_icon_name(['slug' => $a['unit_slug'] ?? '', 'icon' => $a['unit_icon'] ?? '']);
    $days = days_until($a['deadline'] ?? null);
    $isHero = $variant === 'hero';

    $deadlineLabel = '';
    $deadlineClass = '';
    if (!empty($a['deadline'])) {
        if ($days !== null && $days < 0) {
            $deadlineLabel = 'Closed ' . fmt_date($a['deadline']);
            $deadlineClass = 'is-closed';
        } elseif ($days === 0) {
            $deadlineLabel = 'Closes today';
            $deadlineClass = 'is-urgent';
        } elseif ($days <= 3) {
            $deadlineLabel = 'Closes in ' . $days . ' day' . ($days === 1 ? '' : 's');
            $deadlineClass = 'is-urgent';
        } elseif ($days <= 10) {
            $deadlineLabel = 'Closes in ' . $days . ' days';
            $deadlineClass = 'is-close';
        } else {
            $deadlineLabel = 'Deadline ' . fmt_date($a['deadline']);
        }
    } elseif (!empty($a['event_date'])) {
        $deadlineLabel = 'Event ' . fmt_date($a['event_date']);
    } elseif (!empty($a['publish_date'])) {
        $deadlineLabel = 'Posted ' . fmt_date($a['publish_date']);
    }

    $excerptText = trim((string) ($a['summary'] ?? '')) !== '' ? $a['summary'] : excerpt((string) ($a['content'] ?? ''), 180);

    ob_start(); ?>
    <article class="ann-card <?= $isHero ? 'is-hero' : ($variant === 'side' ? 'is-side' : '') ?>" style="--unit:<?= e((string) $color) ?>" data-reveal data-tilt data-tilt-max="4">
      <a class="ann-link" href="announcement_details.php?id=<?= (int) $a['id'] ?>">
        <div class="ann-cover">
          <div class="ann-cover-top">
            <span class="ann-cat"><?= e($a['category_name'] ?? 'Announcement') ?></span>
            <span class="ann-cover-date"><?= e(fmt_date($a['publish_date'] ?: $a['created_at'])) ?></span>
          </div>
          <span class="ann-glyph"><?= icon($unitIcon, '', $isHero ? 190 : 120) ?></span>
        </div>
        <div class="ann-body">
          <div class="between" style="gap:10px">
            <span class="ann-unit"><span class="dot"></span><?= e($a['unit_name'] ?? 'SAS') ?></span>
            <?= priority_badge((string) ($a['priority'] ?? 'normal')) ?>
          </div>
          <h3 class="ann-title"><?= e($a['title']) ?></h3>
          <p class="ann-excerpt"><?= e($excerptText) ?></p>
          <div class="ann-foot">
            <span class="ann-deadline <?= e($deadlineClass) ?>"><?= icon('clock', '', 13) ?><?= e($deadlineLabel) ?></span>
            <span class="ann-arrow"><?= icon('arrow-up-right', '', 15) ?></span>
          </div>
        </div>
      </a>
    </article>
    <?php
    return (string) ob_get_clean();
}

/**
 * Render the inline photo/audio/video block of an announcement, the way a
 * social post presents its media.
 */
function inline_media_html(array $media): string
{
    if (!$media) {
        return '';
    }

    $images   = [];
    $players  = [];
    foreach ($media as $item) {
        $src  = e((string) ($item['file_path'] ?? ''));
        $name = e((string) ($item['file_name'] ?? 'Media'));
        if ($src === '') {
            continue;
        }
        $kind = media_kind_of($item);

        if ($kind === 'image') {
            $images[] = '<a class="post-media-item" href="' . $src . '" target="_blank" rel="noopener">'
                      . '<img src="' . $src . '" alt="' . $name . '" loading="lazy"></a>';
        } elseif ($kind === 'audio') {
            $players[] = '<figure class="post-media-item is-audio">'
                       . '<span class="post-media-ico">' . icon('music', '', 18) . '</span>'
                       . '<div><audio controls preload="metadata" src="' . $src . '"></audio>'
                       . '<figcaption>' . $name . '</figcaption></div></figure>';
        } else {
            $players[] = '<figure class="post-media-item is-video">'
                       . '<video controls playsinline preload="metadata" src="' . $src . '"></video>'
                       . '<figcaption>' . $name . '</figcaption></figure>';
        }
    }

    if (!$images && !$players) {
        return '';
    }

    $out = '<div class="post-media">';
    if ($images) {
        $out .= '<div class="post-media-grid" data-count="' . count($images) . '">' . implode('', $images) . '</div>';
    }
    $out .= implode('', $players);
    return $out . '</div>';
}

function pagination_html(array $pager, string $class = 'pagination'): string
{
    if ($pager['pages'] <= 1) {
        return '';
    }
    $page = $pager['page'];
    $pages = $pager['pages'];
    $out = '<nav class="' . e($class) . '" aria-label="Pagination">';
    $out .= '<a class="page-btn ' . ($page <= 1 ? 'is-disabled' : '') . '" href="' . e(page_url(['page' => $page - 1])) . '" aria-label="Previous page">' . icon('arrow-left', '', 14) . '</a>';

    $window = [];
    for ($i = 1; $i <= $pages; $i++) {
        if ($i === 1 || $i === $pages || abs($i - $page) <= 1) {
            $window[] = $i;
        }
    }
    $prev = 0;
    foreach ($window as $i) {
        if ($prev && $i - $prev > 1) {
            $out .= '<span class="page-btn is-disabled">…</span>';
        }
        $out .= '<a class="page-btn ' . ($i === $page ? 'is-current' : '') . '" href="' . e(page_url(['page' => $i])) . '">' . $i . '</a>';
        $prev = $i;
    }

    $out .= '<a class="page-btn ' . ($page >= $pages ? 'is-disabled' : '') . '" href="' . e(page_url(['page' => $page + 1])) . '" aria-label="Next page">' . icon('arrow-right', '', 14) . '</a>';
    return $out . '</nav>';
}

/** Published announcements per unit — used by dashboard bars. */
function published_by_unit(): array
{
    return all(
        "SELECT u.unit_name, u.color, u.slug, COUNT(a.id) AS total
           FROM sas_units u
           LEFT JOIN announcements a ON a.unit_id = u.id AND a.status = 'published'
          WHERE u.status = 'active'
          GROUP BY u.id, u.unit_name, u.color, u.slug
          ORDER BY total DESC, u.sort_order"
    );
}

/** Monthly publication counts (last N months, oldest first). */
function monthly_publications(int $months = 8, ?int $unitId = null): array
{
    $start = date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
    $sql = "SELECT publish_date, published_at, created_at FROM announcements
             WHERE status IN ('published', 'archived') AND publish_date >= ?";
    $args = [$start];
    if ($unitId) {
        $sql .= ' AND unit_id = ?';
        $args[] = $unitId;
    }
    $rows = all($sql, $args);

    $buckets = [];
    $labels = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $key = date('Y-m', strtotime('-' . $i . ' months'));
        $buckets[$key] = 0;
        $labels[$key] = date('M', strtotime($key . '-01'));
    }
    foreach ($rows as $row) {
        $date = $row['publish_date'] ?: substr((string) ($row['published_at'] ?: $row['created_at']), 0, 10);
        $key = substr((string) $date, 0, 7);
        if (array_key_exists($key, $buckets)) {
            $buckets[$key]++;
        }
    }
    return ['labels' => array_values($labels), 'values' => array_values($buckets)];
}

/** Small activity series for KPI sparklines (last N days). */
function daily_activity(int $days = 12): array
{
    $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $rows = all(
        'SELECT created_at, status FROM announcements WHERE created_at >= ?',
        [$start . ' 00:00:00']
    );
    $buckets = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $buckets[date('Y-m-d', strtotime('-' . $i . ' days'))] = 0;
    }
    foreach ($rows as $row) {
        $key = substr((string) $row['created_at'], 0, 10);
        if (array_key_exists($key, $buckets)) {
            $buckets[$key]++;
        }
    }
    return array_values($buckets);
}

function donut_items(array $counts): array
{
    $total = array_sum($counts);
    $defs = [
        'published' => ['Published', 'var(--ok)'],
        'pending'   => ['Pending', 'var(--warn)'],
        'approved'  => ['Approved', 'var(--info)'],
        'draft'     => ['Draft', 'var(--text-3)'],
        'returned'  => ['Returned', 'var(--accent-3)'],
        'archived'  => ['Archived', 'var(--text-2)'],
        'rejected'  => ['Rejected', 'var(--danger)'],
    ];
    $items = [];
    foreach ($defs as $key => $def) {
        if (!empty($counts[$key])) {
            $items[] = ['label' => $def[0], 'value' => (int) $counts[$key], 'color' => $def[1]];
        }
    }
    return ['items' => $items, 'total' => $total];
}

/* =========================================================================
   Application navigation
   ========================================================================= */

function app_nav(): array
{
    $user = current_user();
    $role = $user['role'] ?? 'student';
    $pending = in_array($role, [ROLE_ADMIN, ROLE_APPROVER], true)
        ? (int) scalar("SELECT COUNT(*) FROM announcements WHERE status = 'pending'")
        : 0;

    $groups = [];

    if ($role === ROLE_ADMIN) {
        $groups[] = ['label' => 'Overview', 'items' => [
            ['Dashboard', 'dashboard.php', 'dashboard'],
        ]];
        $groups[] = ['label' => 'Announcements', 'items' => [
            ['All announcements', 'all_announcements.php', 'megaphone'],
            ['Pending approvals', 'pending_approvals.php', 'clock', 'count' => $pending, 'count_tone' => 'warn'],
            ['Published', 'published.php', 'send'],
            ['Scheduled', 'schedule.php', 'calendar'],
            ['Archived', 'archived.php', 'archive'],
        ]];
        $groups[] = ['label' => 'Authoring', 'items' => [
            ['Create announcement', 'create_announcement.php', 'plus'],
        ]];
        $groups[] = ['label' => 'Administration', 'items' => [
            ['User accounts', 'users.php', 'users'],
            ['SAS units', 'units.php', 'building'],
            ['Categories', 'categories.php', 'tags'],
        ]];
        $groups[] = ['label' => 'Insights', 'items' => [
            ['Reports', 'reports.php', 'chart'],
            ['Audit logs', 'audit_logs.php', 'shield'],
        ]];
    } elseif ($role === ROLE_APPROVER) {
        $groups[] = ['label' => 'Overview', 'items' => [
            ['Dashboard', 'dashboard.php', 'dashboard'],
        ]];
        $groups[] = ['label' => 'Review desk', 'items' => [
            ['Pending approvals', 'pending_approvals.php', 'clock', 'count' => $pending, 'count_tone' => 'warn'],
            ['Review history', 'all_announcements.php?view=history', 'clipboard', 'match' => 'all_announcements.php'],
            ['Published', 'published.php', 'send'],
            ['Scheduled', 'schedule.php', 'calendar'],
            ['Archived', 'archived.php', 'archive'],
        ]];
        $groups[] = ['label' => 'Insights', 'items' => [
            ['Reports', 'reports.php', 'chart'],
        ]];
    } else {
        $mine = (int) ($user['id'] ?? 0);
        $drafts = (int) scalar("SELECT COUNT(*) FROM announcements WHERE user_id = ? AND status = 'draft'", [$mine]);
        $returned = (int) scalar("SELECT COUNT(*) FROM announcements WHERE user_id = ? AND status = 'returned'", [$mine]);
        $groups[] = ['label' => 'Overview', 'items' => [
            ['Dashboard', 'dashboard.php', 'dashboard'],
        ]];
        $groups[] = ['label' => 'My content', 'items' => [
            ['Create announcement', 'create_announcement.php', 'plus'],
            ['My announcements', 'my_announcements.php', 'megaphone'],
            ['Drafts', 'my_announcements.php?status=draft', 'edit', 'count' => $drafts, 'match' => 'my_announcements.php?status=draft'],
            ['Returned', 'my_announcements.php?status=returned', 'refresh', 'count' => $returned, 'count_tone' => 'warn', 'match' => 'my_announcements.php?status=returned'],
            ['Published', 'my_announcements.php?status=published', 'send', 'match' => 'my_announcements.php?status=published'],
        ]];
    }

    $groups[] = ['label' => 'Account', 'items' => [
        ['Notifications', 'notifications.php', 'bell'],
        ['Settings', 'settings.php', 'settings'],
    ]];

    return $groups;
}

function nav_item_is_active(array $item): bool
{
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $href   = (string) ($item[1] ?? '');
    $target = (string) ($item['match'] ?? $href);
    $parts  = explode('?', $target, 2);
    if ($parts[0] !== $script) {
        return false;
    }
    if (!isset($parts[1])) {
        // Avoid highlighting the base link when a status filter is active.
        if (!empty($_GET['status']) && str_contains($href, 'my_announcements.php') && !str_contains($href, 'status=')) {
            return false;
        }
        return true;
    }
    parse_str($parts[1], $query);
    foreach ($query as $key => $value) {
        if ((string) ($_GET[$key] ?? '') !== (string) $value) {
            return false;
        }
    }
    return true;
}
