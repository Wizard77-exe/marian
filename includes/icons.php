<?php
declare(strict_types=1);

/**
 * Inline SVG icon system.
 * One sprite per page (icon_sprite()) and a tiny helper for usage.
 */

function icon(string $name, string $class = '', int $size = 18): string
{
    $class = trim('ico ' . $class);
    return '<svg class="' . e($class) . '" width="' . $size . '" height="' . $size . '" aria-hidden="true" focusable="false">'
         . '<use href="#i-' . e($name) . '"></use></svg>';
}

function icon_sprite(): string
{
    $paths = [
        'dashboard'      => '<rect x="3" y="3" width="7" height="9" rx="1.6"/><rect x="14" y="3" width="7" height="5" rx="1.6"/><rect x="14" y="12" width="7" height="9" rx="1.6"/><rect x="3" y="16" width="7" height="5" rx="1.6"/>',
        'megaphone'      => '<path d="M3 11v2a1 1 0 0 0 1 1h2l4 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M14 8.5a5 5 0 0 1 0 7"/><path d="M17.5 6a9 9 0 0 1 0 12"/>',
        'plus'           => '<path d="M12 5v14M5 12h14"/>',
        'list'           => '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
        'check'          => '<path d="M20 6 9 17l-5-5"/>',
        'check-circle'   => '<circle cx="12" cy="12" r="9"/><path d="m8.2 12.4 2.6 2.6 5-5.2"/>',
        'x-circle'       => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
        'clock'          => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.2 2"/>',
        'archive'        => '<rect x="3" y="4" width="18" height="4" rx="1.2"/><path d="M5 8v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8M10 12h4"/>',
        'calendar'       => '<rect x="3" y="5" width="18" height="16" rx="2.2"/><path d="M8 3v4M16 3v4M3 10.5h18"/><path d="M8 15h2M14 15h2M8 18h2"/>',
        'users'          => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'building'       => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M9 7h1.5M13.5 7H15M9 11h1.5M13.5 11H15M9 21v-4h6v4"/>',
        'tags'           => '<path d="M20.6 13.4 12 22l-9-9V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.4"/>',
        'chart'          => '<path d="M3 3v18h18"/><path d="M7 15l3.6-4.2 3 2.6L20 7"/>',
        'shield'         => '<path d="M12 22s8-3.4 8-10V5l-8-3-8 3v7c0 6.6 8 10 8 10Z"/>',
        'bell'           => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'settings'       => '<circle cx="12" cy="12" r="3.2"/><path d="M19.3 14.9a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.6-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.6-1.1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3H9a1.7 1.7 0 0 0 1-1.6V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9V9a1.7 1.7 0 0 0 1.6 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.6 1Z"/>',
        'search'         => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/>',
        'logout'         => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'menu'           => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'arrow-right'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'arrow-left'     => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'arrow-up-right' => '<path d="M7 17 17 7M8 7h9v9"/>',
        'chevron-down'   => '<path d="m6 9 6 6 6-6"/>',
        'chevron-right'  => '<path d="m9 6 6 6-6 6"/>',
        'download'       => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
        'upload'         => '<path d="M12 15V3M7 8l5-5 5 5M5 21h14"/>',
        'paperclip'      => '<path d="m21 11.5-8.8 8.8a5 5 0 0 1-7.1-7.1l9-9a3.5 3.5 0 0 1 4.9 4.9l-9 9a2 2 0 0 1-2.9-2.9l8.2-8.2"/>',
        'eye'            => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'edit'           => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'trash'          => '<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v5M14 11v5"/>',
        'send'           => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'x'              => '<path d="M18 6 6 18M6 6l12 12"/>',
        'sun'            => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon'           => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/>',
        'sparkles'       => '<path d="m12 3 1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9Z"/><path d="m19 16 .8 2.2 2.2.8-2.2.8L19 22l-.8-2.2L16 19l2.2-.8Z"/>',
        'pin'            => '<path d="M12 21s7-6.1 7-11a7 7 0 1 0-14 0c0 4.9 7 11 7 11Z"/><circle cx="12" cy="10" r="2.4"/>',
        'mail'           => '<rect x="3" y="5" width="18" height="14" rx="2.2"/><path d="m3.5 7.5 8.5 5.7 8.5-5.7"/>',
        'phone'          => '<path d="M5 3h4l2 5-3 2a12 12 0 0 0 6 6l2-3 5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2Z"/>',
        'lock'           => '<rect x="4" y="10" width="16" height="11" rx="2.4"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><path d="M12 15v2"/>',
        'user'           => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.1 3.6-6 8-6s8 1.9 8 6"/>',
        'filter'         => '<path d="M3 5h18l-7 8.2V20l-4 1v-7.8Z"/>',
        'alert'          => '<path d="M12 3 2 21h20Z"/><path d="M12 9.5v4.5M12 17.5h.01"/>',
        'info'           => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.8h.01"/>',
        'file'           => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9Z"/><path d="M14 3v6h6"/>',
        'book'           => '<path d="M4 4h6a3 3 0 0 1 3 3v13a2.5 2.5 0 0 0-2.5-2.5H4Z"/><path d="M20 4h-6a3 3 0 0 0-3 3v13a2.5 2.5 0 0 1 2.5-2.5H20Z"/>',
        'heart'          => '<path d="M20.8 5.6a5.2 5.2 0 0 0-7.4 0L12 7l-1.4-1.4a5.2 5.2 0 1 0-7.4 7.4L12 21.5l8.8-8.5a5.2 5.2 0 0 0 0-7.4Z"/>',
        'trophy'         => '<path d="M8 4h8v5a4 4 0 0 1-8 0Z"/><path d="M8 5H5v2a3 3 0 0 0 3 3M16 5h3v2a3 3 0 0 1-3 3M10 21h4M12 13v4"/>',
        'palette'        => '<path d="M12 3a9 9 0 1 0 0 18c1.6 0 2.2-1 2.2-2s-.7-2-2.2-2h-1a2 2 0 0 1 0-4h5a4 4 0 0 0 4-4c0-3.4-3.6-6-8-6Z"/><circle cx="7.6" cy="10.6" r="1"/><circle cx="12" cy="7.6" r="1"/><circle cx="16.4" cy="10.6" r="1"/>',
        'newspaper'      => '<path d="M4 5h13v15H5a1 1 0 0 1-1-1Z"/><path d="M17 8h3v11a2 2 0 0 1-2 2M7 8h7M7 12h7M7 16h4"/>',
        'graduation'     => '<path d="m2 8 10-4 10 4-10 4Z"/><path d="M6 10.5V16c0 1.6 3 3 6 3s6-1.4 6-3v-5.5M22 8v6"/>',
        'wallet'         => '<path d="M3 7a2 2 0 0 1 2-2h13a1 1 0 0 1 1 1v3"/><path d="M3 7v11a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9H5"/><circle cx="17" cy="14" r="1.2"/>',
        'compass'        => '<circle cx="12" cy="12" r="9"/><path d="m15.6 8.4-2.1 5.1-5.1 2.1 2.1-5.1Z"/>',
        'activity'       => '<path d="M3 12h4l2.5-7 4 14L16.5 12H21"/>',
        'external'       => '<path d="M14 3h7v7"/><path d="M21 3 10 14"/><path d="M19 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h6"/>',
        'refresh'        => '<path d="M21 12a9 9 0 1 1-2.6-6.4M21 3v6h-6"/>',
        'image'          => '<rect x="3" y="4" width="18" height="16" rx="2.2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m21 15-5-5L5 20"/>',
        'video'          => '<rect x="3" y="6" width="12" height="12" rx="2.2"/><path d="m15 10.2 6-3.2v10l-6-3.2Z"/>',
        'music'          => '<path d="M9 18V5l10-2v13"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="16.5" cy="16" r="2.5"/>',
        'clipboard'      => '<rect x="5" y="4" width="14" height="17" rx="2.2"/><path d="M9 4V3h6v1M9 12l2 2 4-4"/>',
        'inbox'          => '<path d="M4 13h4l2 3h4l2-3h4"/><path d="M5 5h14l2 8v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5Z"/>',
        'key'            => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M15 8l3 3"/>',
        'more'           => '<circle cx="5" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="19" cy="12" r="1.4"/>',
        'trend'          => '<path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
        'layers'         => '<path d="m12 2 9 5-9 5-9-5Z"/><path d="m3 12 9 5 9-5M3 17l9 5 9-5"/>',
        'star'           => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2-5.5-2.9-5.5 2.9 1-6.2L3 9.6l6.2-.9Z"/>',
        'flag'           => '<path d="M5 21V4M5 4h12l-2.5 5L17 14H5"/>',
        'monitor'        => '<rect x="3" y="4" width="18" height="12.5" rx="2"/><path d="M9 21h6M12 16.5V21"/>',
    ];

    $out = '<svg xmlns="http://www.w3.org/2000/svg" style="position:absolute;width:0;height:0;overflow:hidden" aria-hidden="true">';
    foreach ($paths as $name => $body) {
        $out .= '<symbol id="i-' . $name . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
              . 'stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">' . $body . '</symbol>';
    }
    return $out . '</svg>';
}

/** Map a SAS unit to a sensible icon when the record has none. */
function unit_icon_name(array $unit): string
{
    $map = [
        'i-registrar' => 'file', 'i-admission' => 'graduation', 'i-guidance' => 'compass',
        'i-medical' => 'heart', 'i-library' => 'book', 'i-sas' => 'megaphone',
        'i-organization' => 'users', 'i-scholarship' => 'wallet', 'i-publication' => 'newspaper',
        'i-sports' => 'trophy', 'i-cultural' => 'palette',
    ];
    return $map['i-' . ($unit['slug'] ?? '')] ?? (($unit['icon'] ?? '') ?: 'building');
}
