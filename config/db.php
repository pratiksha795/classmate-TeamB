<?php
/**
 * ClassMate - Unified Database Configuration & Connection Singleton
 * Centralized connection for both PDO (Team A Academic) and MySQLi (Team B Finance & Staff)
 * targeting `classmate_final_db`.
 */

if (!defined('CLASSMATE_DB_HOST')) {
    define('CLASSMATE_DB_HOST', 'localhost');
    define('CLASSMATE_DB_PORT', '3306');
    define('CLASSMATE_DB_NAME', 'classmate_final_db');
    define('CLASSMATE_DB_USER', 'root');
    define('CLASSMATE_DB_PASS', '');
}

function renderDatabaseUnavailable(string $context = 'database'): void
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Database service unavailable.\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(503);
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Service Unavailable - ClassMate</title>';
    echo '<style>body{font-family:Poppins,sans-serif;background:#F4FAF9;color:#333;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}';
    echo '.box{background:#fff;border:1px solid #DCE7E5;border-radius:14px;padding:32px;max-width:460px;text-align:center;box-shadow:0 8px 24px rgba(18,59,58,0.08);}';
    echo 'h1{color:#123B3A;font-size:1.35rem;margin-bottom:10px;}p{color:#64748B;font-size:0.92rem;line-height:1.6;}</style></head><body>';
    echo '<div class="box"><h1>Database Temporarily Unavailable</h1>';
    echo '<p>ClassMate could not connect to the shared ' . htmlspecialchars($context, ENT_QUOTES, 'UTF-8') . ' service. Please ensure MySQL is running in XAMPP and try again.</p></div></body></html>';
    exit;
}

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        CLASSMATE_DB_HOST,
        CLASSMATE_DB_PORT,
        CLASSMATE_DB_NAME
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, CLASSMATE_DB_USER, CLASSMATE_DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        error_log('ClassMate PDO Connection Error: ' . $e->getMessage());
        renderDatabaseUnavailable('database');
    }
}

function getMysqli(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }

    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = @mysqli_connect(
        CLASSMATE_DB_HOST,
        CLASSMATE_DB_USER,
        CLASSMATE_DB_PASS,
        CLASSMATE_DB_NAME,
        (int) CLASSMATE_DB_PORT
    );

    if (!$conn) {
        error_log('ClassMate MySQLi Connection Error: ' . mysqli_connect_error());
        renderDatabaseUnavailable('database');
    }

    mysqli_set_charset($conn, 'utf8mb4');
    return $conn;
}

$pdo = getDB();
$conn = getMysqli();
