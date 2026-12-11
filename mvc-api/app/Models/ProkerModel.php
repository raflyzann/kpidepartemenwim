<?php

namespace App\Models;

use App\Core\Auth;
use App\Support\Format;

final class ProkerModel extends Model
{
    /** Admin melihat semua proker; user hanya departemennya. */
    public static function allForUser(array $user): array
    {
        $sql = "SELECT * FROM proker WHERE is_deleted = 'false'";
        $params = [];

        if (!Auth::isAdmin($user)) {
            $sql .= " AND id_departemen = ?";
            $params[] = $user['id_departemen'] ?? '';
        }
        $sql .= " ORDER BY id_proker DESC";

        $rows = self::all($sql, $params);
        foreach ($rows as &$p) {
            $decoded = json_decode((string)($p['jadwal_rencana'] ?? ''), true);
            $p['jadwal_rencana'] = is_array($decoded) ? $decoded : [];
            $p['target_angka'] = (float)($p['target_angka'] ?? 0);
            $p['realisasi_angka'] = (float)($p['realisasi_angka'] ?? 0);
            $p['anggaran_rencana'] = (float)($p['anggaran_rencana'] ?? 0);
            $p['anggaran_realisasi'] = (float)($p['anggaran_realisasi'] ?? 0);
            $p['file_lpj'] = Format::lpjPreviewUrl($p['file_lpj'] ?? '');
        }
        unset($p);

        return $rows;
    }

    public static function find(string $id): ?array
    {
        return self::one("SELECT * FROM proker WHERE id_proker = ? LIMIT 1", [$id]);
    }
}
