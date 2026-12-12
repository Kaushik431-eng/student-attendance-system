<?php
/**
 * auth.php - session start, login check and role guard.
 * Every protected page begins with:  $user = require_login(['admin']);
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,       // JavaScript cannot read the session cookie
        'samesite' => 'Lax',      // extra CSRF protection
    ]);
    session_start();
}

/** The logged-in user array (id, name, email, role, student_id) or null. */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** First page each role should see after login. */
function home_for_role(string $role): string
{
    return match ($role) {
        'admin'   => 'dashboard.php',
        'teacher' => 'mark_attendance.php',
        default   => 'my_attendance.php',
    };
}

/**
 * Make sure someone is logged in and (optionally) has one of the allowed roles.
 * Not logged in -> login page.  Wrong role -> 403 page.
 */
function require_login(array $roles = []): array
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        http_response_code(403);
        $pageTitle = 'Access denied';
        include __DIR__ . '/header.php';
        echo '<div class="alert alert-danger mt-4"><strong>Access denied.</strong> Your role (' . e($user['role'])
           . ') cannot open this page. <a href="' . e(home_for_role($user['role'])) . '">Go to your home page</a>.</div>';
        include __DIR__ . '/footer.php';
        exit;
    }
    return $user;
}
