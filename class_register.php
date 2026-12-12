<?php
/**
 * class_register.php - FEATURE 1: Class Register
 * Shows every student of a class (roll no, enrollment no, name, email, overall attendance)
 * plus the subjects and teachers of that class.
 * Admin can also add / edit / enable / disable students. Teachers get a read-only view
 * limited to the classes they teach.
 */
require_once __DIR__ . '/includes/auth.php';
$user = require_login(['admin', 'teacher']);
$pdo  = db();
$isAdmin = $user['role'] === 'admin';

// ---------- which classes may this user open? ----------
$classes  = classes_for_user($pdo, $user);
$classIds = array_column($classes, 'id');
$classId  = (int)($_REQUEST['class_id'] ?? ($classIds[0] ?? 0));
if ($classId && !in_array($classId, $classIds)) {
    $classId = $classIds[0] ?? 0;                       // ignore ids the user may not open
}

/**
 * Validate the add/edit student form.
 * Returns [array $errors, array $clean]. $editId = students.id when editing.
 */
function validate_student(PDO $pdo, array $in, int $classId, ?int $editId): array
{
    $errors = [];
    $clean = [
        'name'  => trim($in['name'] ?? ''),
        'email' => strtolower(trim($in['email'] ?? '')),
        'roll'  => trim($in['roll_no'] ?? ''),
        'enr'   => strtoupper(trim($in['enrollment_no'] ?? '')),
        'pass'  => $in['password'] ?? '',
    ];

    if (!preg_match("/^[\\p{L} .'-]{2,100}$/u", $clean['name'])) {
        $errors[] = 'Name must be 2-100 characters (letters, spaces, dot, hyphen).';
    }
    if (!filter_var($clean['email'], FILTER_VALIDATE_EMAIL) || strlen($clean['email']) > 150) {
        $errors[] = 'Enter a valid email address (max 150 characters).';
    }
    if (!ctype_digit($clean['roll']) || (int)$clean['roll'] < 1 || (int)$clean['roll'] > 9999) {
        $errors[] = 'Roll number must be a whole number between 1 and 9999.';
    }
    if (!preg_match('/^[A-Z0-9\\/-]{4,30}$/', $clean['enr'])) {
        $errors[] = 'Enrollment number must be 4-30 characters (letters, digits, / or -).';
    }
    // password is mandatory for a new student, optional when editing
    if ($editId === null || $clean['pass'] !== '') {
        if (strlen($clean['pass']) < 6 || strlen($clean['pass']) > 72) {
            $errors[] = 'Password must be 6-72 characters.';
        }
    }

    if (!$errors) {
        // uniqueness checks (ignore the student being edited)
        $self = $editId ?? 0;
        $st = $pdo->prepare("SELECT COUNT(*) FROM users u LEFT JOIN students s ON s.user_id = u.id
                             WHERE u.email = ? AND COALESCE(s.id, 0) <> ?");
        $st->execute([$clean['email'], $self]);
        if ($st->fetchColumn() > 0) $errors[] = 'This email is already registered.';

        $st = $pdo->prepare("SELECT COUNT(*) FROM students WHERE class_id = ? AND roll_no = ? AND id <> ?");
        $st->execute([$classId, (int)$clean['roll'], $self]);
        if ($st->fetchColumn() > 0) $errors[] = 'This roll number already exists in this class.';

        $st = $pdo->prepare("SELECT COUNT(*) FROM students WHERE enrollment_no = ? AND id <> ?");
        $st->execute([$clean['enr'], $self]);
        if ($st->fetchColumn() > 0) $errors[] = 'This enrollment number already exists.';
    }
    return [$errors, $clean];
}

// ---------- POST actions (admin only) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        http_response_code(403);
        die('Only the administrator can change the class register.');
    }
    csrf_verify();
    $action = $_POST['action'] ?? '';
    if (!$classId) {
        flash('danger', 'Select a class first.');
        redirect('class_register.php');
    }

    try {
        if ($action === 'add_student') {
            [$errors, $c] = validate_student($pdo, $_POST, $classId, null);
            if ($errors) {
                flash('danger', implode(' ', $errors));
            } else {
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'student')")
                    ->execute([$c['name'], $c['email'], password_hash($c['pass'], PASSWORD_BCRYPT)]);
                $newUser = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO students (user_id, class_id, roll_no, enrollment_no) VALUES (?, ?, ?, ?)")
                    ->execute([$newUser, $classId, (int)$c['roll'], $c['enr']]);
                $pdo->commit();
                flash('success', 'Student ' . $c['name'] . ' added to the class.');
            }
        } elseif ($action === 'edit_student' || $action === 'toggle_student') {
            $studentId = (int)($_POST['student_id'] ?? 0);
            $st = $pdo->prepare("SELECT s.id, s.user_id, u.is_active FROM students s JOIN users u ON u.id = s.user_id
                                 WHERE s.id = ? AND s.class_id = ?");
            $st->execute([$studentId, $classId]);
            $stu = $st->fetch();
            if (!$stu) {
                flash('danger', 'Student not found in this class.');
            } elseif ($action === 'toggle_student') {
                $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?")
                    ->execute([$stu['is_active'] ? 0 : 1, $stu['user_id']]);
                flash('success', $stu['is_active'] ? 'Student disabled (login blocked, history kept).' : 'Student enabled.');
            } else {
                [$errors, $c] = validate_student($pdo, $_POST, $classId, $studentId);
                if ($errors) {
                    flash('danger', implode(' ', $errors));
                } else {
                    $pdo->beginTransaction();
                    $pdo->prepare("UPDATE users SET name = ?, email = ? WHERE id = ?")
                        ->execute([$c['name'], $c['email'], $stu['user_id']]);
                    if ($c['pass'] !== '') {
                        $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                            ->execute([password_hash($c['pass'], PASSWORD_BCRYPT), $stu['user_id']]);
                    }
                    $pdo->prepare("UPDATE students SET roll_no = ?, enrollment_no = ? WHERE id = ?")
                        ->execute([(int)$c['roll'], $c['enr'], $studentId]);
                    $pdo->commit();
                    flash('success', 'Student details updated.');
                }
            }
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // 23000 = duplicate / constraint error (for example two admins saving the same roll at once)
        flash('danger', $ex->getCode() === '23000' ? 'Duplicate value: email, roll number or enrollment number already exists.'
                                                  : 'Could not save. Please try again.');
    }
    redirect('class_register.php?class_id=' . $classId);
}

// ---------- data for the page ----------
$class = null; $students = []; $subjects = [];
if ($classId) {
    $st = $pdo->prepare("SELECT id, name, academic_year FROM classes WHERE id = ?");
    $st->execute([$classId]);
    $class = $st->fetch();

    $st = $pdo->prepare(
        "SELECT s.id, s.roll_no, s.enrollment_no, u.name, u.email, u.is_active,
                COUNT(a.id) AS total, COALESCE(SUM(a.status <> 'absent'), 0) AS attended
         FROM students s
         JOIN users u ON u.id = s.user_id
         LEFT JOIN attendance a ON a.student_id = s.id
         WHERE s.class_id = ?
         GROUP BY s.id, s.roll_no, s.enrollment_no, u.name, u.email, u.is_active
         ORDER BY s.roll_no");
    $st->execute([$classId]);
    $students = $st->fetchAll();

    $st = $pdo->prepare("SELECT sub.code, sub.name, t.name AS teacher
                         FROM teaching_assignments ta
                         JOIN subjects sub ON sub.id = ta.subject_id
                         JOIN users t ON t.id = ta.teacher_id
                         WHERE ta.class_id = ? ORDER BY sub.name");
    $st->execute([$classId]);
    $subjects = $st->fetchAll();
}
$min = min_percent();

$pageTitle = 'Class Register';
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h4 mb-0"><i class="bi bi-journal-bookmark me-2"></i>Class Register</h1>
  <div class="no-print d-flex gap-2">
    <form method="get" class="d-flex gap-2">
      <select name="class_id" class="form-select" onchange="this.form.submit()" aria-label="Select class">
        <?php foreach ($classes as $c): ?>
          <option value="<?= $c['id'] ?>" <?= $c['id'] == $classId ? 'selected' : '' ?>>
            <?= e($c['name']) ?> (<?= e($c['academic_year']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </form>
    <button class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
    <?php if ($isAdmin && $class): ?>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#studentModal" id="btnAdd">
        <i class="bi bi-person-plus"></i> Add student
      </button>
    <?php endif; ?>
  </div>
</div>

<?php if (!$class): ?>
  <div class="alert alert-warning">
    <?= $isAdmin ? 'No class exists yet. Create one in <a href="admin_setup.php">Setup</a>.'
                 : 'No class has been assigned to you yet. Please contact the administrator.' ?>
  </div>
<?php else: ?>

<div class="row g-3 mb-3">
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header">Class details</div>
      <div class="card-body">
        <h2 class="h5"><?= e($class['name']) ?></h2>
        <p class="text-muted mb-1">Academic year: <?= e($class['academic_year']) ?></p>
        <p class="mb-0">Students: <strong><?= count($students) ?></strong></p>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header">Subjects &amp; teachers</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
          <thead><tr><th>Code</th><th>Subject</th><th>Teacher</th></tr></thead>
          <tbody>
          <?php foreach ($subjects as $s): ?>
            <tr><td><?= e($s['code']) ?></td><td><?= e($s['name']) ?></td><td><?= e($s['teacher']) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$subjects): ?><tr><td colspan="3" class="text-muted">No subjects assigned yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span>Students</span>
    <input type="search" class="form-control form-control-sm no-print" style="max-width:260px"
           placeholder="Search name, roll, email..." data-filter-table="#registerTable">
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="registerTable">
      <thead>
        <tr><th>Roll</th><th>Enrollment no</th><th>Name</th><th>Email</th><th style="min-width:150px">Overall attendance</th>
            <th>Status</th><?php if ($isAdmin): ?><th class="no-print text-end">Actions</th><?php endif; ?></tr>
      </thead>
      <tbody>
      <?php foreach ($students as $s):
          $p = pct($s['attended'], $s['total']);
          $color = pct_color($p, $min, $s['total'] > 0);
      ?>
        <tr class="<?= $s['is_active'] ? '' : 'text-muted' ?>">
          <td><?= (int)$s['roll_no'] ?></td>
          <td><?= e($s['enrollment_no']) ?></td>
          <td><?= e($s['name']) ?></td>
          <td><?= e($s['email']) ?></td>
          <td>
            <?php if ($s['total'] > 0): ?>
              <div class="progress pct-bar"><div class="progress-bar bg-<?= $color ?>" style="width:<?= $p ?>%"><?= $p ?>%</div></div>
            <?php else: ?><span class="text-muted small">No lectures yet</span><?php endif; ?>
          </td>
          <td><?= $s['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?></td>
          <?php if ($isAdmin): ?>
          <td class="no-print text-end text-nowrap">
            <button class="btn btn-sm btn-outline-primary btn-edit" data-bs-toggle="modal" data-bs-target="#studentModal"
                    data-id="<?= $s['id'] ?>" data-name="<?= e($s['name']) ?>" data-email="<?= e($s['email']) ?>"
                    data-roll="<?= (int)$s['roll_no'] ?>" data-enr="<?= e($s['enrollment_no']) ?>">
              <i class="bi bi-pencil"></i>
            </button>
            <form method="post" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_student">
              <input type="hidden" name="class_id" value="<?= $classId ?>">
              <input type="hidden" name="student_id" value="<?= $s['id'] ?>">
              <button class="btn btn-sm btn-outline-<?= $s['is_active'] ? 'danger' : 'success' ?>"
                      data-confirm="<?= $s['is_active'] ? 'Disable this student?' : 'Enable this student?' ?>">
                <i class="bi bi-<?= $s['is_active'] ? 'person-dash' : 'person-check' ?>"></i>
              </button>
            </form>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      <?php if (!$students): ?><tr><td colspan="7" class="text-center text-muted py-4">No students in this class yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($isAdmin): ?>
<!-- Add / Edit student modal (one form used for both) -->
<div class="modal fade" id="studentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content needs-validation" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="fAction" value="add_student">
      <input type="hidden" name="class_id" value="<?= $classId ?>">
      <input type="hidden" name="student_id" id="fId" value="">
      <div class="modal-header">
        <h5 class="modal-title" id="modalTitle">Add student</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Full name</label>
          <input type="text" name="name" id="fName" class="form-control" required minlength="2" maxlength="100">
          <div class="invalid-feedback">Enter the student's name (2-100 characters).</div>
        </div>
        <div class="mb-3">
          <label class="form-label">Email (login id)</label>
          <input type="email" name="email" id="fEmail" class="form-control" required maxlength="150">
          <div class="invalid-feedback">Enter a valid email.</div>
        </div>
        <div class="row">
          <div class="col-6 mb-3">
            <label class="form-label">Roll no</label>
            <input type="number" name="roll_no" id="fRoll" class="form-control" required min="1" max="9999">
            <div class="invalid-feedback">Roll number 1-9999.</div>
          </div>
          <div class="col-6 mb-3">
            <label class="form-label">Enrollment no</label>
            <input type="text" name="enrollment_no" id="fEnr" class="form-control" required
                   pattern="[A-Za-z0-9/\-]{4,30}" maxlength="30">
            <div class="invalid-feedback">4-30 letters, digits, / or -.</div>
          </div>
        </div>
        <div class="mb-1">
          <label class="form-label">Password <span class="text-muted small" id="passHint"></span></label>
          <input type="password" name="password" id="fPass" class="form-control" minlength="6" maxlength="72" required>
          <div class="invalid-feedback">Minimum 6 characters.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<?php
// small script: fill the modal for "Add" or "Edit"
$pageScript = <<<'JS'
(function () {
  var $ = function (id) { return document.getElementById(id); };
  // Add button: clear the form and switch to "add" mode
  $('btnAdd').addEventListener('click', function () {
    $('fAction').value = 'add_student'; $('fId').value = '';
    $('modalTitle').textContent = 'Add student';
    ['fName','fEmail','fRoll','fEnr','fPass'].forEach(function (i) { $(i).value = ''; });
    $('fPass').required = true; $('passHint').textContent = '';
  });
  // Edit buttons: copy the row data (data-* attributes) into the form
  document.querySelectorAll('.btn-edit').forEach(function (b) {
    b.addEventListener('click', function () {
      $('fAction').value = 'edit_student'; $('fId').value = b.dataset.id;
      $('modalTitle').textContent = 'Edit student';
      $('fName').value = b.dataset.name; $('fEmail').value = b.dataset.email;
      $('fRoll').value = b.dataset.roll; $('fEnr').value = b.dataset.enr; $('fPass').value = '';
      $('fPass').required = false; $('passHint').textContent = '(leave empty to keep the old password)';
    });
  });
})();
JS;
endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
