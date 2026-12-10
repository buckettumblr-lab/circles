<?php
defined('BASE') || exit;

if (is_post()) {
    check_csrf();
    $_SESSION = [];
    session_destroy();
}
redirect(url('login'));
