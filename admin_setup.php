<?php
/**
 * admin_setup.php - administration helper (supports the 5 features)
 * Admin can: set the minimum attendance %, create classes, subjects and teachers,
 * and assign a teacher to a class + subject (this decides who can mark attendance).
 */
require_once __DIR__ . '/includes/auth.php';
$user = require_login(['admin']);
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $err = [];

    try {
        switch ($action) {
            case 'min_percent':
                $v = trim($_POST['min_percent'] ?? '');
                if (!is_numeric($v) || $v < 1 || $v > 100) { $err[] = 'Minimum attendance must be a number between 1 and 100.'; break; }
                $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('min_attendance_percent', ?)
                               ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([(string)(float)$v]);
                flash('success', 'Minimum attendance set to ' . (float)$v . '%.');
                break;

            case 'add_class':
                $name = trim($_POST['name'] ?? ''); $year = trim($_POST['academic_year'] ?? '');
                if (!preg_match('/^[A-Za-z0-9 .\-]{2,80}$/', $name)) $err[] = 'Class name must be 2-80 characters.';
                if (!preg_match('/^(\d{4})-(\d{4})$/', $year, $m) || (int)$m[2] !== (int)$m[1] + 1)
                    $err[] = 'Academic year must look like 2026-2027 (consecutive years).';
                if ($err) break;
                $pdo->prepare("INSERT INTO classes (name, academic_year) VALUES (?, ?)")->execute([$name, $year]);
                flash('success', 'Class added.');
                break;

            case 'add_subject':
                $code = strtoupper(trim($_POST['code'] ?? '')); $name = trim($_POST['name'] ?? '');
                if (!preg_match('/^[A-Z0-9]{2,20}$/', $code)) $err[] = 'Subject code must be 2-20 letters/digits.';
                if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $err[] = 'Subject name must be 2-100 characters.';
                if ($err) break;
                $pdo->prepare("INSERT INTO subjects (code, name) VALUES (?, ?)")->execute([$code, $name]);
                flash('success', 'Subject added.');
                break;

            case 'add_teacher':
                $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $pass = $_POST['password'] ?? '';
                if (!preg_match("/^[\\p{L} .'-]{2,100}$/u", $name)) $err[] = 'Enter a valid teacher name.';
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = 'Enter a valid email.';
                if (strlen($pass) < 6 || strlen($pass) > 72) $err[] = 'Password must be 6-72 characters.';
                if ($err) break;
                $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'teacher')")
                    ->execute([$name, $email, password_hash($pass, PASSWORD_BCRYPT)]);
                flash('success', 'Teacher account created.');
                break;

            case 'assign':
                $t = (int)($_POST['teacher_id'] ?? 0); $c = (int)($_POST['class_id'] ?? 0); $s = (int)($_POST['subject_id'] ?? 0);
                $ok = $pdo->prepare("SELECT (SELECT COUNT(*) FROM users WHERE id = ? AND role = 'teacher' AND is_active = 1)
                                          + (SELECT COUNT(*) FROM classes WHERE id = ?) + (SELECT COUNT(*) FROM subjects WHERE id = ?)");
                $ok->execute([$t, $c, $s]);
                if ((int)$ok->fetchColumn() !== 3) { $err[] = 'Select a valid teacher, class and subject.'; break; }
                $pdo->prepare("INSERT INTO teaching_assignments (teacher_id, class_id, subject_id) VALUES (?, ?, ?)")->execute([$t, $c, $s]);
                flash('success', 'Teacher assigned.');
                break;

            case 'unassign':
                $id = (int)($_POST['assignment_id'] ?? 0);
                $st = $pdo->prepare("SELECT class_id, subject_id FROM teaching_assignments WHERE id = ?");
                $st->execute([$id]);
                $a = $st->fetch();
                if (!$a) { $err[] = 'Assignment not found.'; break; }
                $st = $pdo->prepare("SELECT COUNT(*) FROM attendance_sessions WHERE class_id = ? AND subject_id = ?");
                $st->execute([$a['class_id'], $a['subject_id']]);
                if ($st->fetchColumn() > 0) { $err[] = 'Cannot remove: attendance already exists for this class and subject.'; break; }
                $pdo->prepare("DELETE FROM teaching_assignments WHERE id = ?")->execute([$id]);
                flash('success', 'Assignment removed.');
                break;

            default:
                $err[] = 'Unknown action.';
        }
    } catch (PDOException $ex) {
        $err[] = $ex->getCode() === '23000' ? 'That record already exists (duplicate email, code, class or assignment).'
                                            : 'Database error. Please try again.';
    }
    if ($err) flash('danger', implode(' ', $err));
    redirect('admin_setup.php');
}

$classes  = $pdo->query("SELECT id, name, academic_year FROM classes ORDER BY name")->fetchAll();
$subjects = $pdo->query("SELECT id, code, name FROM subjects ORDER BY name")->fetchAll();
$teachers = $pdo->query("SELECT id, name, email FROM users WHERE role = 'teacher' AND is_active = 1 ORDER BY name")->fetchAll();
$assign   = $pdo->query("SELECT ta.id, c.name AS class_name, s.code, s.name AS subject_name, t.name AS teacher_name
                         FROM teaching_assignments ta JOIN classes c ON c.id = ta.class_id
                         JOIN subjects s ON s.id = ta.subject_id JOIN users t ON t.id = ta.teacher_id
                         ORDER BY c.name, s.name")->fetchAll();

$pageTitle = 'Setup';
include __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-3"><i class="bi bi-gear me-2"></i>Setup</h1>

<div class="row g-3 mb-3">
  <div class="col-lg-3 col-md-6"><div class="card h-100"><div class="card-header">Minimum attendance</div><div class="card-body">
    <form method="post" class="needs-validation" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="min_percent">
      <div class="input-group mb-2"><input type="number" name="min_percent" class="form-control" required min="1" max="100" step="0.5" value="<?= e(min_percent()) ?>"><span class="input-group-text">%</span></div>
      <button class="btn btn-primary btn-sm w-100">Save</button></form></div></div></div>

  <div class="col-lg-3 col-md-6"><div class="card h-100"><div class="card-header">Add class</div><div class="card-body">
    <form method="post" class="needs-validation" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="add_class">
      <input class="form-control mb-2" name="name" placeholder="e.g. MCA Sem 1" required minlength="2" maxlength="80">
      <input class="form-control mb-2" name="academic_year" placeholder="2026-2027" required pattern="\d{4}-\d{4}">
      <button class="btn btn-primary btn-sm w-100">Add</button></form></div></div></div>

  <div class="col-lg-3 col-md-6"><div class="card h-100"><div class="card-header">Add subject</div><div class="card-body">
    <form method="post" class="needs-validation" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="add_subject">
      <input class="form-control mb-2" name="code" placeholder="Code e.g. ML101" required pattern="[A-Za-z0-9]{2,20}">
      <input class="form-control mb-2" name="name" placeholder="Subject name" required minlength="2" maxlength="100">
      <button class="btn btn-primary btn-sm w-100">Add</button></form></div></div></div>

  <div class="col-lg-3 col-md-6"><div class="card h-100"><div class="card-header">Add teacher</div><div class="card-body">
    <form method="post" class="needs-validation" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="add_teacher">
      <input class="form-control mb-2" name="name" placeholder="Full name" required minlength="2" maxlength="100">
      <input type="email" class="form-control mb-2" name="email" placeholder="Email" required maxlength="150">
      <input type="password" class="form-control mb-2" name="password" placeholder="Password (min 6)" required minlength="6" maxlength="72">
      <button class="btn btn-primary btn-sm w-100">Add</button></form></div></div></div>
</div>

<div class="row g-3">
  <div class="col-lg-4">
    <div class="card"><div class="card-header">Assign teacher to class &amp; subject</div><div class="card-body">
      <form method="post" class="needs-validation" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="assign">
        <select name="teacher_id" class="form-select mb-2" required><option value="">Teacher...</option>
          <?php foreach ($teachers as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select>
        <select name="class_id" class="form-select mb-2" required><option value="">Class...</option>
          <?php foreach ($classes as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (<?= e($c['academic_year']) ?>)</option><?php endforeach; ?></select>
        <select name="subject_id" class="form-select mb-2" required><option value="">Subject...</option>
          <?php foreach ($subjects as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?> (<?= e($s['code']) ?>)</option><?php endforeach; ?></select>
        <button class="btn btn-primary btn-sm w-100">Assign</button>
      </form></div></div>
  </div>
  <div class="col-lg-8">
    <div class="card"><div class="card-header">Current assignments (<?= count($assign) ?>)</div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Class</th><th>Subject</th><th>Teacher</th><th></th></tr></thead><tbody>
        <?php foreach ($assign as $a): ?>
          <tr><td><?= e($a['class_name']) ?></td><td><?= e($a['subject_name']) ?> <span class="text-muted small">(<?= e($a['code']) ?>)</span></td>
              <td><?= e($a['teacher_name']) ?></td>
              <td class="text-end"><form method="post" class="d-inline"><?= csrf_field() ?>
                <input type="hidden" name="action" value="unassign"><input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                <button class="btn btn-sm btn-outline-danger" data-confirm="Remove this assignment?"><i class="bi bi-trash"></i></button></form></td></tr>
        <?php endforeach; ?>
        <?php if (!$assign): ?><tr><td colspan="4" class="text-muted text-center py-3">Nothing assigned yet.</td></tr><?php endif; ?>
        </tbody></table></div></div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
