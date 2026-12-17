<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Shared announcement editor: input collection, validation, rendering and
 * calendar-event synchronisation.
 */

function read_announcement_form(array $user, ?array $existing = null): array
{
    $errors = [];

    $title   = trim((string) ($_POST['title'] ?? ''));
    $summary = trim((string) ($_POST['summary'] ?? ''));
    $content = trim((string) ($_POST['content'] ?? ''));
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $unitId     = (int) ($_POST['unit_id'] ?? 0);
    $priority   = (string) ($_POST['priority'] ?? 'normal');
    $eventDate  = trim((string) ($_POST['event_date'] ?? ''));
    $deadline   = trim((string) ($_POST['deadline'] ?? ''));
    $location   = trim((string) ($_POST['location'] ?? ''));
    $publishDate= trim((string) ($_POST['publish_date'] ?? ''));
    $expiryDate = trim((string) ($_POST['expiry_date'] ?? ''));
    $startTime  = trim((string) ($_POST['start_time'] ?? ''));
    $endTime    = trim((string) ($_POST['end_time'] ?? ''));
    $featured   = !empty($_POST['is_featured']) ? 1 : 0;

    if ($user['role'] !== ROLE_ADMIN) {
        $unitId = (int) $user['unit_id'];
    }

    if (mb_strlen($title) < 6) {
        $errors['title'] = 'Give the announcement a clear title (at least 6 characters).';
    } elseif (mb_strlen($title) > 220) {
        $errors['title'] = 'Titles are limited to 220 characters.';
    }

    if (mb_strlen($content) < 30) {
        $errors['content'] = 'Add the full announcement details (at least 30 characters).';
    }

    if ($summary !== '' && mb_strlen($summary) > 255) {
        $errors['summary'] = 'Keep the summary under 255 characters.';
    }

    if (!$categoryId || !one('SELECT id FROM announcement_categories WHERE id = ? AND is_active = 1', [$categoryId])) {
        $errors['category_id'] = 'Select a category.';
    }

    if (!$unitId || !one('SELECT id FROM sas_units WHERE id = ?', [$unitId])) {
        $errors['unit_id'] = 'Select the publishing SAS unit.';
    }

    if (!in_array($priority, ['normal', 'important', 'urgent'], true)) {
        $priority = 'normal';
    }

    foreach (['event_date' => $eventDate, 'deadline' => $deadline, 'publish_date' => $publishDate, 'expiry_date' => $expiryDate] as $label => $value) {
        if ($value !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $errors[$label] = 'Use a valid date.';
        }
    }

    if ($deadline !== '' && $eventDate !== '' && $deadline > $eventDate) {
        $errors['deadline'] = 'The deadline should not fall after the event date.';
    }

    if ($publishDate === '') {
        $publishDate = date('Y-m-d');
    }

    if ($expiryDate !== '' && $expiryDate < $publishDate) {
        $errors['expiry_date'] = 'The expiration date cannot be before the publication date.';
    }

    if ($startTime !== '' && !preg_match('/^\d{2}:\d{2}$/', $startTime)) {
        $errors['start_time'] = 'Use a valid time.';
    }
    if ($endTime !== '' && !preg_match('/^\d{2}:\d{2}$/', $endTime)) {
        $errors['end_time'] = 'Use a valid time.';
    }

    return [[
        'title'        => $title,
        'summary'      => $summary,
        'content'      => $content,
        'category_id'  => $categoryId,
        'unit_id'      => $unitId,
        'priority'     => $priority,
        'event_date'   => $eventDate ?: null,
        'deadline'     => $deadline ?: null,
        'location'     => $location ?: null,
        'publish_date' => $publishDate,
        'expiry_date'  => $expiryDate ?: null,
        'is_featured'  => $featured,
        'start_time'   => $startTime ?: null,
        'end_time'     => $endTime ?: null,
    ], $errors];
}

function save_announcement_event(int $announcementId, array $fields): void
{
    q('DELETE FROM events WHERE announcement_id = ?', [$announcementId]);
    if (empty($fields['event_date'])) {
        return;
    }
    insert_row('events', [
        'announcement_id' => $announcementId,
        'title'           => $fields['title'],
        'start_date'      => $fields['event_date'],
        'end_date'        => null,
        'start_time'      => $fields['start_time'] ?? null,
        'end_time'        => $fields['end_time'] ?? null,
        'location'        => $fields['location'] ?? null,
        'created_at'      => date('Y-m-d H:i:s'),
    ]);
}

function announcement_form_fields(array $v, array $units, array $categories, array $user): string
{
    $isAdmin = $user['role'] === ROLE_ADMIN;
    $err = static fn(string $key): string => isset($GLOBALS['form_errors'][$key])
        ? '<span class="field-error">' . icon('alert', '', 13) . e($GLOBALS['form_errors'][$key]) . '</span>' : '';

    ob_start(); ?>
    <div class="form-card">
      <div class="form-card-head">
        <div>
          <h2>Announcement content</h2>
          <p>Write it the way students will read it. The unit is assigned from your account.</p>
        </div>
        <?= priority_badge((string) ($v['priority'] ?? 'normal')) ?>
      </div>
      <div class="form-card-body">
        <div class="field <?= isset($GLOBALS['form_errors']['title']) ? 'has-error' : '' ?>">
          <label for="title">Title <span class="req">*</span></label>
          <input class="input" id="title" name="title" maxlength="220" value="<?= e($v['title'] ?? '') ?>" placeholder="e.g. Scholarship applications for the second semester are now open" required>
          <?= $err('title') ?>
        </div>

        <div class="field">
          <label for="summary">Short summary <span class="dim" style="text-transform:none;letter-spacing:0">— optional, shown on cards</span></label>
          <input class="input" id="summary" name="summary" maxlength="255" value="<?= e($v['summary'] ?? '') ?>" placeholder="One sentence that tells students why this matters.">
          <?= $err('summary') ?>
        </div>

        <div class="form-grid">
          <div class="field <?= isset($GLOBALS['form_errors']['category_id']) ? 'has-error' : '' ?>">
            <label for="category_id">Category <span class="req">*</span></label>
            <select class="select" id="category_id" name="category_id" required>
              <option value="">Select a category</option>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= (int) $cat['id'] ?>" <?= (int) ($v['category_id'] ?? 0) === (int) $cat['id'] ? 'selected' : '' ?>><?= e($cat['category_name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?= $err('category_id') ?>
          </div>
          <div class="field">
            <label for="priority">Priority</label>
            <select class="select" id="priority" name="priority">
              <?php foreach (['normal' => 'Normal', 'important' => 'Important', 'urgent' => 'Urgent'] as $key => $label): ?>
                <option value="<?= $key ?>" <?= ($v['priority'] ?? 'normal') === $key ? 'selected' : '' ?>><?= $label ?></option>
              <?php endforeach; ?>
            </select>
            <span class="field-hint">Urgent notices get a highlighted treatment on the portal.</span>
          </div>
          <?php if ($isAdmin): ?>
            <div class="field span-2">
              <label for="unit_id">Publishing unit <span class="req">*</span></label>
              <select class="select" id="unit_id" name="unit_id" required>
                <option value="">Select a SAS unit</option>
                <?php foreach ($units as $unit): ?>
                  <option value="<?= (int) $unit['id'] ?>" <?= (int) ($v['unit_id'] ?? 0) === (int) $unit['id'] ? 'selected' : '' ?>><?= e($unit['unit_name']) ?></option>
                <?php endforeach; ?>
              </select>
              <?= $err('unit_id') ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="form-section-label">Full details</div>

        <div class="field <?= isset($GLOBALS['form_errors']['content']) ? 'has-error' : '' ?>">
          <label for="content">Announcement body <span class="req">*</span></label>
          <textarea class="textarea" id="content" name="content" rows="12" placeholder="Write the complete announcement. Include instructions, requirements, and who to contact." required><?= e($v['content'] ?? '') ?></textarea>
          <span class="field-hint"><?= icon('info', '', 12) ?> Blank lines become separate paragraphs on the portal.</span>
          <?= $err('content') ?>
        </div>

        <div class="form-section-label">Schedule &amp; location</div>

        <div class="form-grid">
          <div class="field <?= isset($GLOBALS['form_errors']['event_date']) ? 'has-error' : '' ?>">
            <label for="event_date">Event date</label>
            <input class="input" type="date" id="event_date" name="event_date" value="<?= e($v['event_date'] ?? '') ?>">
            <span class="field-hint">Creates a matching entry in the campus calendar.</span>
            <?= $err('event_date') ?>
          </div>
          <div class="field <?= isset($GLOBALS['form_errors']['deadline']) ? 'has-error' : '' ?>">
            <label for="deadline">Submission deadline</label>
            <input class="input" type="date" id="deadline" name="deadline" value="<?= e($v['deadline'] ?? '') ?>">
            <?= $err('deadline') ?>
          </div>
          <div class="field">
            <label for="start_time">Start time</label>
            <input class="input" type="time" id="start_time" name="start_time" value="<?= e($v['start_time'] ?? '') ?>">
          </div>
          <div class="field">
            <label for="end_time">End time</label>
            <input class="input" type="time" id="end_time" name="end_time" value="<?= e($v['end_time'] ?? '') ?>">
          </div>
          <div class="field span-2">
            <label for="location">Venue or office location</label>
            <input class="input" id="location" name="location" value="<?= e($v['location'] ?? '') ?>" placeholder="e.g. Scholarship Unit, SAS Annex">
          </div>
        </div>

        <div class="form-section-label">Publication window</div>

        <div class="form-grid">
          <div class="field <?= isset($GLOBALS['form_errors']['publish_date']) ? 'has-error' : '' ?>">
            <label for="publish_date">Publish date</label>
            <input class="input" type="date" id="publish_date" name="publish_date" value="<?= e($v['publish_date'] ?? date('Y-m-d')) ?>">
            <span class="field-hint">Approved notices go live on this date automatically.</span>
            <?= $err('publish_date') ?>
          </div>
          <div class="field <?= isset($GLOBALS['form_errors']['expiry_date']) ? 'has-error' : '' ?>">
            <label for="expiry_date">Expiration date</label>
            <input class="input" type="date" id="expiry_date" name="expiry_date" value="<?= e($v['expiry_date'] ?? '') ?>">
            <span class="field-hint">After this date the notice moves to the archive.</span>
            <?= $err('expiry_date') ?>
          </div>
        </div>

        <?php if ($isAdmin): ?>
          <label class="checkline">
            <input type="checkbox" name="is_featured" value="1" <?= !empty($v['is_featured']) ? 'checked' : '' ?>>
            <span>Feature this announcement on the public landing page.</span>
          </label>
        <?php endif; ?>

        <div class="form-section-label">Attachment</div>

        <div class="file-drop">
          <?= icon('upload', '', 22) ?>
          <b>Drop a poster, form or memorandum</b>
          <small>PDF, JPG, PNG, WEBP, DOC or XLSX · up to 5 MB · <span data-file-name="attachment">No file selected</span></small>
          <input type="file" name="attachment" data-file="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.doc,.docx,.xls,.xlsx">
        </div>

        <?php if (!empty($v['attachments'])): ?>
          <div class="file-chosen">
            <?php foreach ($v['attachments'] as $att): ?>
              <span class="file-pill">
                <?= icon(attachment_icon($att), '', 12) ?>
                <?= e($att['file_name']) ?>
                <a href="edit_announcement.php?id=<?= (int) ($v['id'] ?? 0) ?>&remove_attachment=<?= (int) $att['id'] ?>&_token=<?= e(csrf_token()) ?>"
                   data-confirm="Remove this attachment? The file will be deleted from the server."
                   data-confirm-ok="Remove" aria-label="Remove attachment"
                   onclick="return confirm('Remove this attachment?');"><?= icon('x', '', 12) ?></a>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="form-section-label">Inline media</div>
        <p style="font-size:11.5px;line-height:1.6;color:var(--text-3);margin:-6px 0 12px">
          Photos, audio or video that appear inside the post itself, like a social feed. Supporting documents still belong in the attachment above.
        </p>

        <div class="file-drop">
          <?= icon('video', '', 22) ?>
          <b>Add photos, audio or a video</b>
          <small>JPG, PNG, WEBP, GIF · MP3, M4A, WAV, OGG · MP4, WEBM, MOV · up to 25 MB each · <span data-file-name="media">No files selected</span></small>
          <input type="file" name="media[]" data-file="media" multiple
                 accept="image/jpeg,image/png,image/webp,image/gif,audio/mpeg,audio/mp4,audio/wav,audio/ogg,video/mp4,video/webm,video/ogg,video/quicktime">
        </div>

        <?php if (!empty($v['media'])): ?>
          <div class="file-chosen">
            <?php foreach ($v['media'] as $m): ?>
              <span class="file-pill">
                <?= icon(media_icon_name($m), '', 12) ?>
                <?= e($m['file_name']) ?>
                <a href="edit_announcement.php?id=<?= (int) ($v['id'] ?? 0) ?>&remove_media=<?= (int) $m['id'] ?>&_token=<?= e(csrf_token()) ?>"
                   data-confirm="Remove this media from the post? The file will be deleted from the server."
                   data-confirm-ok="Remove" aria-label="Remove media"
                   onclick="return confirm('Remove this media from the post?');"><?= icon('x', '', 12) ?></a>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

function announcement_status_flow(string $status): string
{
    $steps = [
        'draft'     => ['Draft', 'draft'],
        'pending'   => ['Pending review', 'pending'],
        'approved'  => ['Approved', 'approved'],
        'published' => ['Published', 'published'],
    ];
    $order = array_keys($steps);
    $current = array_search($status, $order, true);
    if ($current === false) {
        $current = $status === 'archived' ? 3 : 0;
    }

    ob_start(); ?>
    <div class="flow-steps">
      <?php foreach ($steps as $key => $step):
          $index = array_search($key, $order, true);
          $class = $index < $current ? 'is-done' : ($index === $current ? 'is-current' : '');
          $iconName = $index < $current ? 'check' : (string) ($index + 1);
      ?>
        <div class="flow-step <?= $class ?>">
          <span class="flow-dot"><?= $index < $current ? icon('check', '', 11) : $iconName ?></span>
          <span><?= e($step[0]) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}
