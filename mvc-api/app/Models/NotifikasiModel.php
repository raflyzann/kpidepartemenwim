<?php

namespace App\Models;

final class NotifikasiModel extends Model
{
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
