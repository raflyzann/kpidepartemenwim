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

    /** Proker yang boleh diakses user (admin = semua; user = departemennya). */
    public static function findForUser(array $user, string $id): ?array
    {
        $proker = self::find($id);
        if (!$proker || !\App\Core\Auth::canAccessProker($user, $proker)) {
            return null;
        }
        return $proker;
    }

    public static function insert(array $data): void
    {
        self::run(
            "INSERT INTO proker (id_proker, id_departemen, nama_program, target_angka, satuan_target, "
            . "realisasi_angka, anggaran_rencana, anggaran_realisasi, status_proker, tanggal_mulai, "
            . "tanggal_selesai, jadwal_rencana, mode_jadwal, kategori_target, is_deleted, updated_at) "
            . "VALUES (?, ?, ?, ?, ?, 0, ?, 0, 'Belum Mulai', ?, ?, ?, ?, ?, 'false', " . \App\Core\Database::now() . ")",
            [
                $data['id_proker'], $data['id_departemen'], $data['nama_program'],
                $data['target_angka'], $data['satuan_target'], $data['anggaran_rencana'],
                $data['tanggal_mulai'], $data['tanggal_selesai'], $data['jadwal_rencana'],
                $data['mode_jadwal'], $data['kategori_target'],
            ]
        );
    }

    public static function updateData(string $id, array $data): void
    {
        self::run(
            "UPDATE proker SET nama_program = ?, target_angka = ?, satuan_target = ?, anggaran_rencana = ?, "
            . "tanggal_mulai = ?, tanggal_selesai = ?, jadwal_rencana = ?, mode_jadwal = ?, "
            . "kategori_target = ?, updated_at = " . \App\Core\Database::now() . " WHERE id_proker = ?",
            [
                $data['nama_program'], $data['target_angka'], $data['satuan_target'],
                $data['anggaran_rencana'], $data['tanggal_mulai'], $data['tanggal_selesai'],
                $data['jadwal_rencana'], $data['mode_jadwal'], $data['kategori_target'], $id,
            ]
        );
    }

    public static function updateSchedule(string $id, array $data): void
    {
        self::run(
            "UPDATE proker SET tanggal_mulai = ?, tanggal_selesai = ?, jadwal_rencana = ?, "
            . "mode_jadwal = ?, updated_at = " . \App\Core\Database::now() . " WHERE id_proker = ?",
            [$data['tanggal_mulai'], $data['tanggal_selesai'], $data['jadwal_rencana'], $data['mode_jadwal'], $id]
        );
    }

    public static function setDeleted(string $id, bool $deleted): void
    {
        self::run(
            "UPDATE proker SET is_deleted = ?, updated_at = " . \App\Core\Database::now() . " WHERE id_proker = ?",
            [$deleted ? 'true' : 'false', $id]
        );
    }

    public static function setStatus(string $id, string $status, string $catatan, ?string $currentCatatan = null): void
    {
        $finalCatatan = ($status === 'Menunggu Persetujuan') ? '' : ($catatan !== '' ? $catatan : (string)$currentCatatan);
        self::run(
            "UPDATE proker SET status_proker = ?, catatan_admin = ?, updated_at = "
            . \App\Core\Database::now() . " WHERE id_proker = ?",
            [$status, $finalCatatan, $id]
        );
    }

    public static function score(string $id): array
    {
        $proker = self::find($id);
        if (!$proker) {
            return [];
        }
        $logs = \App\Models\RealisasiModel::allByIdProker($id);
        return \App\Services\ScoringService::score($proker, $logs);
    }

    /** Data proker + skor, bentuk sama seperti API lama. */
    public static function withScore(string $id): array
    {
        $data = ['id_proker' => $id];
        $src = self::find($id);
        if ($src) {
            foreach (['id_departemen','nama_program','target_angka','satuan_target','realisasi_angka',
                      'anggaran_rencana','anggaran_realisasi','status_proker','file_lpj','catatan_admin',
                      'tanggal_mulai','tanggal_selesai','kategori_target','mode_jadwal','is_deleted'] as $field) {
                $data[$field] = $src[$field] ?? null;
            }
            $decoded = json_decode((string)($src['jadwal_rencana'] ?? ''), true);
            $data['jadwal_rencana'] = is_array($decoded) ? $decoded : [];
        }
        return array_merge($data, self::score($id));
    }
}
