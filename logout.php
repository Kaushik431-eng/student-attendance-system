<?php
// logout.php - destroy the session and return to the login page.
require_once __DIR__ . '/includes/auth.php';

$_SESSION = [];                                  // remove all session data
if (ini_get('session.use_cookies')) {            // also delete the session cookie
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
redirect('login.php');
