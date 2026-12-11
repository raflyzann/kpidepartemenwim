<?php
/**
 * KONFIGURASI APLIKASI MVC
 * ------------------------
 * Sumber nilai (prioritas tertinggi ke terendah):
 *   1. Environment variable dari OS / CWP
 *   2. File .env (mvc-api/.env, atau .env di root project)
 *   3. config/local.php (kompatibilitas lama, opsional)
 *
 * Jangan taruh kredensial di kode yang di-commit. .env sudah masuk .gitignore.
 */

require_once dirname(__DIR__) . '/app/Core/Env.php';

\App\Core\Env::load([
    __DIR__ . '/../.env',          // mvc-api/.env  ← dipakai saat deploy kpi-api/
    dirname(__DIR__, 2) . '/.env', // .env di root project (opsional)
]);

// getenv() bisa mengembalikan false bila putenv() dinonaktifkan hosting.
// Fallback ke $_SERVER/$_ENV yang sudah diisi oleh Env::load().
$envRaw = static function (string $key) {
    $value = getenv($key);
    if ($value !== false) {
        return $value;
    }
    if (array_key_exists($key, $_SERVER)) {
        return (string)$_SERVER[$key];
    }
    if (array_key_exists($key, $_ENV)) {
        return (string)$_ENV[$key];
    }
    return false;
};

$env = static function (string $key, $default = null) use ($envRaw) {
    $value = $envRaw($key);
    return ($value === false || $value === '') ? $default : $value;
};

$config = [
    'app_name' => 'KPI Departemen Wahdah Islamiyah - MVC API',
    'debug' => filter_var((string)$env('KPI_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),

    'db' => [
        'driver'  => (string)$env('KPI_DB_DRIVER', 'mysql'),
        'host'    => (string)$env('KPI_DB_HOST', 'localhost'),
        'name'    => (string)$env('KPI_DB_NAME', 'rafly792_kpi'),
        'user'    => (string)$env('KPI_DB_USER', 'rafly792_user'),
        'pass'    => (string)$env('KPI_DB_PASS', ''),
        'charset' => (string)$env('KPI_DB_CHARSET', 'utf8mb4'),
        'sqlite'  => __DIR__ . '/../storage/demo.sqlite',
    ],

    'cors_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string)$env('KPI_CORS_ORIGINS', 'https://kpidepartemenwim.vercel.app'))
    ))),

    // Auto-detect backend lama: public_html/backend-cpanel/index.php
    // atau <root domain>/index.php (layout CWP Anda).
    'legacy_api' => (function () {
        $candidates = [
            __DIR__ . '/../legacy/index.php',              // salinan lama di dalam kpi-api/
            __DIR__ . '/../../backend-cpanel/index.php',   // cPanel standar
            dirname(__DIR__, 2) . '/index.php',            // root domain (layout CWP lama)
        ];
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        return $candidates[0];
    })(),

    'upload_dir'  => __DIR__ . '/../storage/uploads/lpj/',
    'upload_url'  => (function () use ($env) {
        $configured = (string)$env('KPI_UPLOAD_URL', '');
        if ($configured !== '') return $configured;
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $dir = ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');
        return ($https ? 'https://' : 'http://') . $host . $dir . '/storage/uploads/lpj/';
    })(),
];

// local.php dipakai lebih dulu agar .env/environment bisa menimpanya.
$localPath = __DIR__ . '/local.php';
if (is_file($localPath)) {
    $local = require $localPath;
    if (is_array($local)) {
        $config = array_replace_recursive($config, $local);
    }
}

// Terapkan environment (.env / OS) di atas local.php.
foreach (['driver', 'host', 'name', 'user', 'pass', 'charset'] as $field) {
    $value = $env('KPI_DB_' . strtoupper($field), null);
    if ($value !== null) {
        $config['db'][$field] = (string)$value;
    }
}

$debugEnv = $env('KPI_DEBUG', null);
if ($debugEnv !== null) {
    $config['debug'] = filter_var((string)$debugEnv, FILTER_VALIDATE_BOOLEAN);
}

$corsEnv = $env('KPI_CORS_ORIGINS', null);
if ($corsEnv !== null) {
    $config['cors_origins'] = array_values(array_filter(array_map(
        'trim',
        explode(',', (string)$corsEnv)
    )));
}

$legacyEnv = $envRaw('KPI_LEGACY_API');
if ($legacyEnv !== false && trim($legacyEnv) !== '') {
    $config['legacy_api'] = in_array(
        strtolower(trim($legacyEnv)),
        ['off', '0', 'false', 'none'],
        true
    ) ? '' : trim($legacyEnv);
}

$uploadUrlEnv = $env('KPI_UPLOAD_URL', null);
if ($uploadUrlEnv !== null) {
    $config['upload_url'] = (string)$uploadUrlEnv;
}

return $config;
