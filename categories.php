<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/components.php';

require_cap('manage_categories');
$page_title = 'Announcement categories';
$page_crumb = 'Administration';

$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);
$editCat = $editId ? one('SELECT * FROM announcement_categories WHERE id = ?', [$editId]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $cat = one('SELECT * FROM announcement_categories WHERE id = ?', [$id]);
        if ($cat) {
            q('UPDATE announcement_categories SET is_active = ? WHERE id = ?', [(int) $cat['is_active'] === 1 ? 0 : 1, $id]);
            log_audit('update', 'category', $id, 'Toggled category “' . $cat['category_name'] . '”.');
            flash('ok', 'Category updated.');
        }
        redirect('categories.php');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $cat = one('SELECT * FROM announcement_categories WHERE id = ?', [$id]);
        $used = (int) scalar('SELECT COUNT(*) FROM announcements WHERE category_id = ?', [$id]);
        if ($cat && $used === 0) {
            q('DELETE FROM announcement_categories WHERE id = ?', [$id]);
            log_audit('delete', 'category', $id, 'Deleted category “' . $cat['category_name'] . '”.');
            flash('ok', 'Category deleted.');
        } else {
            flash('error', 'That category is still used by ' . $used . ' announcement(s). Deactivate it instead.');
        }
        redirect('categories.php');
    }

    if ($action === 'save') {
        $id     = (int) ($_POST['id'] ?? 0);
        $name   = trim((string) ($_POST['category_name'] ?? ''));
        $slug   = trim((string) ($_POST['slug'] ?? ''));
        $desc   = trim((string) ($_POST['description'] ?? ''));
        $color  = trim((string) ($_POST['color'] ?? '#8b5cf6'));
        $icon   = trim((string) ($_POST['icon'] ?? 'tags'));
        $active = !empty($_POST['is_active']) ? 1 : 0;

        if (mb_strlen($name) < 3) $errors['category_name'] = 'Enter a category name.';
        if ($slug === '') $slug = slugify($name);
        if (!preg_match('/^[a-z0-9-]+$/', $slug)) $errors['slug'] = 'Use lowercase letters, numbers and dashes.';
        $dupe = one('SELECT id FROM announcement_categories WHERE slug = ? AND id <> ?', [$slug, $id]);
        if ($dupe) $errors['slug'] = 'That slug is already used.';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#8b5cf6';
        if ($icon === '') $icon = 'tags';

        if (!$errors) {
            $data = [
                'category_name' => $name,
                'slug'          => $slug,
                'description'   => $desc ?: null,
                'color'         => $color,
                'icon'          => $icon,
                'is_active'     => $active,
            ];
            if ($id) {
                update_row('announcement_categories', $id, $data);
                log_audit('update', 'category', $id, 'Updated category “' . $name . '”.');
                flash('ok', 'Category updated.');
            } else {
                $data['created_at'] = date('Y-m-d H:i:s');
                insert_row('announcement_categories', $data);
                log_audit('create', 'category', null, 'Created category “' . $name . '”.');
                flash('ok', 'Category created.');
            }
            redirect('categories.php');
        }
        $editCat = array_merge($editCat ?? ['id' => $id], ['category_name' => $name, 'slug' => $slug, 'description' => $desc, 'color' => $color, 'is_active' => $active]);
    }
}

$categories = all('SELECT c.*, (SELECT COUNT(*) FROM announcements a WHERE a.category_id = c.id) AS total,
                          (SELECT COUNT(*) FROM announcements a WHERE a.category_id = c.id AND a.status = \'published\') AS live
                   FROM announcement_categories c ORDER BY c.category_name');
$formValue = static fn(string $k, string $d = '') => (string) ($editCat[$k] ?? $d);
$icons = ['tags', 'clock', 'sparkles', 'alert', 'shield', 'calendar', 'heart', 'star', 'megaphone', 'file'];

include __DIR__ . '/includes/app_header.php';
?>

<div class="page-head">
  <div>
    <span class="eyebrow">Taxonomy</span>
    <h1 style="margin-top:10px">Announcement categories</h1>
    <p>Categories give announcements a visual and conceptual identity across the portal, filters and reports.</p>
  </div>
  <div class="page-head-actions">
    <a class="btn btn-primary" href="categories.php"><?= icon('plus', '', 15) ?> New category</a>
  </div>
</div>

<div class="editor-layout">
  <div class="table-card" data-reveal>
    <div class="table-toolbar">
      <h3><?= count($categories) ?> categories</h3>
      <span class="mono" style="font-size:9px;letter-spacing:.12em;text-transform:uppercase;color:var(--text-3)">Inactive categories are hidden from new announcements</span>
    </div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>Category</th><th>Slug</th><th>Announcements</th><th>Status</th><th style="text-align:right">Actions</th></tr></thead>
        <tbody>
          <?php foreach ($categories as $cat): ?>
            <tr>
              <td>
                <div class="row" style="gap:10px">
                  <span class="unit-ico" style="width:32px;height:32px;border-radius:9px;--unit:<?= e($cat['color']) ?>;color:var(--unit);background:color-mix(in srgb, var(--unit) 12%, transparent);border:1px solid color-mix(in srgb, var(--unit) 25%, transparent)"><?= icon($cat['icon'] ?: 'tags', '', 15) ?></span>
                  <div class="cell-title" style="min-width:0">
                    <b><?= e($cat['category_name']) ?></b>
                    <small><?= e($cat['description'] ?: '—') ?></small>
                  </div>
                </div>
              </td>
              <td><span class="mono" style="font-size:10px;color:var(--text-3)">/<?= e($cat['slug']) ?></span></td>
              <td><span style="font-size:11.5px"><?= (int) $cat['live'] ?> live · <?= (int) $cat['total'] ?> total</span></td>
              <td><span class="status" data-tone="<?= (int) $cat['is_active'] === 1 ? 'ok' : 'muted' ?>"><?= (int) $cat['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
              <td>
                <div class="row-actions" style="opacity:1">
                  <a class="row-action" href="categories.php?edit=<?= (int) $cat['id'] ?>" title="Edit"><?= icon('edit', '', 15) ?></a>
                  <form method="post" action="categories.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                    <button class="row-action" type="submit" title="Toggle active"><?= icon((int) $cat['is_active'] === 1 ? 'lock' : 'check-circle', '', 15) ?></button>
                  </form>
                  <?php if ((int) $cat['total'] === 0): ?>
                    <form method="post" action="categories.php" data-confirm="Delete the category “<?= e($cat['category_name']) ?>”?" data-confirm-title="Delete category" data-confirm-ok="Delete">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                      <button class="row-action is-danger" type="submit" title="Delete"><?= icon('trash', '', 15) ?></button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <aside class="editor-side" style="position:sticky;top:92px">
    <div class="panel panel-pad">
      <div class="between" style="margin-bottom:16px">
        <div class="panel-title"><?= $editCat ? 'Edit category' : 'New category' ?></div>
        <?= $editCat ? '<a class="icon-btn" href="categories.php" aria-label="Cancel">' . icon('x', '', 15) . '</a>' : '' ?>
      </div>
      <form method="post" action="categories.php" style="display:flex;flex-direction:column;gap:13px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) ($editCat['id'] ?? 0) ?>">
        <div class="field <?= isset($errors['category_name']) ? 'has-error' : '' ?>">
          <label for="category_name">Name</label>
          <input class="input" id="category_name" name="category_name" value="<?= e($formValue('category_name')) ?>" required>
        </div>
        <div class="field <?= isset($errors['slug']) ? 'has-error' : '' ?>">
          <label for="slug">Slug</label>
          <input class="input" id="slug" name="slug" value="<?= e($formValue('slug')) ?>" placeholder="auto-generated">
        </div>
        <div class="field">
          <label for="description">Description</label>
          <input class="input" id="description" name="description" value="<?= e($formValue('description')) ?>">
        </div>
        <div class="form-grid">
          <div class="field">
            <label for="color">Colour</label>
            <input class="input" type="color" id="color" name="color" value="<?= e($formValue('color', '#8b5cf6')) ?>" style="height:44px;padding:6px">
          </div>
          <div class="field">
            <label for="icon">Icon</label>
            <select class="select" id="icon" name="icon">
              <?php foreach ($icons as $ic): ?><option value="<?= $ic ?>" <?= $formValue('icon', 'tags') === $ic ? 'selected' : '' ?>><?= ucfirst($ic) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <label class="checkline"><input type="checkbox" name="is_active" value="1" <?= (int) $formValue('is_active', '1') === 1 ? 'checked' : '' ?>> Active and selectable</label>
        <button class="btn btn-primary" type="submit" data-lock-button><?= icon($editCat ? 'check' : 'plus', '', 15) ?> <?= $editCat ? 'Save category' : 'Create category' ?></button>
      </form>
    </div>
  </aside>
</div>

<?php include __DIR__ . '/includes/app_footer.php'; ?>
