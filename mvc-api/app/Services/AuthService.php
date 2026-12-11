<?php

namespace App\Services;

use App\Core\Database;
use App\Models\LogModel;
use App\Models\UserModel;
use App\Support\RateLimiter;
use App\Support\Security;

/** AuthService: seluruh logika autentikasi ada di server. */
final class AuthService
{
    public static function login(string $email, string $pin, string $ip, string $userAgent): array
    {
        $email = strtolower(trim($email));
        $pin = trim($pin);
        $lockedMessage = 'Terlalu banyak percobaan login gagal. Silakan coba lagi dalam 15 menit.';

        if ($email === '' || $pin === '') {
            return ['success' => false, 'message' => 'Email/Username dan Password tidak boleh kosong'];
        }

        $ipKey = 'ip_' . $ip;
        $userKey = 'user_' . $email;
        if (RateLimiter::isLocked($ipKey) || RateLimiter::isLocked($userKey)) {
            return ['success' => false, 'message' => $lockedMessage];
        }

        $user = UserModel::findByLogin($email);
        $hash = $user ? UserModel::pinHash((string)$user['id_user']) : null;
        $passwordOk = $user !== null && $hash !== null && Security::verifyPassword($pin, $hash);

        if (!$passwordOk) {
            RateLimiter::hit($ipKey, 20, 900);
            RateLimiter::hit($userKey, 5, 900);
            return ['success' => false, 'message' => 'Email/Username atau Password salah'];
        }

        if (($user['is_deleted'] ?? 'false') === 'true') {
            return ['success' => false, 'message' => 'Akun tidak dapat digunakan. Hubungi admin.'];
        }

        RateLimiter::clear($userKey);

        if (strpos((string)$hash, '$2y$') !== 0 && strpos((string)$hash, '$argon2') !== 0) {
            UserModel::updatePinHash((string)$user['id_user'], Security::hashPassword($pin));
        }

        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+7 days'));
        UserModel::createSession($token, (string)$user['id_user'], $expires);
        UserModel::recordLogin($user, $ip, $userAgent);
        LogModel::audit($user, 'Login', 'Autentikasi', 'Berhasil login ke sistem (MVC API)');

        // Whitelist: pin_hash tidak pernah dikirim ke browser, berapapun mode fetch PDO.
        return ['success' => true, 'token' => $token, 'user' => UserModel::publicFields($user)];
    }

    public static function logout(array $user, string $token): array
    {
        UserModel::deleteSession($token);
        UserModel::recordLogout((string)$user['id_user']);
        LogModel::audit($user, 'Logout', 'Autentikasi', 'User logout dari sistem');
        return ['success' => true];
    }

    public static function changeOwnPassword(array $user, string $token, array $payload): array
    {
        $old = trim((string)($payload['old_pin'] ?? $payload['oldPin'] ?? ''));
        $new = trim((string)($payload['new_pin'] ?? $payload['newPin'] ?? ''));

        if ($old === '' || $new === '') {
            return ['success' => false, 'message' => 'Password lama dan baru wajib diisi'];
        }
        if (!preg_match('/^\d{6}$/', $new)) {
            return ['success' => false, 'message' => 'PIN baru harus tepat 6 digit angka'];
        }

        $hash = UserModel::pinHash((string)$user['id_user']);
        if ($hash === null || !Security::verifyPassword($old, $hash)) {
            return ['success' => false, 'message' => 'Password lama tidak cocok'];
        }

        UserModel::updatePinHash((string)$user['id_user'], Security::hashPassword($new));
        UserModel::deleteOtherSessions((string)$user['id_user'], $token);
        LogModel::audit($user, 'Ubah Password', 'Profil', 'User mengubah password sendiri');

        return ['success' => true, 'message' => 'Password berhasil diubah'];
    }
}
