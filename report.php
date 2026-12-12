<?php
/**
 * report.php - FEATURE 3: Attendance Report
 * Class-wise report with subject-wise percentages and overall percentage.
 * Filters: class, subject, from/to date, "only below minimum". Export to CSV.
 * A teacher can only see classes/subjects assigned to him; admin sees everything.
 */
require_once __DIR__ . '/includes/auth.php';
$user = require_login(['admin', 'teacher']);
$pdo  = db();
$min  = min_percent();

$classes  = classes_for_user($pdo, $user);
$classIds = array_column($classes, 'id');
$classId  = (int)($_GET['class_id'] ?? ($classIds[0] ?? 0));
if ($classId && !in_array($classId, $classIds)) $classId = $classIds[0] ?? 0;

// subjects this user may see in the chosen class
$subjectsAll = [];
foreach (assignments_for_user($pdo, $user) as $a) {
    if ($a['class_id'] == $classId) $subjectsAll[$a['subject_id']] = $a;
}
$subjectId = (int)($_GET['subject_id'] ?? 0);
if ($subjectId && !isset($subjectsAll[$subjectId])) $subjectId = 0;
$useSubjects = $subjectId ? [$subjectId] : array_keys($subjectsAll);

// ---- filters & validation ----
$from = trim($_GET['from'] ?? '');
$to   = trim($_GET['to'] ?? '');
$onlyBelow = !empty($_GET['below']);
$errors = [];
if ($from !== '' && !valid_date($from)) { $errors[] = 'The "from" date is not valid.'; $from = ''; }
if ($to   !== '' && !valid_date($to))   { $errors[] = 'The "to" date is not valid.';   $to = ''; }
if ($from !== '' && $to !== '' && $from > $to) { $errors[] = '"From" date cannot be after "to" date.'; $from = $to = ''; }

// ---- build report rows ----
$rows = [];
if ($classId && $useSubjects) {
    $st = $pdo->prepare("SELECT s.id, s.roll_no, s.enrollment_no, u.name
                         FROM students s JOIN users u ON u.id = s.user_id
                         WHERE s.class_id = ? AND u.is_active = 1 ORDER BY s.roll_no");
    $st->execute([$classId]);
    foreach ($st->fetchAll() as $s) {
        $rows[$s['id']] = $s + ['subj' => [], 'total' => 0, 'attended' => 0, 'absent' => 0, 'late' => 0];
    }

    $in = implode(',', array_fill(0, count($useSubjects), '?'));
    $sql = "SELECT a.student_id, ss.subject_id, COUNT(*) AS total,
                   SUM(a.status <> 'absent') AS attended, SUM(a.status = 'absent') AS absent, SUM(a.status = 'late') AS late
            FROM attendance a
            JOIN attendance_sessions ss ON ss.id = a.session_id
            WHERE ss.class_id = ? AND ss.subject_id IN ($in)";
    $params = array_merge([$classId], $useSubjects);
    if ($from !== '') { $sql .= " AND ss.attendance_date >= ?"; $params[] = $from; }
    if ($to   !== '') { $sql .= " AND ss.attendance_date <= ?"; $params[] = $to; }
    $sql .= " GROUP BY a.student_id, ss.subject_id";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    foreach ($st->fetchAll() as $r) {
        if (!isset($rows[$r['student_id']])) continue;       // disabled student
        $row =& $rows[$r['student_id']];
        $row['subj'][$r['subject_id']] = ['total' => (int)$r['total'], 'attended' => (int)$r['attended']];
        $row['total']    += $r['total'];
        $row['attended'] += $r['attended'];
        $row['absent']   += $r['absent'];
        $row['late']     += $r['late'];
        unset($row);
    }
    foreach ($rows as &$row) $row['pct'] = pct($row['attended'], $row['total']);
    unset($row);
    if ($onlyBelow) $rows = array_filter($rows, fn($r) => $r['total'] > 0 && $r['pct'] < $min);
}

// summary numbers
$withData = array_filter($rows, fn($r) => $r['total'] > 0);
$belowCnt = count(array_filter($withData, fn($r) => $r['pct'] < $min));
$classAvg = $withData ? round(array_sum(array_column($withData, 'pct')) / count($withData), 2) : 0;

// ---- CSV export (must happen before any HTML is printed) ----
if (isset($_GET['export']) && !$errors && $rows !== null) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance_report_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");                                    // BOM so Excel reads UTF-8
    $head = ['Roll', 'Enrollment', 'Name'];
    foreach ($useSubjects as $sid) $head[] = $subjectsAll[$sid]['subject_code'] . ' %';
    array_push($head, 'Lectures', 'Attended', 'Absent', 'Overall %', 'Status');
    fputcsv($out, $head);
    foreach ($rows as $r) {
        $line = [$r['roll_no'], $r['enrollment_no'], $r['name']];
        foreach ($useSubjects as $sid) {
            $x = $r['subj'][$sid] ?? null;
            $line[] = $x ? pct($x['attended'], $x['total']) : '-';
        }
        $status = $r['total'] == 0 ? 'No data' : ($r['pct'] < $min ? 'Below minimum' : 'OK');
        array_push($line, $r['total'], $r['attended'], $r['absent'], $r['pct'], $status);
        fputcsv($out, $line);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Attendance Report';
include __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-3"><i class="bi bi-bar-chart-line me-2"></i>Attendance Report</h1>

<?php foreach ($errors as $err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>

<div class="card mb-3 no-print">
  <div class="card-body">
    <form method="get" class="row g-3 align-items-end">
      <div class="col-md-3">
        <label class="form-label">Class</label>
        <select name="class_id" class="form-select" onchange="this.form.subject_id.value=0; this.form.submit()">
          <?php foreach ($classes as $c): ?>
            <option value="<?= $c['id'] ?>" <?= $c['id'] == $classId ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= e($c['academic_year']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label">Subject</label>
        <select name="subject_id" class="form-select">
          <option value="0">All subjects</option>
          <?php foreach ($subjectsAll as $sid => $a): ?>
            <option value="<?= $sid ?>" <?= $sid == $subjectId ? 'selected' : '' ?>><?= e($a['subject_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2"><label class="form-label">From</label>
        <input type="date" name="from" class="form-control" value="<?= e($from) ?>" max="<?= date('Y-m-d') ?>"></div>
      <div class="col-md-2"><label class="form-label">To</label>
        <input type="date" name="to" class="form-control" value="<?= e($to) ?>" max="<?= date('Y-m-d') ?>"></div>
      <div class="col-md-2">
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" name="below" value="1" id="below" <?= $onlyBelow ? 'checked' : '' ?>>
          <label class="form-check-label" for="below">Below <?= e($min) ?>% only</label>
        </div>
      </div>
      <div class="col-12 d-flex gap-2">
        <button class="btn btn-primary"><i class="bi bi-funnel"></i> Apply</button>
        <a class="btn btn-outline-secondary" href="report.php">Reset</a>
        <button class="btn btn-outline-success ms-auto" name="export" value="1"><i class="bi bi-filetype-csv"></i> Export CSV</button>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
      </div>
    </form>
  </div>
</div>

<?php if (!$classId || !$useSubjects): ?>
  <div class="alert alert-warning">No class or subject is available for you yet.</div>
<?php else: ?>
<div class="row g-3 mb-3">
  <div class="col-sm-4"><div class="card stat-card"><div class="card-body">
    <div class="stat-label">Students listed</div><div class="stat-value"><?= count($rows) ?></div></div></div></div>
  <div class="col-sm-4"><div class="card stat-card"><div class="card-body">
    <div class="stat-label">Class average</div><div class="stat-value"><?= $classAvg ?>%</div></div></div></div>
  <div class="col-sm-4"><div class="card stat-card"><div class="card-body">
    <div class="stat-label">Below <?= e($min) ?>%</div><div class="stat-value text-danger"><?= $belowCnt ?></div></div></div></div>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Roll</th><th>Name</th>
          <?php foreach ($useSubjects as $sid): ?><th title="<?= e($subjectsAll[$sid]['subject_name']) ?>"><?= e($subjectsAll[$sid]['subject_code']) ?></th><?php endforeach; ?>
          <th>Lectures</th><th>Attended</th><th>Absent</th><th style="min-width:140px">Overall %</th><th>Status</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r):
          $has = $r['total'] > 0; $below = $has && $r['pct'] < $min; ?>
        <tr class="<?= $below ? 'row-below' : '' ?>">
          <td><?= (int)$r['roll_no'] ?></td>
          <td><?= e($r['name']) ?><div class="text-muted small"><?= e($r['enrollment_no']) ?></div></td>
          <?php foreach ($useSubjects as $sid):
              $x = $r['subj'][$sid] ?? null;
              $p = $x ? pct($x['attended'], $x['total']) : null; ?>
            <td><?php if ($x): ?><span class="badge text-bg-<?= pct_color($p, $min) ?>"><?= $p ?>%</span>
                <div class="small text-muted"><?= $x['attended'] ?>/<?= $x['total'] ?></div>
                <?php else: ?><span class="text-muted">-</span><?php endif; ?></td>
          <?php endforeach; ?>
          <td><?= $r['total'] ?></td><td><?= $r['attended'] ?></td><td><?= $r['absent'] ?></td>
          <td><?php if ($has): ?>
              <div class="progress pct-bar"><div class="progress-bar bg-<?= pct_color($r['pct'], $min) ?>" style="width:<?= $r['pct'] ?>%"><?= $r['pct'] ?>%</div></div>
              <?php else: ?><span class="text-muted small">No data</span><?php endif; ?></td>
          <td><?= !$has ? '<span class="badge text-bg-secondary">No data</span>'
                : ($below ? '<span class="badge text-bg-danger">Below minimum</span>' : '<span class="badge text-bg-success">OK</span>') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="<?= 7 + count($useSubjects) ?>" class="text-center text-muted py-4">No students match the filters.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
