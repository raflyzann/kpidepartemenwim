<?php

namespace App\Support;

/** Rate limit login berbasis file (kompatibel dengan backend lama). */
final class RateLimiter
{
    private static function path(string $key): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kpi_ratelimit';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return $dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }

    public static function isLocked(string $key): bool
    {
        $file = self::path($key);
        if (!is_file($file)) {
            return false;
        }
        $data = json_decode((string)@file_get_contents($file), true);
        return !empty($data['until']) && $data['until'] > time();
    }

    public static function hit(string $key, int $max, int $lockSeconds): void
    {
        $file = self::path($key);
        $data = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
        $now = time();

        if (!$data || ($now - ($data['first'] ?? 0)) > $lockSeconds) {
            $data = ['fails' => 0, 'first' => $now, 'until' => 0];
        }

        $data['fails']++;
        if ($data['fails'] >= $max) {
            $data['until'] = $now + $lockSeconds;
            $data['fails'] = 0;
            $data['first'] = $now;
        }

        @file_put_contents($file, json_encode($data), LOCK_EX);
    }

    public static function clear(string $key): void
    {
        $file = self::path($key);
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
