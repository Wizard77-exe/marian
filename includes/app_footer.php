<?php
declare(strict_types=1);
$flash_items = flashes();
?>
    </main>

    <footer class="app-foot">
      <span>SAS CMS · <?= e(setting('academic_year', 'AY 2026–2027')) ?></span>
      <span>Occidental Mindoro State University · Lubang Campus</span>
      <span><?= e(role_label((string) (current_user()['role'] ?? 'student'))) ?> session</span>
    </footer>
  </div>
</div>

<script id="flash-data" type="application/json"><?= json_encode($flash_items, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="assets/js/ui.js"></script>
<script src="assets/js/ambient.js"></script>
<script src="assets/js/charts.js"></script>
</body>
</html>
