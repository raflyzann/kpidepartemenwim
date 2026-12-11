<?php

namespace App\Models;

use App\Core\Database;

final class UserModel extends Model
{
    public static function findByLogin(string $identity): ?array
    {
        return self::one(
            "SELECT * FROM users WHERE LOWER(email) = ? OR LOWER(id_user) = ? LIMIT 1",
            [$identity, $identity]
        );
    }

    /** Field yang boleh dikirim ke browser. pin_hash TIDAK pernah masuk. */
    public static function publicFields(array $user): array
    {
        $allowed = ['id_user', 'nama_lengkap', 'email', 'role', 'id_departemen', 'email_notifikasi', 'is_deleted', 'created_at'];
        $safe = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $user)) {
                $safe[$field] = $user[$field];
            }
        }
        return $safe;
    }

    public static function pinHash(string $idUser): ?string
    {
        $row = self::one("SELECT pin_hash FROM users WHERE id_user = ?", [$idUser]);
        return $row['pin_hash'] ?? null;
    }

    public static function updatePinHash(string $idUser, string $hash): void
    {
        self::run("UPDATE users SET pin_hash = ? WHERE id_user = ?", [$hash, $idUser]);
    }

    public static function createSession(string $token, string $idUser, string $expiresAt): void
    {
        self::run(
            "INSERT INTO user_sessions (token, id_user, expires_at) VALUES (?, ?, ?)",
            [$token, $idUser, $expiresAt]
        );
    }

    public static function deleteSession(string $token): void
    {
        self::run("DELETE FROM user_sessions WHERE token = ?", [$token]);
    }

    public static function deleteOtherSessions(string $idUser, string $currentToken): void
    {
        self::run(
            "DELETE FROM user_sessions WHERE id_user = ? AND token <> ?",
            [$idUser, $currentToken]
        );
    }

    public static function recordLogin(array $user, string $ip, string $userAgent): void
    {
        self::run(
            "INSERT INTO login_history (id_login, id_user, nama_user, email, role, waktu_login, status, ip_address, user_agent) "
            . "VALUES (?, ?, ?, ?, ?, " . Database::now() . ", 'Login', ?, ?)",
            [
                'LOG-' . time() . '-' . bin2hex(random_bytes(2)),
                $user['id_user'],
                $user['nama_lengkap'],
                $user['email'],
                $user['role'],
                $ip,
                $userAgent,
            ]
        );
    }

    public static function recordLogout(string $idUser): void
    {
        self::run(
            "UPDATE login_history SET waktu_logout = " . Database::now() . ", status = 'Logout' "
            . "WHERE id_user = ? AND (waktu_logout = '' OR waktu_logout IS NULL) ORDER BY id DESC LIMIT 1",
            [$idUser]
        );
    }

    /** ID user aktif pada sebuah departemen (untuk notifikasi). */
    public static function idsByDepartemen(string $idDept): array
    {
        $rows = self::all(
            "SELECT id_user FROM users WHERE id_departemen = ? AND is_deleted = 'false'",
            [$idDept]
        );
        return array_column($rows, 'id_user');
    }

    /** ID semua Admin / Super Admin aktif (untuk notifikasi persetujuan). */
    public static function adminIds(): array
    {
        $rows = self::all(
            "SELECT id_user FROM users WHERE role IN ('Admin', 'Super Admin') AND is_deleted = 'false'"
        );
        return array_column($rows, 'id_user');
    }

    public static function list(array $user): array
    {
        $role = strtolower(trim((string)($user['role'] ?? '')));
        if (!in_array($role, ['admin', 'super admin', 'super_admin', 'superadmin'], true)) {
            return [];
        }
        return self::all(
            "SELECT id_user, nama_lengkap, email, role, id_departemen, email_notifikasi, is_deleted "
            . "FROM users WHERE is_deleted = 'false' ORDER BY nama_lengkap ASC"
        );
    }
}
