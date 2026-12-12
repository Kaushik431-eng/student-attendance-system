<?php
/**
 * login.php - sign in for admin, teacher and student.
 * Validations: valid email, password required, account active,
 * CSRF token, and a lock of 60 seconds after 5 wrong attempts.
 */
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    redirect(home_for_role(current_user()['role']));
}

$errors = [];
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // --- brute-force protection (per browser session) ---
    $lockedUntil = $_SESSION['lock_until'] ?? 0;
    if ($lockedUntil > time()) {
        $errors[] = 'Too many failed attempts. Please wait ' . ($lockedUntil - time()) . ' seconds.';
    } else {
        // --- field validation ---
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }
        if ($password === '') {
            $errors[] = 'Password is required.';
        }

        if (!$errors) {
            $st = db()->prepare(
                "SELECT u.id, u.name, u.email, u.password_hash, u.role, u.is_active, s.id AS student_id
                 FROM users u LEFT JOIN students s ON s.user_id = u.id
                 WHERE u.email = ?"
            );
            $st->execute([$email]);
            $row = $st->fetch();

            if (!$row || !password_verify($password, $row['password_hash'])) {
                $errors[] = 'Invalid email or password.';
                $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
                if ($_SESSION['fails'] >= 5) {
                    $_SESSION['lock_until'] = time() + 60;
                    $_SESSION['fails'] = 0;
                }
            } elseif (!$row['is_active']) {
                $errors[] = 'Your account is disabled. Please contact the administrator.';
            } else {
                session_regenerate_id(true);              // prevents session fixation
                $_SESSION['user'] = [
                    'id'         => (int)$row['id'],
                    'name'       => $row['name'],
                    'email'      => $row['email'],
                    'role'       => $row['role'],
                    'student_id' => $row['student_id'] ? (int)$row['student_id'] : null,
                ];
                unset($_SESSION['fails'], $_SESSION['lock_until']);
                redirect(home_for_role($row['role']));
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login | <?= e(APP_NAME) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="login-wrap">
  <div class="card login-card">
    <div class="card-body p-4">
      <div class="text-center mb-4">
        <i class="bi bi-calendar2-check text-primary" style="font-size:2.6rem"></i>
        <h1 class="h4 mt-2 mb-0">Student Attendance Tracking System</h1>
        <p class="text-muted small">Sign in to continue</p>
      </div>

      <?php foreach ($errors as $err): ?>
        <div class="alert alert-danger py-2"><?= e($err) ?></div>
      <?php endforeach; ?>

      <form method="post" class="needs-validation" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label" for="email">Email</label>
          <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required autofocus>
          <div class="invalid-feedback">Please enter a valid email.</div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="password">Password</label>
          <input type="password" class="form-control" id="password" name="password" required>
          <div class="invalid-feedback">Password is required.</div>
        </div>
        <button class="btn btn-primary w-100" type="submit">Login</button>
      </form>

      <div class="alert alert-info small mt-4 mb-0">
        <strong>Demo logins</strong> (after importing seed.sql)<br>
        Admin: admin@college.edu / Admin@123<br>
        Teacher: teacher1@college.edu / Teacher@123<br>
        Student: student1@college.edu / Student@123
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
