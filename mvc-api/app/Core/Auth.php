<?php

namespace App\Core;

/**
 * Auth: pusat otorisasi. Semua controller memakai helper di sini,
 * sehingga aturan role tidak bisa diubah dari browser.
 */
final class Auth
{
    public static function isAdmin(array $user): bool
    {
        $role = strtolower(trim((string)($user['role'] ?? '')));
        return in_array($role, ['admin', 'super admin', 'super_admin', 'superadmin'], true);
    }

    public static function isSuperAdmin(array $user): bool
    {
        $role = strtolower(trim((string)($user['role'] ?? '')));
        return in_array($role, ['super admin', 'super_admin', 'superadmin'], true);
    }

    /** User biasa hanya boleh mengakses departemennya sendiri. */
    public static function canAccessProker(array $user, array $proker): bool
    {
        if (self::isAdmin($user)) {
            return true;
        }
        $dept = (string)($user['id_departemen'] ?? '');
        return $dept !== '' && ($proker['id_departemen'] ?? '') === $dept;
    }

    public static function authenticate(string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        $sql = "SELECT u.* FROM user_sessions s "
             . "JOIN users u ON s.id_user = u.id_user "
             . "WHERE s.token = ? AND s.expires_at > " . Database::now() . " LIMIT 1";

        $user = Database::one($sql, [$token]);
        if (!$user || ($user['is_deleted'] ?? 'false') === 'true') {
            return null;
        }

        unset($user['pin_hash']);
        return $user;
    }

    /** Bersihkan sesi kedaluwarsa (dipanggil setelah auth berhasil). */
    public static function pruneSessions(): void
    {
        Database::run('DELETE FROM user_sessions WHERE expires_at < ' . Database::now());
    }
}
