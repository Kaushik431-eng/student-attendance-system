<?php
// index.php - entry point: send each visitor to the right page for his role.
require_once __DIR__ . '/includes/auth.php';

$user = current_user();
redirect($user ? home_for_role($user['role']) : 'login.php');
