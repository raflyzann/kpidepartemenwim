<?php

namespace App\Core;

/**
 * Autoloader PSR-4 sederhana: App\ → folder app/
 * Tidak bergantung Composer agar mudah di-deploy di cPanel.
 */
final class Autoloader
{
    public static function register(): void
    {
        spl_autoload_register(function (string $class): void {
            $prefix = 'App\\';
            if (strpos($class, $prefix) !== 0) {
                return;
            }

            $relative = substr($class, strlen($prefix));
            $path = dirname(__DIR__) . '/' . str_replace('\\', '/', $relative) . '.php';

            if (is_file($path)) {
                require_once $path;
            }
        });
    }
}
