<?php
/**
 * Bootstrap file - include this at the top of every page.
 */
require_once __DIR__ . '/../config/config.php';

date_default_timezone_set(APP_TIMEZONE);

if (session_status() === PHP_SESSION_NONE) {
    session_name('pocketbook_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,          // JavaScript cannot read the session cookie
        'samesite' => 'Lax',         // basic CSRF protection for the cookie
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
