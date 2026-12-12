<?php
/**
 * header.php - top of every page: <head>, Bootstrap, navbar, flash messages.
 * A page can set $pageTitle before including this file.
 */
$u      = current_user();
$here   = basename($_SERVER['SCRIPT_NAME']);
$title  = ($pageTitle ?? 'Home') . ' | ' . APP_NAME;

// Menu items per role: [file, label, bootstrap-icon]
$menus = [
    'admin'   => [['dashboard.php', 'Dashboard', 'speedometer2'],
                  ['class_register.php', 'Class Register', 'journal-bookmark'],
                  ['mark_attendance.php', 'Mark Attendance', 'check2-square'],
                  ['report.php', 'Report', 'bar-chart-line'],
                  ['admin_setup.php', 'Setup', 'gear']],
    'teacher' => [['mark_attendance.php', 'Mark Attendance', 'check2-square'],
                  ['class_register.php', 'Class Register', 'journal-bookmark'],
                  ['report.php', 'Report', 'bar-chart-line']],
    'student' => [['my_attendance.php', 'My Attendance', 'person-check']],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark app-navbar sticky-top no-print">
  <div class="container">
    <a class="navbar-brand fw-semibold" href="<?= $u ? e(home_for_role($u['role'])) : 'login.php' ?>">
      <i class="bi bi-calendar2-check me-2"></i>Attendance Tracker
    </a>
    <?php if ($u): ?>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <?php foreach ($menus[$u['role']] as [$file, $label, $icon]): ?>
          <li class="nav-item">
            <a class="nav-link <?= $here === $file ? 'active' : '' ?>" href="<?= $file ?>">
              <i class="bi bi-<?= $icon ?> me-1"></i><?= $label ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
      <span class="navbar-text me-3 small">
        <i class="bi bi-person-circle me-1"></i><?= e($u['name']) ?>
        <span class="badge text-bg-light text-capitalize ms-1"><?= e($u['role']) ?></span>
      </span>
      <a class="btn btn-sm btn-outline-light" href="logout.php">Logout</a>
    </div>
    <?php endif; ?>
  </div>
</nav>

<main class="container py-4">
<?php foreach (take_flash() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show auto-dismiss" role="alert">
    <?= e($f['msg']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endforeach; ?>
