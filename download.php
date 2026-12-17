<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$id  = (int) ($_GET['id'] ?? 0);
$att = $id ? one('SELECT * FROM announcement_attachments WHERE id = ?', [$id]) : null;

if (!$att) {
    http_response_code(404);
    exit('Attachment not found.');
}

$ann = announcement_find((int) $att['announcement_id']);
$staff = is_logged_in() && can('view_admin');

$publiclyVisible = $ann && in_array($ann['status'], ['published', 'archived'], true);
if (!$publiclyVisible && !$staff) {
    http_response_code(403);
    exit('This attachment is not available for public download.');
}

$path = realpath(__DIR__ . '/' . $att['file_path']);
$base = realpath(__DIR__ . '/uploads');

if (!$path || !$base || strncmp($path, $base, strlen($base)) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit('The stored file could not be located.');
}

$mime = (string) $att['file_type'];
$allowedMime = [
    'application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif',
    'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];
if (!in_array($mime, $allowedMime, true)) {
    $mime = 'application/octet-stream';
}

$filename = preg_replace('/[^A-Za-z0-9\-_\. ]/', '-', $att['file_name']) ?: 'attachment';

if (is_logged_in()) {
    log_audit('download', 'attachment', (int) $att['id'], 'Downloaded "' . $att['file_name'] . '" from announcement #' . (int) $att['announcement_id'] . '.');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($path);
exit;
