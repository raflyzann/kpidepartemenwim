<?php

namespace App\Core;

/**
 * Env: pembaca file .env tanpa dependency Composer.
 *
 * Prioritas: environment variable yang sudah ada (dari OS/hosting) > .env.
 * File .env tidak boleh bisa diakses langsung dari browser (lihat .htaccess).
 */
final class Env
{
    /** @param string[] $paths */
    public static function load(array $paths): void
    {
        foreach ($paths as $path) {
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }

            $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || strpos($line, '#') === 0) {
                    continue;
                }
                if (strpos($line, 'export ') === 0) {
                    $line = trim(substr($line, 7));
                }

                $separator = strpos($line, '=');
                if ($separator === false) {
                    continue;
                }

                $key = trim(substr($line, 0, $separator));
                $value = trim(substr($line, $separator + 1));
                if ($key === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                    continue;
                }

                // Environment dari OS/hosting tidak boleh ditimpa .env.
                if (getenv($key) !== false) {
                    continue;
                }

                // Hapus tanda kutip pembungkus, lalu komentar inline (tanpa kutip).
                if (strlen($value) >= 2) {
                    $first = $value[0];
                    $last = substr($value, -1);
                    if (($first === '"' || $first === "'") && $last === $first) {
                        $value = substr($value, 1, -1);
                    } else {
                        $value = preg_replace('/\s+#.*$/', '', $value) ?? $value;
                    }
                }

                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;

                // putenv() sering dinonaktifkan di hosting bersama.
                // Nilai tetap terbaca lewat $_ENV/$_SERVER (lihat config/app.php).
                if (function_exists('putenv')) {
                    @putenv($key . '=' . $value);
                }
            }
        }
    }
}
