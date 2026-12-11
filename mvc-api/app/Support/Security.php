<?php

namespace App\Support;

/**
 * Security: fungsi kriptografi & sanitasi input milik lapisan aplikasi.
 */
final class Security
{
    private static function startsWith(string $haystack, string $needle): bool
    {
        return strpos($haystack, $needle) === 0;
    }

    public static function sanitize($data)
    {
        if (is_array($data)) {
            return array_map([self::class, 'sanitize'], $data);
        }
        return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
    }

    /** Kompatibel dengan hash lama Google Apps Script & hash SHA256 plaintext. */
    public static function verifyPassword(string $password, string $hash): bool
    {
        if ($password === '' || $hash === '') {
            return false;
        }

        if (self::startsWith($hash, '$2y$') || self::startsWith($hash, '$2a$') || self::startsWith($hash, '$argon2')) {
            return password_verify($password, $hash);
        }

        if (self::startsWith($hash, 's1$')) {
            $parts = explode('$', $hash);
            if (count($parts) === 3) {
                [$_, $salt, $expected] = $parts;
                $h = hash('sha256', $salt . ':' . $password);
                for ($i = 1; $i < 1000; $i++) {
                    $h = hash('sha256', $h . $salt);
                }
                return hash_equals($expected, $h);
            }
        }

        if (strlen($hash) === 64) {
            return hash_equals(strtolower($hash), hash('sha256', $password));
        }

        return hash_equals($hash, $password);
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public static function randomId(string $prefix): string
    {
        return $prefix . '-' . time() . '-' . bin2hex(random_bytes(3));
    }

    public static function randomPin(): string
    {
        return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
