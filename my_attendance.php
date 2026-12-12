<?php
/**
 * my_attendance.php - FEATURE 4: Student - My Attendance
 * A student sees ONLY his own data: overall %, subject-wise %, a warning when below the
 * minimum, how many lectures are needed to recover (or can still be missed), and a log.
 * Security: the student id always comes from the session, never from the URL.
 */
require_once __DIR__ . '/includes/auth.php';
$user = require_login(['student']);
$pdo  = db();
$min  = min_percent();
$studentId = $user['student_id'];

// student + class info
$st = $pdo->prepare("SELECT s.roll_no, s.enrollment_no, c.id AS class_id, c.name AS class_name, c.academic_year
                     FROM students s JOIN classes c ON c.id = s.class_id WHERE s.id = ?");
$st->execute([$studentId]);
$me = $st->fetch();
if (!$me) {
    $pageTitle = 'My Attendance';
    include __DIR__ . '/includes/header.php';
    echo '<div class="alert alert-warning">Your student profile is not set up. Please contact the administrator.</div>';
    include __DIR__ . '/includes/footer.php';
    exit;
}

// optional date filter (validated)
$from = trim($_GET['from'] ?? ''); $to = trim($_GET['to'] ?? '');
$errors = [];
if ($from !== '' && !valid_date($from)) { $errors[] = 'The "from" date is not valid.'; $from = ''; }
if ($to   !== '' && !valid_date($to))   { $errors[] = 'The "to" date is not valid.';   $to = ''; }
if ($from !== '' && $to !== '' && $from > $to) { $errors[] = '"From" date cannot be after "to" date.'; $from = $to = ''; }

$dateSql = ''; $dateParams = [];
if ($from !== '') { $dateSql .= ' AND ss.attendance_date >= ?'; $dateParams[] = $from; }
if ($to   !== '') { $dateSql .= ' AND ss.attendance_date <= ?'; $dateParams[] = $to; }

// subject-wise totals (every subject of my class is listed, even with zero lectures)
$st = $pdo->prepare("SELECT sub.id, sub.code, sub.name, t.name AS teacher,
                            COUNT(a.id) AS total,
                            COALESCE(SUM(a.status = 'present'), 0) AS present,
                            COALESCE(SUM(a.status = 'late'), 0)    AS late,
                            COALESCE(SUM(a.status = 'absent'), 0)  AS absent
                     FROM teaching_assignments ta
                     JOIN subjects sub ON sub.id = ta.subject_id
                     JOIN users t ON t.id = ta.teacher_id
                     LEFT JOIN attendance_sessions ss ON ss.class_id = ta.class_id AND ss.subject_id = ta.subject_id $dateSql
                     LEFT JOIN attendance a ON a.session_id = ss.id AND a.student_id = ?
                     WHERE ta.class_id = ?
                     GROUP BY sub.id, sub.code, sub.name, t.name ORDER BY sub.name");
$st->execute(array_merge($dateParams, [$studentId, $me['class_id']]));
$subjects = $st->fetchAll();

$totAll = $attAll = $absAll = 0;
foreach ($subjects as &$s) {
    $s['attended'] = $s['present'] + $s['late'];
    $s['pct']      = pct($s['attended'], $s['total']);
    $totAll += $s['total']; $attAll += $s['attended']; $absAll += $s['absent'];
}
unset($s);
$overall = pct($attAll, $totAll);
$advice  = attendance_advice((int)$attAll, (int)$totAll, $min);
$overallColor = pct_color($overall, $min, $totAll > 0);

// recent log (last 30 records in range)
$logSub = (int)($_GET['subject_id'] ?? 0);
$sql = "SELECT ss.attendance_date, sub.name AS subject, a.status, a.remark
        FROM attendance a
        JOIN attendance_sessions ss ON ss.id = a.session_id
        JOIN subjects sub ON sub.id = ss.subject_id
        WHERE a.student_id = ? $dateSql";
$params = array_merge([$studentId], $dateParams);
if ($logSub) { $sql .= ' AND sub.id = ?'; $params[] = $logSub; }
$sql .= ' ORDER BY ss.attendance_date DESC, sub.name LIMIT 30';
$st = $pdo->prepare($sql);
$st->execute($params);
$log = $st->fetchAll();

$pageTitle = 'My Attendance';
include __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h1 class="h4 mb-0"><i class="bi bi-person-check me-2"></i>My Attendance</h1>
    <div class="text-muted small"><?= e($user['name']) ?> &middot; Roll <?= (int)$me['roll_no'] ?> &middot;
      <?= e($me['enrollment_no']) ?> &middot; <?= e($me['class_name']) ?> (<?= e($me['academic_year']) ?>)</div>
  </div>
  <form method="get" class="d-flex gap-2 align-items-center no-print">
    <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>" title="From" max="<?= date('Y-m-d') ?>">
    <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>" title="To" max="<?= date('Y-m-d') ?>">
    <button class="btn btn-sm btn-primary">Filter</button>
    <a class="btn btn-sm btn-outline-secondary" href="my_attendance.php">Reset</a>
  </form>
</div>

<?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>

<?php if ($totAll === 0): ?>
  <div class="alert alert-info">No attendance has been recorded for you<?= ($from || $to) ? ' in this period' : ' yet' ?>.</div>
<?php else: ?>
  <!-- overall card + warning -->
  <div class="row g-3 mb-3">
    <div class="col-md-4">
      <div class="card stat-card h-100"><div class="card-body text-center">
        <div class="stat-label">Overall attendance</div>
        <div class="stat-value text-<?= $overallColor ?> my-2" style="font-size:3rem"><?= $overall ?>%</div>
        <div class="small text-muted"><?= $attAll ?> attended of <?= $totAll ?> lectures</div>
        <div class="small text-muted">Minimum required: <?= e($min) ?>%</div>
      </div></div>
    </div>
    <div class="col-md-8">
      <div class="card h-100"><div class="card-body d-flex flex-column justify-content-center">
        <?php if ($overall < $min): ?>
          <div class="alert alert-danger mb-0">
            <h5 class="alert-heading"><i class="bi bi-exclamation-triangle-fill me-1"></i>Your attendance is below <?= e($min) ?>%</h5>
            You must attend the next <strong><?= $advice['need'] ?></strong> lectures in a row to reach <?= e($min) ?>%.
            You may be stopped from exams if this is not improved.
          </div>
        <?php else: ?>
          <div class="alert alert-success mb-0">
            <h5 class="alert-heading"><i class="bi bi-check-circle-fill me-1"></i>You are above the minimum</h5>
            You can still miss up to <strong><?= $advice['can_miss'] ?></strong> more lectures and stay at or above <?= e($min) ?>%.
          </div>
        <?php endif; ?>
      </div></div>
    </div>
  </div>

  <!-- subject wise -->
  <div class="card mb-3">
    <div class="card-header">Subject-wise attendance</div>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Subject</th><th>Teacher</th><th>Lectures</th><th>Present</th><th>Late</th><th>Absent</th>
               <th style="min-width:170px">Attendance</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($subjects as $s): $has = $s['total'] > 0; ?>
          <tr class="<?= $has && $s['pct'] < $min ? 'row-below' : '' ?>">
            <td><?= e($s['name']) ?> <span class="text-muted small">(<?= e($s['code']) ?>)</span></td>
            <td><?= e($s['teacher']) ?></td>
            <td><?= $s['total'] ?></td><td><?= $s['present'] ?></td><td><?= $s['late'] ?></td><td><?= $s['absent'] ?></td>
            <td><?php if ($has): ?>
                <div class="progress pct-bar"><div class="progress-bar bg-<?= pct_color($s['pct'], $min) ?>" style="width:<?= $s['pct'] ?>%"><?= $s['pct'] ?>%</div></div>
                <?php else: ?><span class="text-muted small">No lectures yet</span><?php endif; ?></td>
            <td><?= !$has ? '<span class="badge text-bg-secondary">-</span>'
                  : ($s['pct'] < $min ? '<span class="badge text-bg-danger">Short</span>' : '<span class="badge text-bg-success">OK</span>') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- recent log -->
  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span>Recent records</span>
      <form method="get" class="no-print">
        <input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>">
        <select name="subject_id" class="form-select form-select-sm" onchange="this.form.submit()">
          <option value="0">All subjects</option>
          <?php foreach ($subjects as $s): ?>
            <option value="<?= $s['id'] ?>" <?= $s['id'] == $logSub ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>
    <div class="table-responsive">
      <table class="table table-sm mb-0">
        <thead><tr><th>Date</th><th>Subject</th><th>Status</th><th>Remark</th></tr></thead>
        <tbody>
        <?php foreach ($log as $l): $c = ['present' => 'success', 'late' => 'warning', 'absent' => 'danger'][$l['status']]; ?>
          <tr><td><?= e(fmt_date($l['attendance_date'])) ?></td><td><?= e($l['subject']) ?></td>
              <td><span class="badge text-bg-<?= $c ?> text-capitalize"><?= e($l['status']) ?></span></td>
              <td><?= e($l['remark'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$log): ?><tr><td colspan="4" class="text-center text-muted py-3">No records.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
