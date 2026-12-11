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

    public static function allByIdProker(string $idProker, ?array $user = null): array
    {
        $sql = "SELECT * FROM realisasi_log WHERE id_proker = ?";
        $params = [$idProker];
        if ($user !== null && !\App\Core\Auth::isAdmin($user)) {
            $sql .= " AND id_departemen = ?";
            $params[] = $user['id_departemen'] ?? '';
        }
        $sql .= " ORDER BY id_log DESC";
        return self::all($sql, $params);
    }

    public static function find(string $id): ?array
    {
        return self::one("SELECT * FROM realisasi_log WHERE id_log = ? LIMIT 1", [$id]);
    }

    public static function findForUser(array $user, string $id): ?array
    {
        $log = self::find($id);
        if (!$log || !\App\Core\Auth::canAccessProker($user, ['id_departemen' => $log['id_departemen'] ?? ''])) {
            return null;
        }
        return $log;
    }

    public static function insert(array $data): void
    {
        self::run(
            "INSERT INTO realisasi_log (id_log, id_proker, id_departemen, tanggal_realisasi, "
            . "jumlah_realisasi, anggaran_realisasi, file_lpj, catatan, created_by, status_approval, "
            . "approved_by, approved_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "
            . \App\Core\Database::now() . ")",
            [
                $data['id_log'], $data['id_proker'], $data['id_departemen'], $data['tanggal_realisasi'],
                $data['jumlah_realisasi'], $data['anggaran_realisasi'], $data['file_lpj'], $data['catatan'],
                $data['created_by'], $data['status_approval'], $data['approved_by'], $data['approved_at'],
            ]
        );
    }

    public static function updateData(string $id, array $data): void
    {
        self::run(
            "UPDATE realisasi_log SET tanggal_realisasi = ?, jumlah_realisasi = ?, anggaran_realisasi = ?, "
            . "file_lpj = ?, catatan = ?, status_approval = ?, catatan_admin = '', approved_by = ?, "
            . "approved_at = ? WHERE id_log = ?",
            [
                $data['tanggal_realisasi'], $data['jumlah_realisasi'], $data['anggaran_realisasi'],
                $data['file_lpj'], $data['catatan'], $data['status_approval'], $data['approved_by'],
                $data['approved_at'], $id,
            ]
        );
    }

    public static function setApproval(string $id, string $status, string $catatan, string $approvedBy): void
    {
        self::run(
            "UPDATE realisasi_log SET status_approval = ?, catatan_admin = ?, approved_by = ?, "
            . "approved_at = " . \App\Core\Database::now() . " WHERE id_log = ?",
            [$status, $catatan, $approvedBy, $id]
        );
    }

    public static function delete(string $id): void
    {
        self::run("DELETE FROM realisasi_log WHERE id_log = ?", [$id]);
    }

    public static function setProkerStatus(string $idProker, string $status, string $fileUrl = ''): void
    {
        if ($fileUrl !== '') {
            self::run(
                "UPDATE proker SET status_proker = ?, file_lpj = ?, updated_at = "
                . \App\Core\Database::now() . " WHERE id_proker = ?",
                [$status, $fileUrl, $idProker]
            );
        } else {
            self::run(
                "UPDATE proker SET status_proker = ?, updated_at = " . \App\Core\Database::now()
                . " WHERE id_proker = ?",
                [$status, $idProker]
            );
        }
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
