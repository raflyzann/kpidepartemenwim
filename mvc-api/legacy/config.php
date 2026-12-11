<?php
/**
 * KONFIGURASI BACKEND FALLBACK (salinan lama, disesuaikan dengan .env)
 * ------------------------------------------------------------------
 * File ini adalah backend lama yang dipindahkan ke dalam folder kpi-api/legacy/.
 * Kredensialnya diambil dari .env yang SAMA dengan MVC API, jadi cukup isi
 * KPI_DB_PASS sekali di kpi-api/.env.
 */

require_once dirname(__DIR__) . '/app/Core/Env.php';
\App\Core\Env::load([dirname(__DIR__) . '/.env']);

// Fallback bila putenv() dinonaktifkan hosting
$cfg = static function (string $key, string $default = '') {
    $value = getenv($key);
    if ($value === false && isset($_SERVER[$key])) $value = (string)$_SERVER[$key];
    if ($value === false && isset($_ENV[$key])) $value = (string)$_ENV[$key];
    return ($value === false || $value === '') ? $default : $value;
};

// CORS: sama seperti config/app.php
$allowedOrigins = array_values(array_filter(array_map(
    'trim',
    explode(',', $cfg('KPI_CORS_ORIGINS', 'https://kpidepartemenwim.vercel.app'))
)));
$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($requestOrigin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $requestOrigin");
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Konfigurasi koneksi database (dari .env)
$DB_HOST = $cfg('KPI_DB_HOST', 'localhost');
$DB_NAME = $cfg('KPI_DB_NAME', 'rafly792_kpi');
$DB_USER = $cfg('KPI_DB_USER', 'rafly792_user');
$DB_PASS = $cfg('KPI_DB_PASS', '');
$DB_CHARSET = $cfg('KPI_DB_CHARSET', 'utf8mb4');

// Folder penyimpanan file LPJ
define('UPLOAD_DIR', __DIR__ . '/uploads/lpj/');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
    || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
$protocol = $isHttps ? 'https://' : 'http://';
$hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php');
$cleanScriptDir = ($scriptDir === '/' || $scriptDir === '\\' || $scriptDir === '.') ? '' : rtrim(str_replace('\\', '/', $scriptDir), '/');
define('UPLOAD_BASE_URL', $protocol . $hostName . $cleanScriptDir . '/uploads/lpj/');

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
        'message' => 'Layanan database sedang tidak tersedia. Silakan coba lagi nanti.',
    ]);
    exit();
}
