<?php
/**
 * KPI DEPARTEMEN WAHDAH ISLAMIYAH - DATABASE CONFIGURATION
 * Sesuaikan kredensial di bawah ini dengan database cPanel Anda.
 */

// Aktifkan CORS (Cross-Origin Resource Sharing)
$allowedOrigins = [
    'https://kpidepartemenwim.vercel.app',
];
$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($requestOrigin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $requestOrigin");
    header("Vary: Origin");
}
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Content-Type: application/json; charset=UTF-8");

// Tangani Preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Konfigurasi Koneksi Database
$DB_HOST = 'localhost';
$DB_NAME = 'rafly792_kpi';     // Database Anda di diskon.com
$DB_USER = 'rafly792_user';    // User database Anda di diskon.com
$DB_PASS = 'MASUKKAN_PASSWORD_USER_DATABASE_ANDA_DISINI'; // Masukkan password user rafly792_user
$DB_CHARSET = 'utf8mb4';

// Folder Penyimpanan File Upload (LPJ)
define('UPLOAD_DIR', __DIR__ . '/uploads/lpj/');
// URL dasar untuk mengakses file LPJ yang diunggah
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
    || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
$protocol = $isHttps ? "https://" : "http://";
$hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php');
$cleanScriptDir = ($scriptDir === '/' || $scriptDir === '\\' || $scriptDir === '.') ? '' : rtrim(str_replace('\\', '/', $scriptDir), '/');
$baseUploadUrl = $protocol . $hostName . $cleanScriptDir . '/uploads/lpj/';
define('UPLOAD_BASE_URL', $baseUploadUrl);

$dsn = "mysql:host={$DB_HOST};dbname={$DB_NAME};charset={$DB_CHARSET}";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
} catch (\PDOException $e) {
    error_log('[KPI API] Koneksi database gagal: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Layanan database sedang tidak tersedia. Silakan coba lagi nanti.'
    ]);
    exit();
}
