<?php

namespace App\Models;

final class LogModel extends Model
{
    public static function audit(array $user, string $aksi, string $modul, string $catatan = ''): void
    {
        try {
            self::run(
                "INSERT INTO audit_log (id_audit, waktu, id_user, nama_user, role, aksi, modul, catatan, ip_address) "
                . "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    'AUD-' . time() . '-' . bin2hex(random_bytes(2)),
                    date('Y-m-d H:i:s'),
                    $user['id_user'] ?? 'system',
                    $user['nama_lengkap'] ?? 'System',
                    $user['role'] ?? '-',
                    $aksi,
                    $modul,
                    $catatan,
                    $_SERVER['REMOTE_ADDR'] ?? '',
                ]
            );
        } catch (\Throwable $e) {
            // Audit gagal tidak boleh menggagalkan alur utama.
            error_log('[MVC API] Audit log gagal: ' . $e->getMessage());
        }
    }
}
