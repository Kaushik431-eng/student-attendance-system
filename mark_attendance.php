<?php
/**
 * mark_attendance.php - FEATURE 2: Mark Attendance
 * Teacher picks one of his class+subject pairs and a date, then marks every student
 * Present / Absent / Late. Saving again for the same class+subject+date edits the record.
 *
 * Validations: login + role, CSRF, class/subject must be assigned to the teacher,
 * valid date, no future date, teacher back-date limit, every active student must have
 * a valid status, remark max 150 characters, all inside one DB transaction.
 */
require_once __DIR__ . '/includes/auth.php';
$user = require_login(['admin', 'teacher']);
$pdo  = db();

$assignments = assignments_for_user($pdo, $user);
$today   = date('Y-m-d');
$minDate = $user['role'] === 'teacher' ? date('Y-m-d', strtotime('-' . BACKDATE_DAYS_TEACHER . ' days')) : null;

$key   = trim($_REQUEST['assignment'] ?? '');                // "classId-subjectId"
$date  = trim($_REQUEST['date'] ?? $today);
$load  = isset($_GET['load']) || $_SERVER['REQUEST_METHOD'] === 'POST';
$errors = [];
$sel = null;

// ---- find the chosen class+subject among the allowed assignments ----
if ($key !== '') {
    foreach ($assignments as $a) {
        if ($a['class_id'] . '-' . $a['subject_id'] === $key) { $sel = $a; break; }
    }
    if (!$sel && $load) $errors[] = 'You are not allowed to mark attendance for that class and subject.';
}
if ($load && $key === '') $errors[] = 'Please select a class and subject.';

// ---- validate the date ----
if ($load && $sel) {
    if (!valid_date($date))                          $errors[] = 'Enter a valid date.';
    elseif ($date > $today)                          $errors[] = 'Attendance cannot be marked for a future date.';
    elseif ($minDate && $date < $minDate)            $errors[] = 'Teachers can mark attendance only for the last ' . BACKDATE_DAYS_TEACHER . ' days. Ask the administrator for older dates.';
}

// ---- students of the class (active only) ----
$students = [];
if ($sel && !$errors) {
    $st = $pdo->prepare("SELECT s.id, s.roll_no, u.name
                         FROM students s JOIN users u ON u.id = s.user_id
                         WHERE s.class_id = ? AND u.is_active = 1 ORDER BY s.roll_no");
    $st->execute([$sel['class_id']]);
    $students = $st->fetchAll();
    if (!$students) $errors[] = 'This class has no active students.';
}

// ---- SAVE ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $statusIn = $_POST['status'] ?? [];
    $remarkIn = $_POST['remark'] ?? [];
    $allowed  = ['present', 'absent', 'late'];

    if (!$errors) {
        foreach ($students as $s) {
            $sid = $s['id'];
            if (!is_array($statusIn) || !isset($statusIn[$sid]) || !in_array($statusIn[$sid], $allowed, true)) {
                $errors[] = 'Attendance status is missing or invalid for roll no ' . $s['roll_no'] . '.';
                break;
            }
            if (isset($remarkIn[$sid]) && mb_strlen(trim((string)$remarkIn[$sid])) > 150) {
                $errors[] = 'Remark for roll no ' . $s['roll_no'] . ' is longer than 150 characters.';
                break;
            }
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            // Create the lecture row, or reuse it if this class+subject+date already exists.
            $pdo->prepare("INSERT INTO attendance_sessions (class_id, subject_id, attendance_date, marked_by)
                           VALUES (?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE marked_by = VALUES(marked_by), updated_at = CURRENT_TIMESTAMP,
                                                   id = LAST_INSERT_ID(id)")
                ->execute([$sel['class_id'], $sel['subject_id'], $date, $user['id']]);
            $sessionId = (int)$pdo->lastInsertId();

            $ins = $pdo->prepare("INSERT INTO attendance (session_id, student_id, status, remark)
                                  VALUES (?, ?, ?, ?)
                                  ON DUPLICATE KEY UPDATE status = VALUES(status), remark = VALUES(remark)");
            foreach ($students as $s) {
                $remark = trim((string)($remarkIn[$s['id']] ?? ''));
                $ins->execute([$sessionId, $s['id'], $statusIn[$s['id']], $remark === '' ? null : $remark]);
            }
            $pdo->commit();
            flash('success', 'Attendance saved for ' . $sel['class_name'] . ' - ' . $sel['subject_name'] . ' on ' . fmt_date($date) . '.');
            redirect('mark_attendance.php?load=1&assignment=' . urlencode($key) . '&date=' . urlencode($date));
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Could not save attendance. Please try again.';
        }
    }
}

// ---- existing records for that day (pre-fill the form when editing) ----
$existing = []; $isEdit = false;
if ($sel && $students && !$errors || ($sel && $students && $_SERVER['REQUEST_METHOD'] === 'POST')) {
    $st = $pdo->prepare("SELECT a.student_id, a.status, a.remark
                         FROM attendance a JOIN attendance_sessions ss ON ss.id = a.session_id
                         WHERE ss.class_id = ? AND ss.subject_id = ? AND ss.attendance_date = ?");
    $st->execute([$sel['class_id'], $sel['subject_id'], $date]);
    foreach ($st->fetchAll() as $r) $existing[$r['student_id']] = $r;
    $isEdit = !empty($existing);
}

$pageTitle = 'Mark Attendance';
include __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-3"><i class="bi bi-check2-square me-2"></i>Mark Attendance</h1>

<?php foreach ($errors as $err): ?>
  <div class="alert alert-danger py-2"><?= e($err) ?></div>
<?php endforeach; ?>

<?php if (!$assignments): ?>
  <div class="alert alert-warning">No class/subject is assigned to you yet. Please contact the administrator.</div>
<?php else: ?>

<!-- Step 1: choose class+subject and date (GET form) -->
<div class="card mb-3 no-print">
  <div class="card-body">
    <form method="get" class="row g-3 align-items-end needs-validation" novalidate>
      <input type="hidden" name="load" value="1">
      <div class="col-md-6">
        <label class="form-label">Class &amp; subject</label>
        <select name="assignment" class="form-select" required>
          <option value="">-- select --</option>
          <?php foreach ($assignments as $a): $v = $a['class_id'] . '-' . $a['subject_id']; ?>
            <option value="<?= $v ?>" <?= $v === $key ? 'selected' : '' ?>>
              <?= e($a['class_name']) ?> &middot; <?= e($a['subject_name']) ?> (<?= e($a['subject_code']) ?>)
              <?= $user['role'] === 'admin' ? ' - ' . e($a['teacher_name']) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="invalid-feedback">Select a class and subject.</div>
      </div>
      <div class="col-md-3">
        <label class="form-label">Date</label>
        <input type="date" name="date" class="form-control" value="<?= e($date) ?>" max="<?= $today ?>"
               <?= $minDate ? 'min="' . $minDate . '"' : '' ?> required>
        <div class="invalid-feedback">Pick a valid date<?= $minDate ? ' within the last ' . BACKDATE_DAYS_TEACHER . ' days' : '' ?>.</div>
      </div>
      <div class="col-md-3">
        <button class="btn btn-primary w-100" type="submit"><i class="bi bi-people"></i> Load students</button>
      </div>
    </form>
  </div>
</div>

<?php if ($sel && $students && $load): ?>
<!-- Step 2: mark each student (POST form) -->
<form method="post" id="attForm" class="needs-validation" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="assignment" value="<?= e($key) ?>">
  <input type="hidden" name="date" value="<?= e($date) ?>">

  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <?= e($sel['class_name']) ?> &middot; <?= e($sel['subject_name']) ?> &middot; <?= e(fmt_date($date)) ?>
        <?php if ($isEdit): ?><span class="badge text-bg-warning ms-2">Already marked - you are editing</span><?php endif; ?>
      </div>
      <div class="no-print btn-group btn-group-sm">
        <button type="button" class="btn btn-outline-success" id="allP">All present</button>
        <button type="button" class="btn btn-outline-danger" id="allA">All absent</button>
      </div>
    </div>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th style="width:70px">Roll</th><th>Student</th><th>Status</th><th style="min-width:200px">Remark (optional)</th></tr></thead>
        <tbody>
        <?php foreach ($students as $s):
            $cur = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['status'][$s['id']] ?? 'present')
                                                          : ($existing[$s['id']]['status'] ?? 'present');
            $rem = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['remark'][$s['id']] ?? '')
                                                          : ($existing[$s['id']]['remark'] ?? '');
        ?>
          <tr>
            <td><?= (int)$s['roll_no'] ?></td>
            <td><?= e($s['name']) ?></td>
            <td>
              <div class="btn-group att-toggle" role="group">
                <?php foreach (['present' => ['P', 'success'], 'absent' => ['A', 'danger'], 'late' => ['L', 'warning']] as $val => [$lbl, $col]): ?>
                  <input type="radio" class="btn-check" name="status[<?= $s['id'] ?>]" id="s<?= $s['id'] . $val ?>"
                         value="<?= $val ?>" <?= $cur === $val ? 'checked' : '' ?> required>
                  <label class="btn btn-outline-<?= $col ?> btn-sm" for="s<?= $s['id'] . $val ?>"><?= ucfirst($val) ?></label>
                <?php endforeach; ?>
              </div>
            </td>
            <td><input type="text" class="form-control form-control-sm" name="remark[<?= $s['id'] ?>]"
                       maxlength="150" value="<?= e($rem) ?>" placeholder="e.g. medical leave"></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="save-bar d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
      <div class="small">
        Total <strong><?= count($students) ?></strong> &middot;
        <span class="text-success">Present <strong id="cP">0</strong></span> &middot;
        <span class="text-warning">Late <strong id="cL">0</strong></span> &middot;
        <span class="text-danger">Absent <strong id="cA">0</strong></span>
      </div>
      <button class="btn btn-primary" type="submit"><i class="bi bi-save"></i> Save attendance</button>
    </div>
  </div>
</form>
<?php
$pageScript = <<<'JS'
(function () {
  // update the Present / Late / Absent counters
  function count() {
    ['present','late','absent'].forEach(function (s) {
      var n = document.querySelectorAll('input[type=radio][value=' + s + ']:checked').length;
      document.getElementById({present:'cP', late:'cL', absent:'cA'}[s]).textContent = n;
    });
  }
  // "All present" / "All absent" buttons tick every radio of that kind
  function setAll(v) {
    document.querySelectorAll('input[type=radio][value=' + v + ']').forEach(function (r) { r.checked = true; });
    count();
  }
  document.getElementById('allP').addEventListener('click', function () { setAll('present'); });
  document.getElementById('allA').addEventListener('click', function () { setAll('absent'); });
  document.querySelectorAll('#attForm input[type=radio]').forEach(function (r) { r.addEventListener('change', count); });
  count();
})();
JS;
endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
