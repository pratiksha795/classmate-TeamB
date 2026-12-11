<?php
/**
 * ClassMate - Shared Helper Functions (Team A)
 * Escaping, URL routing, CSRF protection, PRG flash messages, ID generators, and grading policy helpers.
 */

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');
    session_start();
}
date_default_timezone_set('Asia/Kolkata');

/**
 * Escapes output safely for HTML contexts (XSS prevention).
 */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Computes the web base URL path dynamically so internal links work identically
 * under built-in PHP server root or Apache subdirectory / junction.
 */
function appBaseUrl(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    if (PHP_SAPI === 'cli') {
        $base = '';
        return $base;
    }

    $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
    $scriptFilename = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

    if ($appRoot !== '' && $scriptFilename !== '' && stripos($scriptFilename, $appRoot) === 0) {
        $relScript = substr($scriptFilename, strlen($appRoot)); // e.g. /modules/courses/index.php
        if ($relScript !== '' && str_ends_with(strtolower($scriptName), strtolower($relScript))) {
            $prefix = substr($scriptName, 0, strlen($scriptName) - strlen($relScript));
            $base = rtrim($prefix, '/');
            return $base;
        }
    }

    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    if ($appRoot !== '' && $docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
        $base = rtrim(substr($appRoot, strlen($docRoot)), '/');
        return $base;
    }

    $base = '';
    return $base;
}

/**
 * Builds an absolute URL path within the ClassMate application.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    $base = appBaseUrl();
    if ($clean === '') {
        return $base === '' ? '/' : $base . '/';
    }
    return ($base === '' ? '' : $base) . '/' . $clean;
}

/**
 * Redirects safely to an application path and terminates execution.
 */
function redirectTo(string $path): void
{
    $target = (str_starts_with($path, '/') || preg_match('/^https?:\/\//i', $path))
        ? $path
        : url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Generates or retrieves the per-session CSRF token.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Renders a hidden CSRF input field.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/**
 * Verifies submitted CSRF token against session token.
 */
function verifyCsrf(?string $submittedToken): bool
{
    if (empty($_SESSION['csrf_token']) || !is_string($submittedToken) || $submittedToken === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submittedToken);
}

/**
 * Stores flash payload in session (PRG pattern).
 */
function setFlash(
    string $type,
    string $message,
    array $errors = [],
    array $fieldErrors = [],
    array $old = [],
    string $scope = 'global'
): void {
    $_SESSION['flash'][$scope] = [
        'type'         => $type,
        'message'      => $message,
        'errors'       => $errors,
        'field_errors' => $fieldErrors,
        'old'          => $old,
    ];
}

/**
 * Consumes and returns flash payload for a given scope.
 */
function getFlash(string $scope = 'global'): array
{
    $data = $_SESSION['flash'][$scope] ?? [
        'type'         => '',
        'message'      => '',
        'errors'       => [],
        'field_errors' => [],
        'old'          => [],
    ];
    unset($_SESSION['flash'][$scope]);
    return $data;
}

function fieldErrorClass(array $fieldErrors, string $field): string
{
    return !empty($fieldErrors[$field]) ? 'input-error' : '';
}

function renderFieldError(array $fieldErrors, string $field): string
{
    if (empty($fieldErrors[$field])) {
        return '';
    }
    return '<span class="field-error">' . e($fieldErrors[$field]) . '</span>';
}

function formatDateDisplay(?string $date, string $fallback = '—'): string
{
    if (empty($date)) {
        return $fallback;
    }
    $ts = strtotime($date);
    return $ts ? date('d M Y', $ts) : $fallback;
}

function formatDateTimeDisplay(?string $dateTime, string $fallback = '—'): string
{
    if (empty($dateTime)) {
        return $fallback;
    }
    $ts = strtotime($dateTime);
    return $ts ? date('d M Y, h:i A', $ts) : $fallback;
}

function formatTimeRange(?string $startTime, ?string $endTime, ?string $fallbackTiming = ''): string
{
    if (!empty($startTime) && !empty($endTime)) {
        $s = strtotime($startTime);
        $e = strtotime($endTime);
        if ($s && $e) {
            return date('h:i A', $s) . ' - ' . date('h:i A', $e);
        }
    }
    return $fallbackTiming !== '' && $fallbackTiming !== null ? $fallbackTiming : '—';
}

function formatCurrency($amount): string
{
    return '₹ ' . number_format((float) $amount, 2);
}

function calculateStudentAge(?string $dob): ?int
{
    if (empty($dob)) {
        return null;
    }
    $dobObj = DateTime::createFromFormat('!Y-m-d', $dob);
    if (!$dobObj || $dobObj->format('Y-m-d') !== $dob) {
        return null;
    }
    $today = new DateTime('today');
    if ($dobObj > $today) {
        return null;
    }
    return (int) $dobObj->diff($today)->y;
}

function getInitials(string $name, string $fallback = 'CM'): string
{
    $parts = preg_split('/\s+/', trim($name));
    $initials = '';
    if (is_array($parts)) {
        foreach ($parts as $part) {
            if ($part !== '') {
                $initials .= strtoupper(mb_substr($part, 0, 1));
                if (mb_strlen($initials) >= 2) {
                    break;
                }
            }
        }
    }
    return $initials !== '' ? $initials : $fallback;
}

/**
 * Generates sequential codes such as CRS-001, BAT-001, INQ-001, TCH-001, TST-001.
 */
function generateSequentialCode(PDO $pdo, string $table, string $column, string $prefix, int $pad = 3): string
{
    $allowed = [
        'courses'   => 'course_code',
        'batches'   => 'batch_code',
        'inquiries' => 'inquiry_code',
        'teachers'  => 'teacher_code',
        'staff'     => 'staff_code',
        'tests'     => 'test_code',
    ];
    if (!isset($allowed[$table]) || $allowed[$table] !== $column) {
        throw new InvalidArgumentException('Unsupported sequential code target.');
    }

    $stmt = $pdo->prepare("SELECT `{$column}` FROM `{$table}` WHERE `{$column}` LIKE ?");
    $stmt->execute([$prefix . '-%']);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $maxNum = 0;
    $pattern = '/^' . preg_quote($prefix, '/') . '-(\d+)$/i';
    foreach ($rows as $code) {
        if (preg_match($pattern, (string) $code, $m)) {
            $num = (int) $m[1];
            if ($num > $maxNum) {
                $maxNum = $num;
            }
        }
    }

    $next = $maxNum + 1;
    return sprintf('%s-%0' . $pad . 'd', $prefix, $next);
}

/**
 * Generates next unique Student Code in official format `CLM-YYYY-NNNN` (e.g. CLM-2026-0001),
 * while existing legacy `STU-XXX` records continue working seamlessly alongside new records.
 */
function generateNextStudentCode(PDO $pdo, ?string $admissionDate = null): string
{
    $year = date('Y');
    if (!empty($admissionDate)) {
        $d = DateTime::createFromFormat('!Y-m-d', $admissionDate);
        if ($d && $d->format('Y-m-d') === $admissionDate) {
            $year = $d->format('Y');
        }
    }

    $prefix = 'CLM-' . $year . '-';
    $stmt = $pdo->prepare("SELECT student_code FROM students WHERE student_code LIKE ?");
    $stmt->execute([$prefix . '%']);
    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $maxSeq = 0;
    $pattern = '/^CLM-' . preg_quote($year, '/') . '-(\d+)$/i';
    foreach ($rows as $code) {
        if (preg_match($pattern, (string) $code, $m)) {
            $num = (int) $m[1];
            if ($num > $maxSeq) {
                $maxSeq = $num;
            }
        }
    }

    return sprintf('CLM-%s-%04d', $year, $maxSeq + 1);
}

function normalizeStudentCode(string $code): string
{
    return strtoupper(trim($code));
}

function isValidStudentCodeFormat(string $code): bool
{
    return (bool) preg_match('/^(CLM-\d{4}-\d{4}|STU-\d{3,})$/i', trim($code));
}

function normalizeCode(string $code): string
{
    return strtoupper(trim($code));
}

/**
 * Approved ClassMate Grading Rules (preserved from Team A Result Engine):
 * - Grade A: >= 75% (Pass)
 * - Grade B: 60% - 74.9% (Pass)
 * - Grade C: 40% - 59.9% (Pass)
 * - Grade F: < 40% (Fail)
 * - Invalid / out-of-range marks: Grade '—', Result 'Flagged'
 */
function calculateGradeAndResult(float $pct, string $validationStatus): array
{
    if ($validationStatus !== 'Valid') {
        return ['—', 'Flagged'];
    }
    if ($pct >= 75) {
        return ['A', 'Pass'];
    }
    if ($pct >= 60) {
        return ['B', 'Pass'];
    }
    if ($pct >= 40) {
        return ['C', 'Pass'];
    }
    return ['F', 'Fail'];
}

function calculateResultPercentage(int $obtained, int $total, string $validationStatus): ?float
{
    if ($validationStatus !== 'Valid' || $total <= 0 || $obtained < 0 || $obtained > $total) {
        return null;
    }
    return round(($obtained / $total) * 100, 1);
}

function enrichResultRow(array $row): array
{
    $obt = (int) ($row['obtained_marks'] ?? 0);
    $storedTot = (int) ($row['total_marks'] ?? 0);
    $authTot = (int) ($row['test_total_marks'] ?? 0);
    $tot = $authTot > 0 ? $authTot : $storedTot;

    $rawStatus = (string) ($row['validation_status'] ?? 'Invalid');
    $inRange = ($tot > 0 && $obt >= 0 && $obt <= $tot);
    $effectiveStatus = ($rawStatus === 'Valid' && $inRange) ? 'Valid' : 'Invalid';

    $pct = calculateResultPercentage($obt, $tot, $effectiveStatus);
    if ($pct === null) {
        $grade = '—';
        $resultLabel = 'Flagged';
    } else {
        [$grade, $resultLabel] = calculateGradeAndResult($pct, $effectiveStatus);
    }

    $row['obtained_int'] = $obt;
    $row['total_int'] = $tot;
    $row['stored_total_int'] = $storedTot;
    $row['total_mismatch'] = ($authTot > 0 && $storedTot > 0 && $authTot !== $storedTot);
    $row['effective_validation'] = $effectiveStatus;
    $row['percentage'] = $pct;
    $row['grade'] = $grade;
    $row['result_label'] = $resultLabel;

    return $row;
}

function calculateTestResultStats(array $enrichedRows): array
{
    $validScores = [];
    $validTotals = 0;
    $validObtained = 0;
    $passCount = 0;
    $failCount = 0;
    $flaggedCount = 0;

    foreach ($enrichedRows as $row) {
        $res = $row['result_label'] ?? 'Flagged';
        if ($res === 'Pass') {
            $passCount++;
        } elseif ($res === 'Fail') {
            $failCount++;
        } else {
            $flaggedCount++;
        }

        if (($row['effective_validation'] ?? 'Invalid') === 'Valid' && ($row['total_int'] ?? 0) > 0) {
            $validScores[] = (int) $row['obtained_int'];
            $validObtained += (int) $row['obtained_int'];
            $validTotals += (int) $row['total_int'];
        }
    }

    $validCount = count($validScores);
    $highest = null;
    $lowest = null;
    $avgScore = null;
    $avgPct = null;
    $median = null;
    $passRate = null;

    if ($validCount > 0) {
        sort($validScores, SORT_NUMERIC);
        $lowest = $validScores[0];
        $highest = $validScores[$validCount - 1];
        $avgScore = round($validObtained / $validCount, 2);
        $avgPct = $validTotals > 0 ? round(($validObtained / $validTotals) * 100, 1) : null;
        $passRate = round(($passCount / $validCount) * 100, 1);

        $mid = intdiv($validCount, 2);
        if ($validCount % 2 === 1) {
            $median = (float) $validScores[$mid];
        } else {
            $median = round(($validScores[$mid - 1] + $validScores[$mid]) / 2, 1);
        }
    }

    return [
        'total_entries' => count($enrichedRows),
        'valid_count'   => $validCount,
        'pass_count'    => $passCount,
        'fail_count'    => $failCount,
        'flagged_count' => $flaggedCount,
        'highest_score' => $highest,
        'lowest_score'  => $lowest,
        'avg_score'     => $avgScore,
        'avg_pct'       => $avgPct,
        'median_score'  => $median,
        'pass_rate'     => $passRate,
    ];
}

function calculateStudentAggregate(array $enrichedRows): array
{
    $sumObtained = 0;
    $sumTotal = 0;
    $validCount = 0;
    $passCount = 0;
    $failCount = 0;
    $flaggedCount = 0;

    foreach ($enrichedRows as $row) {
        $res = $row['result_label'] ?? 'Flagged';
        if ($res === 'Pass') {
            $passCount++;
        } elseif ($res === 'Fail') {
            $failCount++;
        } else {
            $flaggedCount++;
        }

        if (($row['effective_validation'] ?? 'Invalid') === 'Valid' && ($row['total_int'] ?? 0) > 0) {
            $validCount++;
            $sumObtained += (int) $row['obtained_int'];
            $sumTotal += (int) $row['total_int'];
        }
    }

    $overallPct = ($validCount > 0 && $sumTotal > 0) ? round(($sumObtained / $sumTotal) * 100, 1) : null;
    if ($overallPct !== null) {
        [$overallGrade, $overallResult] = calculateGradeAndResult($overallPct, 'Valid');
    } else {
        $overallGrade = '—';
        $overallResult = $flaggedCount > 0 ? 'Flagged' : '—';
    }

    return [
        'total_entries'  => count($enrichedRows),
        'valid_count'    => $validCount,
        'pass_count'     => $passCount,
        'fail_count'     => $failCount,
        'flagged_count'  => $flaggedCount,
        'sum_obtained'   => $sumObtained,
        'sum_total'      => $sumTotal,
        'overall_pct'    => $overallPct,
        'overall_grade'  => $overallGrade,
        'overall_result' => $overallResult,
    ];
}


if (!defined('BASE_URL')) {
    define('BASE_URL', appBaseUrl());
}

function csrf_token(): string
{
    return csrfToken();
}

function csrf_field(): string
{
    return csrfField();
}

function verify_csrf(): bool
{
    return verifyCsrf($_POST['csrf_token'] ?? '');
}

function is_valid_date(?string $date): bool
{
    if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $parts = explode('-', $date);
    return checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0]);
}

function is_valid_month(?string $month): bool
{
    if (!$month || !preg_match('/^\d{4}-\d{2}$/', $month)) {
        return false;
    }
    $parts = explode('-', $month);
    $m = (int)$parts[1];
    return $m >= 1 && $m <= 12;
}

function output_csv(string $filename, array $headers, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}
