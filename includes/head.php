<?php
declare(strict_types=1);

/** Shared <head>. Expects: $page_title, optional $page_desc, $shell ('public'|'app'). */
$page_title = $page_title ?? 'SAS CMS';
$page_desc  = $page_desc ?? setting('site_intro', 'Official announcements and student services information of OMSU Lubang Campus.');
$shell      = $shell ?? 'public';
?>
<!doctype html>
<html lang="en" data-theme="obsidian" data-mode="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page_title) ?> · SAS CMS — OMSU Lubang</title>
<meta name="description" content="<?= e($page_desc) ?>">
<meta name="theme-color" content="#05070b">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%23070b14'/%3E%3Ccircle cx='32' cy='32' r='21' stroke='%232ee6ff' stroke-width='2' fill='none' opacity='.9'/%3E%3Ccircle cx='32' cy='32' r='11' stroke='%23a855f7' stroke-width='1.6' fill='none' opacity='.8'/%3E%3Ccircle cx='32' cy='11' r='3' fill='%232ee6ff'/%3E%3C/svg%3E">
<script>
  /* Apply the saved identity before first paint — no theme flash. */
  (function () {
    try {
      var themes = ['obsidian', 'cyan', 'purple', 'blue', 'pink'];
      var t = localStorage.getItem('sas-theme');
      var m = localStorage.getItem('sas-mode');
      var r = localStorage.getItem('sas-rail');
      var d = document.documentElement;
      d.dataset.theme = themes.indexOf(t) > -1 ? t : 'obsidian';
      d.dataset.mode = m === 'light' ? 'light' : 'dark';
      if (r === '1') d.dataset.rail = '1';
    } catch (e) {}
  })();
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700&family=Inter:wght@300..700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/tokens.css">
<link rel="stylesheet" href="assets/css/<?= $shell === 'app' ? 'app' : 'public' ?>.css">
</head>
