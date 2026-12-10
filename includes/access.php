<?php
/**
 * Session, Role-Based Access Control, Validation & Security Helpers
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined('BASE_URL')) {
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])) : '';
    $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $rel = substr($appRoot, strlen($docRoot));
        define('BASE_URL', rtrim($rel, '/'));
    } else {
        define('BASE_URL', '/Team_B_Complete_Project');
    }
}

$roles = [
    1 => "Administrator",
    2 => "Academic Staff",
    3 => "Teacher",
    4 => "Accountant",
    5 => "Staff Manager",
    6 => "Support Staff"
];

/**
 * HTML-escape helper to prevent XSS.
 */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate or return CSRF token for current session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render hidden CSRF input field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Validate submitted CSRF token on POST requests.
 */
function verify_csrf(): bool
{
    $submitted = $_POST['csrf_token'] ?? '';
    return isset($_SESSION['csrf_token']) && is_string($submitted) && hash_equals($_SESSION['csrf_token'], $submitted);
}

/**
 * Validate YYYY-MM-DD date string.
 */
function is_valid_date(?string $date): bool
{
    if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $parts = explode('-', $date);
    return checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0]);
}

/**
 * Validate YYYY-MM month string.
 */
function is_valid_month(?string $month): bool
{
    if (!$month || !preg_match('/^\d{4}-\d{2}$/', $month)) {
        return false;
    }
    $parts = explode('-', $month);
    $m = (int)$parts[1];
    return $m >= 1 && $m <= 12;
}

/**
 * Require authenticated user session.
 */
function checkLogin(): void
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . BASE_URL . "/login.php");
        exit;
    }
}

/**
 * Require user to hold one of the allowed role IDs.
 */
function checkRole(array $allowedRoles): void
{
    checkLogin();
    $userRoleId = (int)($_SESSION['role_id'] ?? 0);
    if (!in_array($userRoleId, $allowedRoles, true)) {
        http_response_code(403);
        $pageTitle = "Access Denied";
        $pageSubtitle = "Role permission check";
        $activePage = "";
        require __DIR__ . '/header.php';
        echo '<div class="card" style="max-width:600px;margin:30px auto;text-align:center;">';
        echo '<h2 style="color:#c0392b;margin-top:0;">Access Denied (403)</h2>';
        echo '<p>Your current role (<strong>' . e($_SESSION['role_name'] ?? 'User') . '</strong>) does not have permission to access this module.</p>';
        echo '<a href="' . e(BASE_URL) . '/index.php" class="btn btn-primary" style="margin-top:12px;">Back to Dashboard</a>';
        echo '</div>';
        require __DIR__ . '/footer.php';
        exit;
    }
}

/**
 * Check if current user has any of the listed roles (for UI menu visibility).
 */
function hasRole(array $allowedRoles): bool
{
    $userRoleId = (int)($_SESSION['role_id'] ?? 0);
    return in_array($userRoleId, $allowedRoles, true);
}

/**
 * Output CSV download with UTF-8 BOM.
 */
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
?>
