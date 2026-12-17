<?php
declare(strict_types=1);

/**
 * SAS CMS — Application configuration
 * ---------------------------------------------------------------------------
 * XAMPP default: MySQL (host 127.0.0.1, database sas_cms, user root, no password).
 * Zero-setup preview: set the environment variable SAS_DB_DRIVER=sqlite.
 *
 * Every value can be overridden with an environment variable so the same
 * codebase runs on XAMPP, a shared host, or the local preview.
 */

return [
    'app_name'     => 'SAS CMS',
    'app_full'     => 'Student Affairs & Services',
    'campus'       => 'Occidental Mindoro State University',
    'campus_short' => 'OMSU · Lubang Campus',
    'timezone'     => 'Asia/Manila',

    'driver' => getenv('SAS_DB_DRIVER') ?: 'mysql',
    'mysql'  => [
        'host'    => getenv('SAS_DB_HOST') ?: '127.0.0.1',
        'port'    => getenv('SAS_DB_PORT') ?: '3306',
        'name'    => getenv('SAS_DB_NAME') ?: 'sas_cms',
        'user'    => getenv('SAS_DB_USER') ?: 'root',
        'pass'    => getenv('SAS_DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ],

    'sqlite_path' => __DIR__ . '/../database/sas_cms.sqlite',
    'uploads_dir' => __DIR__ . '/../uploads',
    'upload_max'  => 5 * 1024 * 1024,
    'allowed_ext' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx'],

    // Inline media shown inside the post itself (photo/audio/video), separate
    // from the downloadable attachments above.
    'media_max'   => 25 * 1024 * 1024,
    'media_types' => [
        'image' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        'audio' => ['mp3', 'm4a', 'wav', 'ogg'],
        'video' => ['mp4', 'webm', 'ogv', 'mov'],
    ],
    'per_page'    => 9,
];
