<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

$pages = [
    'login', 'register', 'logout', 'home',
    'profile', 'edit', 'messages',
    'support', 'ticket',
    'admin', 'admin_user', 'admin_tickets', 'admin_settings',
];
$p = (string)($_GET['p'] ?? 'home');
if (!in_array($p, $pages, true)) $p = 'home';

require __DIR__ . '/pages/' . $p . '.php';
