<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Models\DepartemenModel;
use App\Models\LogModel;
use App\Models\NotifikasiModel;
use App\Models\ProkerModel;
use App\Models\RealisasiModel;
use App\Models\UserModel;
use App\Support\Security;

/**
 * ProkerService: seluruh aturan bisnis Program Kerja.
 * Di sini juga otorisasi departemen dipaksa (tidak dipercaya dari browser).
 */
final class ProkerService
{
    private static function denied(): array
    {
        return ['success' => false, 'message' => 'Proker tidak ditemukan atau bukan milik departemen Anda'];
    }

    private static function scheduleJson(array $payload): string
    {
        $jadwal = $payload['jadwal_rencana'] ?? [];
        return !empty($jadwal) ? json_encode($jadwal) : '[]';
    }

    public static function create(array $user, array $payload): array
    {
        $deptId = Auth::isAdmin($user)
            ? (string)($payload['id_departemen'] ?? '')
            : (string)($user['id_departemen'] ?? '');

        $nama = Security::sanitize((string)($payload['nama_program'] ?? ''));
        if (trim((string)$nama) === '') {
            return ['success' => false, 'message' => 'Nama program kerja wajib diisi'];
        }

        $id = Security::randomId('PROK');
        ProkerModel::insert([
            'id_proker' => $id,
            'id_departemen' => $deptId,
            'nama_program' => $nama,
            'target_angka' => (float)($payload['target_angka'] ?? 0),
            'satuan_target' => Security::sanitize((string)($payload['satuan_target'] ?? '')),
            'anggaran_rencana' => (float)($payload['anggaran_rencana'] ?? 0),
            'tanggal_mulai' => (string)($payload['tanggal_mulai'] ?? ''),
            'tanggal_selesai' => (string)($payload['tanggal_selesai'] ?? ''),
            'jadwal_rencana' => self::scheduleJson($payload),
            'mode_jadwal' => (string)($payload['mode_jadwal'] ?? 'rentang'),
            'kategori_target' => (string)($payload['kategori_target'] ?? 'Umum'),
        ]);

        LogModel::audit($user, 'Tambah Proker', 'Proker', "Menambahkan proker: {$nama} ({$id})");

        return [
            'success' => true,
            'message' => 'Proker berhasil ditambahkan',
            'id_proker' => $id,
            'data' => ProkerModel::withScore($id),
        ];
    }

    public static function edit(array $user, array $payload): array
    {
        $id = (string)($payload['id_proker'] ?? '');
        if (!ProkerModel::findForUser($user, $id)) {
            return self::denied();
        }

        ProkerModel::updateData($id, [
            'nama_program' => Security::sanitize((string)($payload['nama_program'] ?? '')),
            'target_angka' => (float)($payload['target_angka'] ?? 0),
            'satuan_target' => Security::sanitize((string)($payload['satuan_target'] ?? '')),
            'anggaran_rencana' => (float)($payload['anggaran_rencana'] ?? 0),
            'tanggal_mulai' => (string)($payload['tanggal_mulai'] ?? ''),
            'tanggal_selesai' => (string)($payload['tanggal_selesai'] ?? ''),
            'jadwal_rencana' => self::scheduleJson($payload),
            'mode_jadwal' => (string)($payload['mode_jadwal'] ?? 'rentang'),
            'kategori_target' => (string)($payload['kategori_target'] ?? 'Umum'),
        ]);

        LogModel::audit($user, 'Edit Proker', 'Proker', "Mengubah data proker: {$id}");
        return [
            'success' => true,
            'message' => 'Data proker berhasil diperbarui',
            'data' => ProkerModel::withScore($id),
        ];
    }

    public static function editSchedule(array $user, array $payload): array
    {
        $id = (string)($payload['id_proker'] ?? '');
        if (!ProkerModel::findForUser($user, $id)) {
            return self::denied();
        }

        ProkerModel::updateSchedule($id, [
            'tanggal_mulai' => (string)($payload['tanggal_mulai'] ?? ''),
            'tanggal_selesai' => (string)($payload['tanggal_selesai'] ?? ''),
            'jadwal_rencana' => self::scheduleJson($payload),
            'mode_jadwal' => (string)($payload['mode_jadwal'] ?? 'rentang'),
        ]);

        return [
            'success' => true,
            'message' => 'Jadwal rencana proker berhasil diperbarui',
            'data' => ProkerModel::withScore($id),
        ];
    }

    public static function remove(array $user, array $payload): array
    {
        $id = (string)($payload['id_proker'] ?? '');
        if (!ProkerModel::findForUser($user, $id)) {
            return self::denied();
        }

        ProkerModel::setDeleted($id, true);
        LogModel::audit($user, 'Hapus Proker', 'Proker', "Menghapus proker: {$id}");
        return ['success' => true, 'message' => 'Proker berhasil dihapus'];
    }

    public static function restore(array $user, array $payload): array
    {
        $id = (string)($payload['id_proker'] ?? '');
        if (!ProkerModel::findForUser($user, $id)) {
            return self::denied();
        }

        ProkerModel::setDeleted($id, false);
        LogModel::audit($user, 'Pulihkan Proker', 'Proker', "Memulihkan proker: {$id}");
        return ['success' => true, 'message' => 'Proker berhasil dipulihkan'];
    }

    public static function approve(array $user, array $payload): array
    {
        $id = (string)($payload['id_proker'] ?? '');
        $catatan = Security::sanitize((string)($payload['catatan_admin'] ?? ''));

        ProkerModel::setStatus($id, 'Disetujui', $catatan);
        $info = ProkerModel::find($id);
        if ($info) {
            NotifikasiModel::notifyMany(
                UserModel::idsByDepartemen((string)$info['id_departemen']),
                'Proker Disetujui',
                "Program kerja '{$info['nama_program']}' telah disetujui Admin.",
                'success'
            );
        }

        LogModel::audit($user, 'Persetujuan Proker', 'Proker', "Menyetujui proker: {$id}");
        return [
            'success' => true,
            'message' => 'Proker berhasil disetujui',
            'data' => array_merge([
                'id_proker' => $id,
                'status_proker' => 'Disetujui',
                'catatan_admin' => $catatan,
                'updated_at' => date('Y-m-d H:i:s'),
            ], ProkerModel::score($id)),
        ];
    }

    public static function reject(array $user, array $payload): array
    {
        $id = (string)($payload['id_proker'] ?? '');
        $catatan = Security::sanitize((string)($payload['catatan_admin'] ?? ''));

        ProkerModel::setStatus($id, 'Ditolak', $catatan);
        $info = ProkerModel::find($id);
        if ($info) {
            NotifikasiModel::notifyMany(
                UserModel::idsByDepartemen((string)$info['id_departemen']),
                'Proker Ditolak',
                "Program kerja '{$info['nama_program']}' ditolak Admin. Catatan: {$catatan}",
                'warning'
            );
        }

        LogModel::audit($user, 'Penolakan Proker', 'Proker', "Menolak proker: {$id}");
        return [
            'success' => true,
            'message' => 'Proker telah ditolak',
            'data' => array_merge([
                'id_proker' => $id,
                'status_proker' => 'Ditolak',
                'catatan_admin' => $catatan,
                'updated_at' => date('Y-m-d H:i:s'),
            ], ProkerModel::score($id)),
        ];
    }

    public static function updateStatus(array $user, array $payload): array
    {
        $id = (string)($payload['id_proker'] ?? '');
        $proker = ProkerModel::findForUser($user, $id);
        if (!$proker) {
            return self::denied();
        }

        $status = Security::sanitize((string)($payload['status_proker'] ?? ''));
        if (!Auth::isAdmin($user) && in_array($status, ['Disetujui', 'Ditolak'], true)) {
            return ['success' => false, 'message' => 'Status persetujuan hanya dapat diubah oleh Admin'];
        }

        ProkerModel::setStatus($id, $status, '', (string)($proker['catatan_admin'] ?? ''));

        $catatanFinal = ($status === 'Menunggu Persetujuan') ? '' : (string)($proker['catatan_admin'] ?? '');
        if ($status === 'Menunggu Persetujuan') {
            $dept = DepartemenModel::find((string)$proker['id_departemen']);
            $deptName = $dept['nama_departemen'] ?? $proker['id_departemen'];
            NotifikasiModel::notifyMany(
                UserModel::adminIds(),
                'Persetujuan Proker',
                "Departemen {$deptName} mengajukan persetujuan untuk program '{$proker['nama_program']}'",
                'warning'
            );
        }

        LogModel::audit($user, 'Update Status Proker', 'Proker', "Update status proker {$id} menjadi {$status}");
        return [
            'success' => true,
            'message' => $status === 'Menunggu Persetujuan'
                ? 'LPJ diajukan, menunggu persetujuan Admin'
                : 'Status proker berhasil diperbarui',
            'data' => array_merge([
                'id_proker' => $id,
                'status_proker' => $status,
                'catatan_admin' => $catatanFinal,
                'updated_at' => date('Y-m-d H:i:s'),
            ], ProkerModel::score($id)),
        ];
    }

    public static function duplicate(array $user, array $payload): array
    {
        $id = (string)($payload['id_proker'] ?? '');
        $src = ProkerModel::find($id);
        if (!$src) {
            return ['success' => false, 'message' => 'Proker sumber tidak ditemukan'];
        }
        if (!Auth::canAccessProker($user, $src)) {
            return ['success' => false, 'message' => 'Akses ditolak'];
        }

        $newId = Security::randomId('PROK');
        $namaBaru = Security::sanitize((string)($payload['nama_program'] ?? ($src['nama_program'] . ' (Salinan)')));

        ProkerModel::insert([
            'id_proker' => $newId,
            'id_departemen' => $src['id_departemen'],
            'nama_program' => $namaBaru,
            'target_angka' => (float)$src['target_angka'],
            'satuan_target' => $src['satuan_target'],
            'anggaran_rencana' => (float)$src['anggaran_rencana'],
            'tanggal_mulai' => $src['tanggal_mulai'],
            'tanggal_selesai' => $src['tanggal_selesai'],
            'jadwal_rencana' => (string)$src['jadwal_rencana'],
            'mode_jadwal' => $src['mode_jadwal'],
            'kategori_target' => $src['kategori_target'],
        ]);

        LogModel::audit($user, 'Duplikasi Proker', 'Proker', "Duplikasi proker {$id} menjadi {$newId}");
        $data = ProkerModel::withScore($newId);
        $data['nama_program'] = $namaBaru;
        $data['realisasi_angka'] = 0;
        $data['anggaran_realisasi'] = 0;
        $data['status_proker'] = 'Belum Mulai';
        $data['file_lpj'] = '';
        $data['catatan_admin'] = '';

        return ['success' => true, 'message' => 'Proker berhasil diduplikasi', 'data' => $data];
    }

    /** Log realisasi milik satu proker (dipakai panel riwayat). */
    public static function logsByProker(array $user, array $payload): array
    {
        $id = (string)($payload['id_proker'] ?? '');
        if ($id === '') {
            return ['success' => false, 'message' => 'ID Proker diperlukan'];
        }

        $logs = RealisasiModel::allByIdProker($id, $user);
        return ['success' => true, 'data' => $logs];
    }
}
