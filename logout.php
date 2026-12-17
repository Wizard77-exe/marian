<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $user = current_user();
    if ($user) {
        log_audit('logout', 'session', (int) $user['id'], $user['full_name'] . ' signed out.');
    }
    logout_user();
}

redirect('login.php?bye=1');
