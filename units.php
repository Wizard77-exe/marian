<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_cap('manage_units');
$page_title = 'SAS units';
$page_crumb = 'Administration';

$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);
$editUnit = $editId ? one('SELECT * FROM sas_units WHERE id = ?', [$editId]) : null;

$iconChoices = ['file', 'graduation', 'compass', 'heart', 'book', 'megaphone', 'users', 'wallet', 'newspaper', 'trophy', 'palette', 'building'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $unit = one('SELECT * FROM sas_units WHERE id = ?', [$id]);
        if ($unit) {
            $next = $unit['status'] === 'active' ? 'inactive' : 'active';
            q('UPDATE sas_units SET status = ? WHERE id = ?', [$next, $id]);
            log_audit('update', 'unit', $id, ucfirst($next) . ' SAS unit “' . $unit['unit_name'] . '”.');
            flash('ok', 'Unit ' . $next . '.');
        }
        redirect('units.php');
    }

    if ($action === 'save') {
        $id       = (int) ($_POST['id'] ?? 0);
        $name     = trim((string) ($_POST['unit_name'] ?? ''));
        $slug     = trim((string) ($_POST['slug'] ?? ''));
        $desc     = trim((string) ($_POST['description'] ?? ''));
        $contact  = trim((string) ($_POST['contact_details'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));
        $hours    = trim((string) ($_POST['office_hours'] ?? ''));
        $services = trim((string) ($_POST['services'] ?? ''));
        $color    = trim((string) ($_POST['color'] ?? '#5eead4'));
        $icon     = (string) ($_POST['icon'] ?? 'building');
        $order    = (int) ($_POST['sort_order'] ?? 0);
        $status   = (string) ($_POST['status'] ?? 'active');

        if (mb_strlen($name) < 3) $errors['unit_name'] = 'Enter the unit name.';
        if ($slug === '') {
            $slug = slugify($name);
        }
        if (!preg_match('/^[a-z0-9-]+$/', $slug)) $errors['slug'] = 'Use lowercase letters, numbers and dashes.';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#5eead4';
        if (!in_array($icon, $iconChoices, true)) $icon = 'building';
        $dupe = one('SELECT id FROM sas_units WHERE slug = ? AND id <> ?', [$slug, $id]);
        if ($dupe) $errors['slug'] = 'That URL slug is already used.';

        if (!$errors) {
            $data = [
                'unit_name'       => $name,
                'slug'            => $slug,
                'description'     => $desc ?: null,
                'contact_details' => $contact ?: null,
                'location'        => $location ?: null,
                'office_hours'    => $hours ?: null,
                'services'        => $services ?: null,
                'color'           => $color,
                'icon'            => $icon,
                'sort_order'      => $order,
                'status'          => in_array($status, ['active', 'inactive'], true) ? $status : 'active',
            ];
            if ($id) {
                update_row('sas_units', $id, $data);
                log_audit('update', 'unit', $id, 'Updated SAS unit “' . $name . '”.');
                flash('ok', 'Unit updated.');
            } else {
                $data['created_at'] = date('Y-m-d H:i:s');
                $id = insert_row('sas_units', $data);
                log_audit('create', 'unit', $id, 'Created SAS unit “' . $name . '”.');
                flash('ok', 'SAS unit created.');
            }
            redirect('units.php');
        }
        $editUnit = array_merge($editUnit ?? ['id' => $id], [
            'unit_name' => $name, 'slug' => $slug, 'description' => $desc, 'contact_details' => $contact,
            'location' => $location, 'office_hours' => $hours, 'services' => $services,
            'color' => $color, 'icon' => $icon, 'sort_order' => $order, 'status' => $status,
        ]);
    }
}

$units = all('SELECT u.*, (SELECT COUNT(*) FROM announcements a WHERE a.unit_id = u.id) AS total,
                     (SELECT COUNT(*) FROM announcements a WHERE a.unit_id = u.id AND a.status = \'published\') AS live,
                     (SELECT COUNT(*) FROM users x WHERE x.unit_id = u.id) AS staff
              FROM sas_units u ORDER BY u.sort_order, u.unit_name');
$activeCount = count(array_filter($units, fn($u) => $u['status'] === 'active'));
$formValue = static fn(string $k, string $d = '') => (string) ($editUnit[$k] ?? $d);

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Organization</span>
    <h1 style="margin-top:10px">SAS units</h1>
    <p>Configure the offices that publish through the platform. Each unit has its own page, colour identity and staff.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn btn-primary" href="units.php"><?= icon('plus', '', 15) ?> New unit</a>
  </div>
</div>

<div class="report-summary">
  <div class="mini-stat"><b data-count="<?= count($units) ?>">0</b><span>Configured units</span></div>
  <div class="mini-stat"><b data-count="<?= $activeCount ?>">0</b><span>Active</span></div>
  <div class="mini-stat"><b data-count="<?= (int) scalar('SELECT COUNT(*) FROM users') ?>">0</b><span>Assigned staff</span></div>
  <div class="mini-stat"><b data-count="<?= (int) scalar("SELECT COUNT(*) FROM announcements WHERE status='published'") ?>">0</b><span>Live notices</span></div>
</div>

<div class="editor-layout">
  <div>
    <div class="admin-unit-grid" data-stagger>
      <?php foreach ($units as $unit): ?>
        <article class="admin-unit" style="--unit:<?= e($unit['color']) ?>" data-reveal>
          <div class="admin-unit-top">
            <span class="unit-ico"><?= icon(unit_icon_name($unit), '', 18) ?></span>
            <div style="min-width:0;flex:1">
              <h3><?= e($unit['unit_name']) ?></h3>
              <small>/<?= e($unit['slug']) ?></small>
            </div>
            <span class="status" data-tone="<?= $unit['status'] === 'active' ? 'ok' : 'muted' ?>"><?= e(ucfirst((string) $unit['status'])) ?></span>
          </div>
          <p><?= e($unit['description'] ?: 'No description yet.') ?></p>
          <div class="admin-unit-foot">
            <div class="admin-unit-stats">
              <span><b><?= (int) $unit['live'] ?></b> live</span>
              <span><b><?= (int) $unit['staff'] ?></b> staff</span>
            </div>
            <div class="row" style="gap:4px">
              <a class="row-action" href="unit_page.php?unit=<?= e($unit['slug']) ?>" title="Public page"><?= icon('external', '', 14) ?></a>
              <a class="row-action" href="units.php?edit=<?= (int) $unit['id'] ?>" title="Edit unit"><?= icon('edit', '', 14) ?></a>
              <form method="post" action="units.php" data-confirm="<?= $unit['status'] === 'active' ? 'Deactivate' : 'Reactivate' ?> <?= e($unit['unit_name']) ?>? Its public page will be hidden." data-confirm-title="Unit status" data-confirm-ok="Continue">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= (int) $unit['id'] ?>">
                <button class="row-action" type="submit" title="Toggle status"><?= icon($unit['status'] === 'active' ? 'lock' : 'check-circle', '', 14) ?></button>
              </form>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>

  <aside class="editor-side" style="position:sticky;top:92px">
    <div class="panel panel-pad">
      <div class="between" style="margin-bottom:16px">
        <div>
          <div class="panel-title"><?= $editUnit ? 'Edit unit' : 'Add a unit' ?></div>
          <div class="panel-sub">Identity, contacts and services.</div>
        </div>
        <?= $editUnit ? '<a class="icon-btn" href="units.php" aria-label="Cancel">' . icon('x', '', 15) . '</a>' : '' ?>
      </div>

      <form method="post" action="units.php" style="display:flex;flex-direction:column;gap:13px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editUnit['id'] ?? 0) ?>">

        <div class="field <?= isset($errors['unit_name']) ? 'has-error' : '' ?>">
          <label for="unit_name">Unit name</label>
          <input class="input" id="unit_name" name="unit_name" value="<?= e($formValue('unit_name')) ?>" required>
          <?php if (isset($errors['unit_name'])): ?><span class="field-error"><?= e($errors['unit_name']) ?></span><?php endif; ?>
        </div>
        <div class="field <?= isset($errors['slug']) ? 'has-error' : '' ?>">
          <label for="slug">URL slug</label>
          <input class="input" id="slug" name="slug" value="<?= e($formValue('slug')) ?>" placeholder="auto-generated from name">
          <?php if (isset($errors['slug'])): ?><span class="field-error"><?= e($errors['slug']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="description">Description</label>
          <textarea class="textarea" id="description" name="description" rows="3"><?= e($formValue('description')) ?></textarea>
        </div>
        <div class="form-grid">
          <div class="field">
            <label for="contact_details">Contact</label>
            <input class="input" id="contact_details" name="contact_details" value="<?= e($formValue('contact_details')) ?>" placeholder="unit@omsu.edu.ph">
          </div>
          <div class="field">
            <label for="office_hours">Office hours</label>
            <input class="input" id="office_hours" name="office_hours" value="<?= e($formValue('office_hours')) ?>" placeholder="Mon–Fri · 8:00 AM – 5:00 PM">
          </div>
          <div class="field span-2">
            <label for="location">Location</label>
            <input class="input" id="location" name="location" value="<?= e($formValue('location')) ?>" placeholder="Building, room">
          </div>
        </div>
        <div class="field">
          <label for="services">Services <span class="dim" style="text-transform:none;letter-spacing:0">— one per line</span></label>
          <textarea class="textarea" id="services" name="services" rows="4"><?= e($formValue('services')) ?></textarea>
        </div>
        <div class="form-grid">
          <div class="field">
            <label for="color">Accent colour</label>
            <input class="input" type="color" id="color" name="color" value="<?= e($formValue('color', '#5eead4')) ?>" style="height:44px;padding:6px">
          </div>
          <div class="field">
            <label for="icon">Icon</label>
            <select class="select" id="icon" name="icon">
              <?php foreach ($iconChoices as $ic): ?>
                <option value="<?= $ic ?>" <?= $formValue('icon', 'building') === $ic ? 'selected' : '' ?>><?= ucfirst($ic) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="sort_order">Order</label>
            <input class="input" type="number" id="sort_order" name="sort_order" value="<?= e($formValue('sort_order', '0')) ?>">
          </div>
          <div class="field">
            <label for="status">Status</label>
            <select class="select" id="status" name="status">
              <option value="active" <?= $formValue('status', 'active') === 'active' ? 'selected' : '' ?>>Active</option>
              <option value="inactive" <?= $formValue('status', 'active') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
          </div>
        </div>
        <button class="btn btn-primary" type="submit" data-lock-button><?= icon($editUnit ? 'check' : 'plus', '', 15) ?> <?= $editUnit ? 'Save unit' : 'Create unit' ?></button>
      </form>
    </div>
  </aside>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
