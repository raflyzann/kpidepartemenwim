<?php
/**
 * Pemeriksa kebutuhan server untuk deploy MVC API di CWP / cPanel.
 * Upload ke public_html/kpi-api/tools/check_requirements.php lalu buka di browser.
 * HAPUS file ini setelah selesai (info environment tidak boleh dipajang).
 */
$config = require dirname(__DIR__) . '/config/app.php';
$results = [];

$check = static function (string $label, bool $ok, string $detail = '') use (&$results): void {
    $results[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
};

$phpVersion = PHP_VERSION;
$check('PHP >= 8.1', version_compare($phpVersion, '8.1', '>='), "Versi terpasang: {$phpVersion}");
$check('PDO MySQL aktif', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'OK' : 'Aktifkan pdo_mysql di CWP → PHP Configuration');

$legacy = $config['legacy_api'] ?? '';
$check('Backend legacy ditemukan', $legacy === '' || is_file($legacy), $legacy === '' ? 'Bridge dinonaktifkan (OK)' : (string)$legacy);

$upload = $config['upload_dir'] ?? '';
$check('Folder upload dapat ditulis', is_dir($upload) ? is_writable($upload) : true, (string)$upload);

$db = $config['db'] ?? [];
$check('Password database sudah diisi', !empty($db['pass']) && $db['pass'] !== 'GANTI_DENGAN_PASSWORD_DATABASE_ANDA', 'Isi di config/local.php');

if (!empty($db['pass']) && ($db['driver'] ?? 'mysql') === 'mysql' && extension_loaded('pdo_mysql')) {
    try {
        $pdo = new PDO(
            "mysql:host={$db['host']};dbname={$db['name']};charset={$db['charset']}",
            $db['user'],
            $db['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        $check('Koneksi MySQL', true, 'Tabel: ' . implode(', ', $tables));
    } catch (Throwable $e) {
        $check('Koneksi MySQL', false, $e->getMessage());
    }
}

header('Content-Type: text/html; charset=UTF-8');
echo '<!doctype html><meta charset="utf-8"><title>Check Requirements</title>';
echo '<style>body{font:14px/1.6 system-ui;max-width:760px;margin:40px auto;padding:0 16px;color:#1e293b}.ok{color:#059669}.bad{color:#dc2626}li{margin:8px 0}code{background:#f1f5f9;padding:2px 5px;border-radius:4px}</style>';
echo '<h1>Pemeriksaan Server MVC API</h1><ul>';
foreach ($results as $r) {
    echo '<li><span class="' . ($r['ok'] ? 'ok' : 'bad') . '">' . ($r['ok'] ? 'PASS' : 'FAIL') . '</span> — '
        . htmlspecialchars($r['label'], ENT_QUOTES, 'UTF-8')
        . ($r['detail'] !== '' ? ' <code>' . htmlspecialchars($r['detail'], ENT_QUOTES, 'UTF-8') . '</code>' : '')
        . '</li>';
}
echo '</ul><p style="color:#dc2626"><b>Hapus file ini setelah selesai.</b></p>';
