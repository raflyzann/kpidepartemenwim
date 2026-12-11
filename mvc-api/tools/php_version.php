<?php
// Diagnostik sementara: hapus setelah selesai.
header('Content-Type: text/plain; charset=UTF-8');
echo 'PHP_VERSION=' . PHP_VERSION . PHP_EOL;
echo 'pdo_mysql=' . (extension_loaded('pdo_mysql') ? 'YES' : 'NO') . PHP_EOL;
echo 'pdo_sqlite=' . (extension_loaded('pdo_sqlite') ? 'YES' : 'NO') . PHP_EOL;
