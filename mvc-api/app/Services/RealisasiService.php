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

/** RealisasiService: aturan bisnis laporan realisasi & LPJ. */
final class RealisasiService
{
    private static function denied(): array
    {
        return ['success' => false, 'message' => 'Log realisasi tidak ditemukan atau bukan milik departemen Anda'];
    }

    /** Hitung ulang realisasi_angka, anggaran_realisasi, status proker dari log Disetujui. */
    public static function recalc(string $idProker): array
    {
        $agg = Database::one(
            "SELECT COALESCE(SUM(jumlah_realisasi),0) jml, COALESCE(SUM(anggaran_realisasi),0) angg "
            . "FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Disetujui'",
            [$idProker]
        );
        $jml = (float)($agg['jml'] ?? 0);
        $angg = (float)($agg['angg'] ?? 0);

        $pending = (int)Database::one(
            "SELECT COUNT(*) c FROM realisasi_log WHERE id_proker = ? AND status_approval = 'Menunggu Persetujuan'",
            [$idProker]
        )['c'];

        $target = (float)Database::one("SELECT target_angka FROM proker WHERE id_proker = ?", [$idProker])['target_angka'];

        if ($pending > 0) {
            $status = 'Menunggu Persetujuan';
        } elseif ($target > 0 && $jml >= $target) {
            $status = 'Disetujui';
        } elseif ($jml > 0) {
            $status = 'Berjalan';
        } else {
            $status = 'Belum Mulai';
        }

        Database::run(
            "UPDATE proker SET realisasi_angka = ?, anggaran_realisasi = ?, status_proker = ?, updated_at = "
            . Database::now() . " WHERE id_proker = ?",
            [$jml, $angg, $status, $idProker]
        );

        return ['jml' => $jml, 'angg' => $angg, 'status' => $status];
    }

    private static function prokerUpdate(string $idProker, array $extra = [], string $fileUrl = ''): array
    {
        $data = array_merge([
            'id_proker' => $idProker,
            'updated_at' => date('Y-m-d H:i:s'),
        ], $extra);
        $recalc = self::recalc($idProker);
        $data['realisasi_angka'] = $recalc['jml'];
        $data['anggaran_realisasi'] = $recalc['angg'];
        $data['status_proker'] = $recalc['status'];
        if ($fileUrl !== '') {
            $data['file_lpj'] = $fileUrl;
        }
        return array_merge($data, ProkerModel::score($idProker));
    }

    private static function notifyAdmins(string $judul, string $pesan): void
    {
        NotifikasiModel::notifyMany(UserModel::adminIds(), $judul, $pesan, 'warning');
    }

    public static function create(array $user, array $payload, array $config): array
    {
        $idProker = (string)($payload['id_proker'] ?? '');
        $proker = ProkerModel::findForUser($user, $idProker);
        if (!$proker) {
            return ['success' => false, 'message' => 'Proker tidak ditemukan atau bukan milik departemen Anda'];
        }

        $jumlah = (float)($payload['jumlah_realisasi'] ?? 0);
        $anggaran = (float)($payload['anggaran_realisasi'] ?? 0);
        $catatan = Security::sanitize((string)($payload['catatan'] ?? ''));
        $tgl = (string)($payload['tanggal_realisasi'] ?? date('Y-m-d'));

        $fileUrl = UploadService::previewUrl((string)($payload['file_lpj'] ?? ''));
        if (UploadService::hasUpload($payload)) {
            $upload = UploadService::handle($payload, $config);
            if (!$upload['ok']) {
                return ['success' => false, 'message' => $upload['message']];
            }
            $fileUrl = UploadService::previewUrl($upload['url']);
        }

        $canApprove = Auth::isAdmin($user) && ($payload['status_approval'] ?? '') === 'Disetujui';
        $status = $canApprove ? 'Disetujui' : 'Menunggu Persetujuan';
        $approvedBy = $canApprove ? (string)$user['id_user'] : '';
        $approvedAt = $canApprove ? date('Y-m-d H:i:s') : '';
        $idLog = Security::randomId('LOG');

        RealisasiModel::insert([
            'id_log' => $idLog,
            'id_proker' => $idProker,
            'id_departemen' => $proker['id_departemen'],
            'tanggal_realisasi' => $tgl,
            'jumlah_realisasi' => $jumlah,
            'anggaran_realisasi' => $anggaran,
            'file_lpj' => $fileUrl,
            'catatan' => $catatan,
            'created_by' => (string)$user['id_user'],
            'status_approval' => $status,
            'approved_by' => $approvedBy,
            'approved_at' => $approvedAt,
        ]);

        if ($status === 'Disetujui') {
            if ($fileUrl !== '') {
                Database::run(
                    "UPDATE proker SET file_lpj = ?, updated_at = " . Database::now() . " WHERE id_proker = ?",
                    [$fileUrl, $idProker]
                );
            }
        } else {
            RealisasiModel::setProkerStatus($idProker, 'Menunggu Persetujuan', $fileUrl);
            $dept = DepartemenModel::find((string)$proker['id_departemen']);
            $deptName = $dept['nama_departemen'] ?? $proker['id_departemen'];
            self::notifyAdmins(
                'Persetujuan Proker',
                "Departemen {$deptName} mengajukan laporan realisasi untuk program '{$proker['nama_program']}'"
            );
        }

        LogModel::audit($user, 'Tambah Realisasi', 'Realisasi', "Input realisasi {$jumlah} untuk proker {$idProker}");

        return [
            'success' => true,
            'message' => 'Laporan realisasi berhasil disimpan',
            'id_log' => $idLog,
            'file_url' => $fileUrl,
            'data' => [
                'id_log' => $idLog,
                'log' => [
                    'id_log' => $idLog, 'id_proker' => $idProker,
                    'id_departemen' => $proker['id_departemen'],
                    'tanggal_realisasi' => $tgl, 'tanggal_iso' => $tgl,
                    'jumlah_realisasi' => $jumlah, 'anggaran_realisasi' => $anggaran,
                    'file_lpj' => $fileUrl, 'catatan' => $catatan,
                    'status_approval' => $status, 'catatan_admin' => '',
                    'approved_by' => $approvedBy, 'approved_at' => $approvedAt,
                ],
                'proker_update' => self::prokerUpdate($idProker, [], $fileUrl),
            ],
        ];
    }

    public static function update(array $user, array $payload, array $config): array
    {
        $idLog = (string)($payload['id_log'] ?? '');
        $log = RealisasiModel::findForUser($user, $idLog);
        if (!$log) {
            return self::denied();
        }

        $jumlah = (float)($payload['jumlah_realisasi'] ?? 0);
        $anggaran = (float)($payload['anggaran_realisasi'] ?? 0);
        $catatan = Security::sanitize((string)($payload['catatan'] ?? ''));
        $tgl = (string)($payload['tanggal_realisasi'] ?? date('Y-m-d'));
        $fileUrl = UploadService::previewUrl((string)($log['file_lpj'] ?? ''));

        if (UploadService::hasUpload($payload)) {
            $upload = UploadService::handle($payload, $config);
            if (!$upload['ok']) {
                return ['success' => false, 'message' => $upload['message']];
            }
            $fileUrl = UploadService::previewUrl($upload['url']);
        } elseif (!empty($payload['file_lpj'])) {
            $fileUrl = UploadService::previewUrl((string)$payload['file_lpj']);
        }

        $status = Auth::isAdmin($user) ? 'Disetujui' : 'Menunggu Persetujuan';
        $approvedBy = Auth::isAdmin($user) ? (string)$user['id_user'] : '';
        $approvedAt = Auth::isAdmin($user) ? date('Y-m-d H:i:s') : '';

        RealisasiModel::updateData($idLog, [
            'tanggal_realisasi' => $tgl, 'jumlah_realisasi' => $jumlah,
            'anggaran_realisasi' => $anggaran, 'file_lpj' => $fileUrl,
            'catatan' => $catatan, 'status_approval' => $status,
            'approved_by' => $approvedBy, 'approved_at' => $approvedAt,
        ]);

        $idProker = (string)$log['id_proker'];
        if ($status === 'Menunggu Persetujuan') {
            RealisasiModel::setProkerStatus($idProker, 'Menunggu Persetujuan', $fileUrl);
            $info = Database::one(
                "SELECT p.nama_program, d.nama_departemen FROM proker p LEFT JOIN departemen d "
                . "ON p.id_departemen = d.id_departemen WHERE p.id_proker = ?",
                [$idProker]
            );
            $prkName = $info['nama_program'] ?? $idProker;
            $deptName = $info['nama_departemen'] ?? $log['id_departemen'];
            self::notifyAdmins('Persetujuan Proker', "Departemen {$deptName} memperbarui laporan realisasi untuk program '{$prkName}'");
        }

        LogModel::audit($user, 'Update Realisasi', 'Realisasi', "Update log realisasi {$idLog}");

        return [
            'success' => true, 'message' => 'Laporan realisasi berhasil diperbarui',
            'id_log' => $idLog, 'file_url' => $fileUrl,
            'data' => [
                'id_log' => $idLog, 'id_proker' => $idProker,
                'id_departemen' => $log['id_departemen'],
                'tanggal_realisasi' => $tgl, 'tanggal_iso' => $tgl,
                'jumlah_realisasi' => $jumlah, 'anggaran_realisasi' => $anggaran,
                'file_lpj' => $fileUrl, 'catatan' => $catatan, 'status_approval' => $status,
                'proker_update' => self::prokerUpdate($idProker, [], $fileUrl),
            ],
        ];
    }

    public static function approve(array $user, array $payload): array
    {
        $idLog = (string)($payload['id_log'] ?? '');
        $log = RealisasiModel::find($idLog);
        if (!$log) {
            return ['success' => false, 'message' => 'Log realisasi tidak ditemukan'];
        }
        $catatan = Security::sanitize((string)($payload['catatan_admin'] ?? ''));

        RealisasiModel::setApproval($idLog, 'Disetujui', $catatan, (string)$user['id_user']);
        $idProker = (string)$log['id_proker'];
        NotifikasiModel::add(
            (string)($log['created_by'] ?? ''),
            'Realisasi Disetujui',
            'Laporan realisasi untuk proker telah disetujui Admin.',
            'success'
        );

        return [
            'success' => true, 'message' => 'Realisasi berhasil disetujui',
            'data' => [
                'id_log' => $idLog, 'id_proker' => $idProker,
                'status_approval' => 'Disetujui', 'catatan_admin' => $catatan,
                'proker_update' => self::prokerUpdate($idProker),
            ],
        ];
    }

    public static function reject(array $user, array $payload): array
    {
        $idLog = (string)($payload['id_log'] ?? '');
        $log = RealisasiModel::find($idLog);
        if (!$log) {
            return ['success' => false, 'message' => 'Log realisasi tidak ditemukan'];
        }
        $catatan = Security::sanitize((string)($payload['catatan_admin'] ?? ''));

        RealisasiModel::setApproval($idLog, 'Ditolak', $catatan, (string)$user['id_user']);
        $idProker = (string)$log['id_proker'];
        NotifikasiModel::add(
            (string)($log['created_by'] ?? ''),
            'Realisasi Ditolak',
            "Laporan realisasi ditolak oleh Admin. Catatan: {$catatan}",
            'warning'
        );

        return [
            'success' => true, 'message' => 'Realisasi telah ditolak',
            'data' => [
                'id_log' => $idLog, 'id_proker' => $idProker,
                'status_approval' => 'Ditolak', 'catatan_admin' => $catatan,
                'proker_update' => self::prokerUpdate($idProker, ['catatan_admin' => $catatan]),
            ],
        ];
    }

    public static function delete(array $user, array $payload): array
    {
        $idLog = (string)($payload['id_log'] ?? '');
        $log = RealisasiModel::findForUser($user, $idLog);
        if (!$log) {
            return self::denied();
        }

        RealisasiModel::delete($idLog);
        $idProker = (string)$log['id_proker'];

        return [
            'success' => true, 'message' => 'Log realisasi berhasil dihapus',
            'data' => [
                'id_log' => $idLog, 'id_proker' => $idProker,
                'proker_update' => self::prokerUpdate($idProker),
            ],
        ];
    }
}
