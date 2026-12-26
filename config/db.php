<?php

/**
 * Database & App Configuration
 * Uses basic Core PHP MySQLi (Procedural / Standard mysqli)
 * No PDO used.
 *
 * Auto-switches between Local (XAMPP) and Live (oceanhub).
 */

// Start output buffering to prevent "headers already sent" warning on redirects
if (!ob_get_level()) {
    ob_start();
}

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$httpHost = strtolower($_SERVER['HTTP_HOST'] ?? 'localhost');
// Strip port for host checks (e.g. localhost:8080)
$hostNoPort = preg_replace('/:\d+$/', '', $httpHost);

$isLocal = in_array($hostNoPort, ['localhost', '127.0.0.1', '::1'], true);
$isLive = (strpos($hostNoPort, 'oceanhub.co.in') !== false)
    || ($hostNoPort === 'root-hospital.oceanhub.co.in');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') == 443)
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || $isLive;
$scheme = $isHttps ? 'https' : 'http';

if ($isLocal) {
    // ---------- LOCAL (XAMPP) ----------
    // URL: http://localhost/roots_hospital
    define('BASE_URL', '/roots_hospital');
    define('SITE_URL', $scheme . '://' . $httpHost . '/roots_hospital/');

    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'roothospital_db');
} else {
    // ---------- LIVE ----------
    // URL: https://root-hospital.oceanhub.co.in  (domain root)
    define('BASE_URL', '');
    define('SITE_URL', $scheme . '://' . $httpHost . '/');

    define('DB_HOST', 'localhost');
    define('DB_USER', 'jrosvllq_roots_hospital');
    define('DB_PASS', 'FT21AZVVjup7r95p');
    define('DB_NAME', 'jrosvllq_roots_hospital');
}

if (!$isLocal) {
    // Live: never print PHP/SQL errors into the page. The host's ModSecurity
    // treats SQL error text in a response as a data leak and returns 403.
    $appLogDir = __DIR__ . '/../logs';
    if (!is_dir($appLogDir)) {
        @mkdir($appLogDir, 0755, true);
    }
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', $appLogDir . '/php_errors.log');
    error_reporting(E_ALL);

    // Failed queries return false (as the code expects) and are logged as warnings
    // instead of throwing a fatal mysqli_sql_exception.
    mysqli_report(MYSQLI_REPORT_ERROR);
}

$conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if (!$conn) {
    error_log('Database Connection Error: ' . mysqli_connect_error());
    die($isLocal ? "Database Connection Error: " . mysqli_connect_error() : "Database connection error. Please try again later.");
}

mysqli_set_charset($conn, "utf8mb4");

define('APP_NAME', 'Root Dental Hospital');
define('APP_SUBTITLE', 'Root Dental Hospital');
define('IS_LOCAL', $isLocal);
define('IS_LIVE', !$isLocal);

require_once __DIR__ . '/helper.php';

activity_log_boot();
