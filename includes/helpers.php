<?php
/**
 * helpers.php - small reusable functions used by every page.
 */

/** Escape text before printing it in HTML (prevents XSS). */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** Send the browser to another page and stop the script. */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/* ---------------- CSRF protection ---------------- */

/** Create (once per session) a random token that every POST form must send back. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Hidden input to place inside every POST form. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Stop the request if the token is missing or wrong. */
function csrf_verify(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(419);
        die('Your form expired or is invalid. Please go back, reload the page and try again.');
    }
}

/* ---------------- flash messages (shown once after redirect) ---------------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function take_flash(): array
{
    $all = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $all;
}

/* ---------------- settings & maths ---------------- */

/** Read the minimum required attendance percentage from the settings table. */
function min_percent(): float
{
    static $min = null;
    if ($min === null) {
        $st  = db()->prepare("SELECT setting_value FROM settings WHERE setting_key = 'min_attendance_percent'");
        $st->execute();
        $val = $st->fetchColumn();
        $min = ($val !== false) ? (float)$val : 75.0;
    }
    return $min;
}

/** attended / total as a percentage with 2 decimals (0 when there are no lectures). */
function pct($attended, $total): float
{
    return $total > 0 ? round(((float)$attended * 100) / (float)$total, 2) : 0.0;
}

/** Bootstrap colour name for a percentage: green OK, yellow near limit, red below. */
function pct_color(float $pct, float $min, bool $hasData = true): string
{
    if (!$hasData) return 'secondary';
    if ($pct < $min)        return 'danger';
    if ($pct < $min + 5)    return 'warning';
    return 'success';
}

/**
 * How many consecutive lectures must be attended to reach the minimum,
 * or (if already above) how many can still be missed.
 * Returns ['need' => int] or ['can_miss' => int].
 */
function attendance_advice(int $attended, int $total, float $min): array
{
    if ($total === 0) return ['need' => 0];
    if ($min >= 100)  return pct($attended, $total) >= 100 ? ['can_miss' => 0] : ['need' => PHP_INT_MAX];
    if (($attended * 100) / $total < $min) {
        // (attended + x) / (total + x) >= min/100  ->  x >= (min*total - 100*attended) / (100 - min)
        return ['need' => (int)ceil(($min * $total - 100 * $attended) / (100 - $min))];
    }
    // attended / (total + y) >= min/100  ->  y <= 100*attended/min - total
    return ['can_miss' => max(0, (int)floor((100 * $attended) / $min - $total))];
}

/* ---------------- validation helpers ---------------- */

/** True only for a real calendar date written as YYYY-MM-DD. */
function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

/** Human friendly date, e.g. 11 Dec 2026. */
function fmt_date(string $d): string
{
    return date('d M Y', strtotime($d));
}

/**
 * Class + subject pairs the user may work with.
 * Admin sees every assignment; a teacher sees only his own.
 */
function assignments_for_user(PDO $pdo, array $user): array
{
    $sql = "SELECT ta.class_id, ta.subject_id, ta.teacher_id,
                   c.name AS class_name, c.academic_year,
                   s.code AS subject_code, s.name AS subject_name,
                   t.name AS teacher_name
            FROM teaching_assignments ta
            JOIN classes  c ON c.id = ta.class_id
            JOIN subjects s ON s.id = ta.subject_id
            JOIN users    t ON t.id = ta.teacher_id";
    $params = [];
    if ($user['role'] === 'teacher') {
        $sql .= " WHERE ta.teacher_id = ?";
        $params[] = $user['id'];
    }
    $sql .= " ORDER BY c.name, s.name";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Classes the user may open (all for admin, only taught classes for a teacher). */
function classes_for_user(PDO $pdo, array $user): array
{
    if ($user['role'] === 'admin') {
        return $pdo->query("SELECT id, name, academic_year FROM classes ORDER BY name")->fetchAll();
    }
    $st = $pdo->prepare("SELECT DISTINCT c.id, c.name, c.academic_year
                         FROM classes c JOIN teaching_assignments ta ON ta.class_id = c.id
                         WHERE ta.teacher_id = ? ORDER BY c.name");
    $st->execute([$user['id']]);
    return $st->fetchAll();
}
