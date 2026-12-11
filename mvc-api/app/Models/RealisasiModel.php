<?php

namespace App\Models;

use App\Core\Auth;
use App\Support\Format;

final class RealisasiModel extends Model
{
    public static function allForUser(array $user): array
    {
        $sql = "SELECT * FROM realisasi_log";
        $params = [];

        if (!Auth::isAdmin($user)) {
            $sql .= " WHERE id_departemen = ?";
            $params[] = $user['id_departemen'] ?? '';
        }
        $sql .= " ORDER BY id_log DESC";

        $rows = self::all($sql, $params);
        foreach ($rows as &$l) {
            $l['jumlah_realisasi'] = (float)($l['jumlah_realisasi'] ?? 0);
            $l['anggaran_realisasi'] = (float)($l['anggaran_realisasi'] ?? 0);
            $l['tanggal_iso'] = $l['tanggal_realisasi'] ?? '';
            $l['file_lpj'] = Format::lpjPreviewUrl($l['file_lpj'] ?? '');
        }
        unset($l);

        return $rows;
    }

    /** Group log per proker agar perhitungan skor O(N). */
    public static function groupByProker(array $logs): array
    {
        $grouped = [];
        foreach ($logs as $log) {
            $id = (string)($log['id_proker'] ?? '');
            if ($id !== '') {
                $grouped[$id][] = $log;
            }
        }
        return $grouped;
    }
}
