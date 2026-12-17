<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

sync_announcements();

$id = (int) ($_GET['id'] ?? 0);
$ann = $id ? announcement_find($id) : null;
$staff = is_logged_in() && can('view_admin');

if (!$ann || ($ann['status'] !== 'published' && !$staff)) {
    http_response_code(404);
    $page_title = 'Announcement not found';
    include __DIR__ . '/includes/public_header.php';
    echo '<div class="wrap" style="padding:80px 0">' . render_empty_state('inbox', 'This notice is not available',
        'It may have been archived, returned for revision, or never published. Browse the current announcements instead.', 'announcements.php', 'Back to announcements') . '</div>';
    include __DIR__ . '/includes/public_footer.php';
    exit;
}

$page_title = $ann['title'];
$page_desc  = excerpt($ann['summary'] ?: $ann['content'], 180);
$ambient    = 'calm';

if (!$staff) {
    q('UPDATE announcements SET views = views + 1 WHERE id = ?', [$id]);
    $ann['views'] = (int) $ann['views'] + 1;
}

$attachments = announcement_attachments($id);
$media       = announcement_media($id);
$events      = announcement_events($id);
$related     = announcement_search(['public' => true, 'unit_slug' => $ann['unit_slug'], 'limit' => 4, 'sort' => 'latest'])['rows'];
$related     = array_values(array_filter($related, fn($r) => (int) $r['id'] !== $id));
$related     = array_slice($related, 0, 3);

$days = days_until($ann['deadline'] ?? null);
$unit = ['slug' => $ann['unit_slug'], 'icon' => $ann['unit_icon'], 'color' => $ann['unit_color']];

include __DIR__ . '/includes/public_header.php';
?>

<div class="wrap">
  <div class="page-hero" style="padding-bottom:26px">
    <div class="crumbs">
      <a href="index.php">Home</a><span class="sep">/</span>
      <a href="announcements.php">Announcements</a><span class="sep">/</span>
      <a href="unit_page.php?unit=<?= e($ann['unit_slug']) ?>"><?= e($ann['unit_name']) ?></a>
    </div>
  </div>

  <div class="detail-layout">
    <article>
      <div class="article-hero" style="--unit:<?= e($ann['unit_color'] ?: '#5eead4') ?>">
        <span class="ann-glyph"><?= icon(unit_icon_name($unit), '', 300) ?></span>
        <div class="article-hero-inner">
          <div class="row" style="gap:10px;flex-wrap:wrap">
            <span class="chip chip-accent"><?= e($ann['category_name'] ?? 'Announcement') ?></span>
            <?= priority_badge((string) $ann['priority']) ?>
            <?php if ($ann['status'] !== 'published'): ?><?= status_badge((string) $ann['status']) ?><?php endif; ?>
          </div>
          <h1 data-reveal><?= e($ann['title']) ?></h1>
          <div class="article-meta-row">
            <span><span class="dot" style="width:6px;height:6px;border-radius:50%;background:<?= e($ann['unit_color'] ?: '#5eead4') ?>;box-shadow:0 0 8px <?= e($ann['unit_color'] ?: '#5eead4') ?>"></span><?= e($ann['unit_name']) ?></span>
            <span><?= icon('calendar', '', 13) ?>Posted <?= e(fmt_date($ann['publish_date'] ?: $ann['created_at'], true)) ?></span>
            <span><?= icon('eye', '', 13) ?><?= (int) $ann['views'] ?> reads</span>
            <?php if ($ann['author_name']): ?><span><?= icon('user', '', 13) ?><?= e($ann['author_name']) ?></span><?php endif; ?>
          </div>
        </div>
      </div>

      <div class="article-body">
        <?php if (!empty($ann['summary'])): ?>
          <p style="font-family:var(--font-display);font-size:clamp(17px,2vw,21px);line-height:1.55;letter-spacing:-.02em;color:var(--text);margin-bottom:28px">
            <?= e($ann['summary']) ?>
          </p>
        <?php endif; ?>

        <div class="prose">
          <?= nl2p($ann['content']) ?>
        </div>

        <?= inline_media_html($media) ?>

        <?php if ($events): ?>
          <div class="panel panel-pad" style="margin-top:26px">
            <h3 style="font-size:14px;margin-bottom:14px;display:flex;align-items:center;gap:8px"><?= icon('calendar', '', 16) ?> Related schedule</h3>
            <?php foreach ($events as $ev): ?>
              <div class="detail-item" style="margin-bottom:10px">
                <?= icon('clock', '', 15) ?>
                <div>
                  <b><?= e(fmt_date($ev['start_date'], true)) ?><?= $ev['end_date'] ? ' – ' . e(fmt_date($ev['end_date'], true)) : '' ?><?= $ev['start_time'] ? ' · ' . e($ev['start_time']) : '' ?><?= $ev['end_time'] ? '–' . e($ev['end_time']) : '' ?></b>
                  <?= e($ev['title']) ?><?= $ev['location'] ? ' · ' . e($ev['location']) : '' ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($attachments): ?>
          <div class="panel panel-pad" style="margin-top:20px">
            <h3 style="font-size:14px;margin-bottom:14px;display:flex;align-items:center;gap:8px"><?= icon('paperclip', '', 16) ?> Attachments</h3>
            <div class="attach-list">
              <?php foreach ($attachments as $att): ?>
                <a class="attach-item" href="download.php?id=<?= (int) $att['id'] ?>">
                  <span class="attach-ico"><?= icon(attachment_icon($att), '', 15) ?></span>
                  <span style="flex:1;min-width:0">
                    <b><?= e($att['file_name']) ?></b>
                    <small><?= e(strtoupper(pathinfo($att['file_name'], PATHINFO_EXTENSION))) ?> · <?= e(human_size((int) $att['file_size'])) ?></small>
                  </span>
                  <?= icon('download', '', 16) ?>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="article-actions">
          <a class="btn btn-soft" href="announcements.php"><?= icon('arrow-left', '', 15) ?> All announcements</a>
          <a class="btn" href="unit_page.php?unit=<?= e($ann['unit_slug']) ?>"><?= icon('building', '', 15) ?> Visit <?= e($ann['unit_name']) ?></a>
          <?php if ($staff): ?>
            <a class="btn btn-primary" href="review_announcement.php?id=<?= (int) $ann['id'] ?>"><?= icon('clipboard', '', 15) ?> Open in workspace</a>
          <?php endif; ?>
        </div>
      </div>
    </article>

    <aside>
      <div class="side-card">
        <div class="unit-mini" style="--unit:<?= e($ann['unit_color'] ?: '#5eead4') ?>">
          <span class="unit-ico" style="width:38px;height:38px;border-radius:11px;display:grid;place-items:center;color:var(--unit);background:color-mix(in srgb, var(--unit) 12%, transparent);border:1px solid color-mix(in srgb, var(--unit) 28%, transparent)">
            <?= icon(unit_icon_name($unit), '', 18) ?>
          </span>
          <div>
            <b><?= e($ann['unit_name']) ?></b>
            <small>Publishing unit</small>
          </div>
        </div>
        <div class="detail-list">
          <?php if ($ann['unit_location']): ?>
            <div class="detail-item"><?= icon('pin', '', 15) ?><div><b>Office</b><?= e($ann['unit_location']) ?></div></div>
          <?php endif; ?>
          <?php if ($ann['unit_contact_details'] ?? $ann['contact_details'] ?? null): ?>
            <div class="detail-item"><?= icon('mail', '', 15) ?><div><b>Contact</b><?= e($ann['unit_contact_details'] ?? $ann['contact_details']) ?></div></div>
          <?php endif; ?>
          <?php if ($ann['office_hours']): ?>
            <div class="detail-item"><?= icon('clock', '', 15) ?><div><b>Office hours</b><?= e($ann['office_hours']) ?></div></div>
          <?php endif; ?>
          <a class="btn btn-sm" href="unit_page.php?unit=<?= e($ann['unit_slug']) ?>" style="margin-top:6px">Unit information <?= icon('arrow-right', '', 13) ?></a>
        </div>
      </div>

      <div class="side-card">
        <h4>Key dates</h4>
        <div class="detail-list">
          <div class="detail-item"><?= icon('send', '', 15) ?><div><b>Published</b><?= e(fmt_date($ann['publish_date'] ?: $ann['created_at'], true)) ?></div></div>
          <?php if ($ann['deadline']): ?>
            <div class="detail-item"><?= icon('clock', '', 15) ?><div><b>Deadline</b><?= e(fmt_date($ann['deadline'], true)) ?><?php if ($days !== null && $days >= 0): ?> · <?= $days ?> day<?= $days === 1 ? '' : 's' ?> left<?php endif; ?></div></div>
          <?php endif; ?>
          <?php if ($ann['event_date']): ?>
            <div class="detail-item"><?= icon('calendar', '', 15) ?><div><b>Event date</b><?= e(fmt_date($ann['event_date'], true)) ?></div></div>
          <?php endif; ?>
          <?php if ($ann['location']): ?>
            <div class="detail-item"><?= icon('pin', '', 15) ?><div><b>Venue</b><?= e($ann['location']) ?></div></div>
          <?php endif; ?>
          <?php if ($ann['expiry_date']): ?>
            <div class="detail-item"><?= icon('archive', '', 15) ?><div><b>Visible until</b><?= e(fmt_date($ann['expiry_date'], true)) ?></div></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="side-card" style="background:linear-gradient(150deg, rgba(var(--accent-rgb),.08), transparent); border-color:rgba(var(--accent-rgb),.2)">
        <h4>Official source</h4>
        <p style="font-size:12px;line-height:1.6">This notice was published through the SAS CMS review workflow by <strong><?= e($ann['author_name'] ?: $ann['unit_name']) ?></strong>. For clarifications, contact the unit directly.</p>
      </div>
    </aside>
  </div>

  <?php if ($related): ?>
    <section style="padding:10px 0 60px">
      <div class="section-title">
        <h2>More from <?= e($ann['unit_name']) ?></h2>
        <a class="section-link" href="unit_page.php?unit=<?= e($ann['unit_slug']) ?>">Unit page <?= icon('arrow-right', '', 14) ?></a>
      </div>
      <div class="ann-grid">
        <?php foreach ($related as $row): ?><?= announcement_card($row) ?><?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/public_footer.php'; ?>
