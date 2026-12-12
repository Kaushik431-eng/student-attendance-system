<?php
/**
 * dashboard.php - FEATURE 5: Admin - Attendance Dashboard
 * Totals, overall %, charts (subject-wise, last 14 days), lectures not yet marked today,
 * and the list of students whose overall attendance is below the minimum (with CSV export).
 */
require_once __DIR__ . '/includes/auth.php';
$user = require_login(['admin']);
$pdo  = db();
$min  = min_percent();
$today = date('Y-m-d');

// ---------- top counters ----------
$cnt = $pdo->query("SELECT
        (SELECT COUNT(*) FROM students s JOIN users u ON u.id = s.user_id WHERE u.is_active = 1) AS students,
        (SELECT COUNT(*) FROM users WHERE role = 'teacher' AND is_active = 1) AS teachers,
        (SELECT COUNT(*) FROM classes) AS classes,
        (SELECT COUNT(*) FROM attendance_sessions WHERE attendance_date = CURDATE()) AS today_sessions")->fetch();
$tot = $pdo->query("SELECT COUNT(*) AS total, COALESCE(SUM(status <> 'absent'), 0) AS attended FROM attendance")->fetch();
$overall = pct($tot['attended'], $tot['total']);

// ---------- student x subject numbers (optionally one class) ----------
$classes = $pdo->query("SELECT id, name, academic_year FROM classes ORDER BY name")->fetchAll();
$classId = (int)($_GET['class_id'] ?? 0);
$sql = "SELECT s.id AS student_id, s.roll_no, u.name, c.name AS class_name, sub.code AS subject_code,
               COUNT(a.id) AS total, SUM(a.status <> 'absent') AS attended
        FROM attendance a
        JOIN students s ON s.id = a.student_id
        JOIN users u ON u.id = s.user_id AND u.is_active = 1
        JOIN classes c ON c.id = s.class_id
        JOIN attendance_sessions ss ON ss.id = a.session_id
        JOIN subjects sub ON sub.id = ss.subject_id";
$params = [];
if ($classId) { $sql .= " WHERE s.class_id = ?"; $params[] = $classId; }
$sql .= " GROUP BY s.id, s.roll_no, u.name, c.name, sub.id, sub.code";
$st = $pdo->prepare($sql);
$st->execute($params);

$stu = [];
foreach ($st->fetchAll() as $r) {
    $id = $r['student_id'];
    $stu[$id] ??= ['roll' => $r['roll_no'], 'name' => $r['name'], 'class' => $r['class_name'],
                   'total' => 0, 'attended' => 0, 'weak' => []];
    $stu[$id]['total']    += $r['total'];
    $stu[$id]['attended'] += $r['attended'];
    if (pct($r['attended'], $r['total']) < $min) {
        $stu[$id]['weak'][] = $r['subject_code'] . ' ' . pct($r['attended'], $r['total']) . '%';
    }
}
$defaulters = [];
foreach ($stu as $id => $s) {
    $s['pct'] = pct($s['attended'], $s['total']);
    if ($s['pct'] < $min) $defaulters[] = $s;
}
usort($defaulters, fn($a, $b) => $a['pct'] <=> $b['pct']);          // worst first

// ---------- CSV export of defaulters ----------
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="students_below_minimum_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Class', 'Roll', 'Name', 'Lectures', 'Attended', 'Overall %', 'Subjects below minimum']);
    foreach ($defaulters as $d) {
        fputcsv($out, [$d['class'], $d['roll'], $d['name'], $d['total'], $d['attended'], $d['pct'], implode('; ', $d['weak'])]);
    }
    fclose($out);
    exit;
}

// ---------- chart data ----------
$subjectStats = $pdo->query(
    "SELECT sub.name, ROUND(100 * SUM(a.status <> 'absent') / COUNT(*), 1) AS p
     FROM attendance a JOIN attendance_sessions ss ON ss.id = a.session_id JOIN subjects sub ON sub.id = ss.subject_id
     GROUP BY sub.id, sub.name ORDER BY sub.name")->fetchAll();
$trend = $pdo->query(
    "SELECT ss.attendance_date AS d, ROUND(100 * SUM(a.status <> 'absent') / COUNT(*), 1) AS p
     FROM attendance a JOIN attendance_sessions ss ON ss.id = a.session_id
     WHERE ss.attendance_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
     GROUP BY ss.attendance_date ORDER BY ss.attendance_date")->fetchAll();

// ---------- lectures of today that are still not marked ----------
$st = $pdo->prepare("SELECT c.name AS class_name, sub.name AS subject_name, t.name AS teacher
                     FROM teaching_assignments ta
                     JOIN classes c ON c.id = ta.class_id JOIN subjects sub ON sub.id = ta.subject_id
                     JOIN users t ON t.id = ta.teacher_id
                     WHERE NOT EXISTS (SELECT 1 FROM attendance_sessions ss
                                       WHERE ss.class_id = ta.class_id AND ss.subject_id = ta.subject_id AND ss.attendance_date = ?)
                     ORDER BY c.name, sub.name");
$st->execute([$today]);
$pending = $st->fetchAll();

$useChart  = true;
$pageTitle = 'Attendance Dashboard';
$pageScript = 'var SUBJECTS=' . json_encode($subjectStats) . ', TREND=' . json_encode($trend) . ', MIN=' . json_encode($min) . ';' . <<<'JS'

(function () {
  var line = { type: 'line', borderColor: '#dc3545', borderDash: [6, 4], pointRadius: 0 };
  new Chart(document.getElementById('subjChart'), {
    type: 'bar',
    data: { labels: SUBJECTS.map(function (x) { return x.name; }),
            datasets: [{ label: 'Average attendance %', data: SUBJECTS.map(function (x) { return +x.p; }),
                         backgroundColor: SUBJECTS.map(function (x) { return +x.p < MIN ? '#dc3545' : '#457b9d'; }) }] },
    options: { plugins: { legend: { display: false } }, scales: { y: { min: 0, max: 100 } } }
  });
  new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: { labels: TREND.map(function (x) { return x.d; }),
            datasets: [{ label: 'Attendance %', data: TREND.map(function (x) { return +x.p; }), borderColor: '#1d3557',
                         backgroundColor: 'rgba(69,123,157,.15)', fill: true, tension: .3 }] },
    options: { plugins: { legend: { display: false } }, scales: { y: { min: 0, max: 100 } } }
  });
})();
JS;
include __DIR__ . '/includes/header.php';

$cards = [
    ['Students', $cnt['students'], 'people', 'primary'],
    ['Teachers', $cnt['teachers'], 'person-workspace', 'info'],
    ['Overall attendance', $overall . '%', 'graph-up', pct_color($overall, $min, $tot['total'] > 0)],
    ['Below ' . $min . '%', count($defaulters), 'exclamation-triangle', 'danger'],
    ['Lectures marked today', $cnt['today_sessions'], 'check2-circle', 'success'],
];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h1 class="h4 mb-0"><i class="bi bi-speedometer2 me-2"></i>Attendance Dashboard</h1>
  <form method="get" class="d-flex gap-2">
    <select name="class_id" class="form-select" onchange="this.form.submit()">
      <option value="0">All classes</option>
      <?php foreach ($classes as $c): ?>
        <option value="<?= $c['id'] ?>" <?= $c['id'] == $classId ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>
</div>

<div class="row g-3 mb-3">
  <?php foreach ($cards as [$label, $value, $icon, $color]): ?>
  <div class="col-6 col-lg">
    <div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
      <span class="stat-icon bg-<?= $color ?>-subtle text-<?= $color ?>"><i class="bi bi-<?= $icon ?>"></i></span>
      <div><div class="stat-value"><?= e($value) ?></div><div class="stat-label"><?= e($label) ?></div></div>
    </div></div>
  </div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Subject-wise average (red = below <?= e($min) ?>%)</div>
    <div class="card-body"><canvas id="subjChart" height="200"></canvas></div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-header">Daily attendance - last 14 days</div>
    <div class="card-body"><canvas id="trendChart" height="200"></canvas></div></div></div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span>Students below <?= e($min) ?>% overall (<?= count($defaulters) ?>)</span>
        <a class="btn btn-sm btn-outline-success no-print" href="?export=1&class_id=<?= $classId ?>"><i class="bi bi-filetype-csv"></i> Export</a>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead><tr><th>Class</th><th>Roll</th><th>Name</th><th>Attended</th><th>Overall</th><th>Subjects below minimum</th></tr></thead>
          <tbody>
          <?php foreach ($defaulters as $d): $critical = $d['pct'] < $min - 15; ?>
            <tr>
              <td><?= e($d['class']) ?></td><td><?= (int)$d['roll'] ?></td><td><?= e($d['name']) ?></td>
              <td><?= $d['attended'] ?>/<?= $d['total'] ?></td>
              <td><span class="badge text-bg-<?= $critical ? 'danger' : 'warning' ?>"><?= $d['pct'] ?>%</span></td>
              <td><?php foreach ($d['weak'] as $w): ?><span class="badge text-bg-light border me-1"><?= e($w) ?></span><?php endforeach; ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$defaulters): ?><tr><td colspan="6" class="text-center text-success py-4">
            <i class="bi bi-emoji-smile"></i> Everyone is at or above the minimum.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header">Not marked yet today (<?= count($pending) ?>)</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($pending as $p): ?>
          <li class="list-group-item small"><strong><?= e($p['class_name']) ?></strong> &middot; <?= e($p['subject_name']) ?>
            <div class="text-muted"><?= e($p['teacher']) ?></div></li>
        <?php endforeach; ?>
        <?php if (!$pending): ?><li class="list-group-item text-success small">All lectures are marked for today.</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
