<?php

namespace App\Models;

final class NotifikasiModel extends Model
{
    public static function add(string $idUser, string $judul, string $pesan, string $tipe = 'info', string $tautan = ''): void
    {
        try {
            self::run(
                "INSERT INTO notifikasi (id_notif, id_user, judul, pesan, tipe, tautan, is_read, created_at) "
                . "VALUES (?, ?, ?, ?, ?, ?, 'false', " . \App\Core\Database::now() . ")",
                ['NOTIF-' . time() . '-' . bin2hex(random_bytes(2)), $idUser, $judul, $pesan, $tipe, $tautan]
            );
        } catch (\Throwable $e) {
            error_log('[MVC API] Notifikasi gagal: ' . $e->getMessage());
        }
    }

    /** Kirim notifikasi ke banyak user sekaligus. */
    public static function notifyMany(array $ids, string $judul, string $pesan, string $tipe = 'info'): void
    {
        foreach (array_unique($ids) as $id) {
            self::add((string)$id, $judul, $pesan, $tipe);
        }
    }

    public static function forUser(string $idUser, int $limit = 50): array
    {
        $rows = self::all(
            "SELECT * FROM notifikasi WHERE id_user = ? ORDER BY created_at DESC LIMIT " . max(1, min(200, $limit)),
            [$idUser]
        );

        foreach ($rows as &$n) {
            $n['dibaca'] = ($n['is_read'] ?? 'false') === 'true';
            $n['waktu'] = $n['created_at'] ?? '';
        }
        unset($n);

        return $rows;
    }
}
