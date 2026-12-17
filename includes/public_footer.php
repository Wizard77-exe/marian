<?php
declare(strict_types=1);
$flash_items = flashes();
?>
</main>

<footer class="site-foot">
  <div class="wrap">
    <div class="foot-grid">
      <div class="foot-brand">
        <a class="brand" href="index.php">
          <span class="brand-mark"><span class="brand-glyph">SAS</span></span>
          <span class="brand-text">
            <span class="brand-name">SAS Information</span>
            <span class="brand-sub">OMSU · Lubang</span>
          </span>
        </a>
        <p><?= e(setting('site_intro', 'The centralized announcement and information platform of the Student Affairs and Services units of OMSU Lubang Campus.')) ?></p>
      </div>
      <div class="foot-col">
        <h5>Explore</h5>
        <a href="announcements.php">All announcements</a>
        <a href="calendar.php">Calendar &amp; deadlines</a>
        <a href="archive.php">Archive</a>
        <a href="index.php#units">SAS units</a>
      </div>
      <div class="foot-col">
        <h5>Services</h5>
        <a href="unit_page.php?unit=registrar">Registrar</a>
        <a href="unit_page.php?unit=scholarship">Scholarship</a>
        <a href="unit_page.php?unit=library">Library</a>
        <a href="unit_page.php?unit=medical">Clinic</a>
      </div>
      <div class="foot-col">
        <h5>Contact</h5>
        <a href="mailto:<?= e(setting('contact_email', 'sas@omsu.edu.ph')) ?>"><?= e(setting('contact_email', 'sas@omsu.edu.ph')) ?></a>
        <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('contact_phone', '(043) 555 0123'))) ?>"><?= e(setting('contact_phone', '(043) 555 0123')) ?></a>
        <span class="dim" style="display:block;font-size:13px;padding:5px 0"><?= e(setting('campus_address', 'Lubang, Occidental Mindoro')) ?></span>
        <a href="login.php">Staff portal →</a>
      </div>
    </div>
    <div class="foot-bottom">
      <span>© <?= date('Y') ?> Occidental Mindoro State University · Lubang Campus</span>
      <span class="status-dot">All systems nominal</span>
      <span><?= e(setting('academic_year', 'AY 2026–2027')) ?> · SAS CMS</span>
    </div>
  </div>
</footer>

<script id="flash-data" type="application/json"><?= json_encode($flash_items, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="assets/js/ui.js"></script>
<script src="assets/js/ambient.js"></script>
<script src="assets/js/charts.js"></script>
</body>
</html>
