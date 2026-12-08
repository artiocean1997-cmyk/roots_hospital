<?php

/**
 * Database & App Configuration
 * Uses basic Core PHP MySQLi (Procedural / Standard mysqli)
 * No PDO used.
 */

// Start output buffering to prevent "headers already sent" warning on redirects
if (!ob_get_level()) {
    ob_start();
}

// Custom session save path inside roots_hospital/sessions or system temp to avoid xampp permission issues
$sessionPath = __DIR__ . '/../sessions';
if (!file_exists($sessionPath)) {
    @mkdir($sessionPath, 0777, true);
}
if (is_dir($sessionPath) && is_writable($sessionPath)) {
    session_save_path($sessionPath);
}

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$isLocal = in_array($httpHost, ['localhost', '127.0.0.1', '::1'], true)
    || strpos($httpHost, 'localhost:') === 0
    || strpos($httpHost, '127.0.0.1:') === 0;
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') == 443)
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$scheme = $isHttps ? 'https' : 'http';

if ($isLocal) {
    define('BASE_URL', '/roots_hospital');
    define('SITE_URL', $scheme . '://' . $httpHost . '/roots_hospital/');

    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'roothospital_db');
} else {
    define('BASE_URL', '');
    define('SITE_URL', $scheme . '://' . $httpHost . '/');

    define('DB_HOST', 'localhost');
    define('DB_USER', 'LIVE_DB_USER');
    define('DB_PASS', 'LIVE_DB_PASS');
    define('DB_NAME', 'LIVE_DB_NAME');
}

$conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if (!$conn) {
    die("Database Connection Error: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");

define('APP_NAME', 'Root Dental Hospital');
define('APP_SUBTITLE', 'Root Dental Hospital');


require_once __DIR__ . '/helper.php';
