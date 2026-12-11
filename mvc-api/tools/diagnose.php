<?php
// Diagnostik mandiri — hapus setelah selesai.
// Upload ke kpi-api/tools/diagnose.php lalu buka di browser.
@ini_set('display_errors', '1');
error_reporting(E_ALL);
header('Content-Type: text/plain; charset=UTF-8');

$root = dirname(__DIR__);
echo "PHP=" . PHP_VERSION . PHP_EOL;
echo "ROOT={$root}" . PHP_EOL;
echo "SCRIPT=" . ($_SERVER['SCRIPT_FILENAME'] ?? '') . PHP_EOL . PHP_EOL;

$required = [
    'app/Core/Autoloader.php',
    'app/Core/Env.php',
    'app/Core/App.php',
    'app/Core/Request.php',
    'app/Core/Response.php',
    'app/Core/Router.php',
    'app/Core/Auth.php',
    'app/Core/Database.php',
    'app/Core/Controller.php',
    'app/Core/LegacyBridge.php',
    'app/Views/status.php',
    'config/app.php',
    'config/routes.php',
    'index.php',
    '.env',
    '.htaccess',
    'legacy/index.php',
    'legacy/config.php',
    'legacy/helpers.php',
];

$missing = [];
foreach ($required as $file) {
    $exists = is_file($root . '/' . $file);
    echo ($exists ? 'OK   ' : 'MISS ') . $file . PHP_EOL;
    if (!$exists) $missing[] = $file;
}

echo PHP_EOL . 'MISSING_COUNT=' . count($missing) . PHP_EOL;

echo PHP_EOL . "--- require config/app.php ---" . PHP_EOL;
try {
    $config = require $root . '/config/app.php';
    echo 'CONFIG_OK driver=' . ($config['db']['driver'] ?? '?')
        . ' legacy=' . (($config['legacy_api'] ?? '') === '' ? '(off)' : $config['legacy_api'])
        . PHP_EOL;
} catch (Throwable $e) {
    echo 'CONFIG_ERROR: ' . $e->getMessage() . PHP_EOL;
    echo $e->getFile() . ':' . $e->getLine() . PHP_EOL;
}

echo PHP_EOL . "--- autoload & class check ---" . PHP_EOL;
try {
    require_once $root . '/app/Core/Autoloader.php';
    \App\Core\Autoloader::register();
    foreach (['App\Core\App', 'App\Core\Response', 'App\Controllers\AuthController'] as $class) {
        echo $class . '=' . (class_exists($class) ? 'OK' : 'MISS') . PHP_EOL;
    }
} catch (Throwable $e) {
    echo 'CLASS_ERROR: ' . $e->getMessage() . PHP_EOL;
}

echo PHP_EOL . 'Selesai. HAPUS file ini setelah selesai.' . PHP_EOL;
