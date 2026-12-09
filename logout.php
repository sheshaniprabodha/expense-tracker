<?php
require_once __DIR__ . '/includes/init.php';

// Logging out is a POST + CSRF-protected action so other sites can't log users out.
if (!is_post()) {
    redirect('dashboard.php');
}
verify_csrf();

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

session_start();                     // fresh session just to carry the goodbye message
session_regenerate_id(true);
flash('success', 'You have been logged out.');
redirect('login.php');
