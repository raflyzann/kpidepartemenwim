<?php

namespace App\Services;

use App\Core\Auth;

/**
 * KetercapaianService — menghitung capaian target Umum & Primer.
 * Logika ini dulu ada di browser (hitungKetercapaianDepartemen)
 * dan bisa diubah oleh user lewat DevTools. Sekarang dipaksa di server.
 */
final class KetercapaianService
{
    public static function calculate(
        array $departemen,
        array $proker,
        array $logsByProker,
        string $filterYear,
        array $user
    ): array {
        $map = [];
        foreach ($departemen as $d) {
            $map[$d['id_departemen']] = [
                'target_umum' => 0.0, 'target_primer' => 0.0,
                'realisasi_umum' => 0.0, 'realisasi_primer' => 0.0,
                'scores_umum' => [], 'scores_primer' => [],
                'base_umum' => [], 'base_primer' => [],
                'count_umum' => 0, 'count_primer' => 0,
            ];
        }

        foreach ($proker as $p) {
            if (($p['is_deleted'] ?? 'false') === 'true') continue;

            if ($filterYear !== '') {
                $date = $p['tanggal_mulai'] ?: ($p['tanggal_selesai'] ?: ($p['updated_at'] ?? ''));
                if ($date !== '' && substr((string)$date, 0, 4) !== $filterYear) continue;
            }

            $idDept = (string)($p['id_departemen'] ?? '');
            if (!isset($map[$idDept])) continue;

            $logs = $logsByProker[(string)($p['id_proker'] ?? '')] ?? [];
            $skor = ScoringService::score($p, $logs);
            $primer = ($p['kategori_target'] ?? 'Umum') === 'Primer';
            $target = (float)($p['target_angka'] ?? 0);
            $realisasi = (float)($p['realisasi_angka'] ?? 0);

            if ($primer) {
                $map[$idDept]['target_primer'] += $target;
                $map[$idDept]['realisasi_primer'] += $realisasi;
                $map[$idDept]['scores_primer'][] = $skor['nilai_akhir'];
                $map[$idDept]['base_primer'][] = $skor['nilai_dasar'];
                $map[$idDept]['count_primer']++;
            } else {
                $map[$idDept]['target_umum'] += $target;
                $map[$idDept]['realisasi_umum'] += $realisasi;
                $map[$idDept]['scores_umum'][] = $skor['nilai_akhir'];
                $map[$idDept]['base_umum'][] = $skor['nilai_dasar'];
                $map[$idDept]['count_umum']++;
            }
        }

        $sumUmum = 0.0; $countUmum = 0;
        $sumPrimer = 0.0; $countPrimer = 0;
        $sumBaseUmum = 0.0; $countBaseUmum = 0;
        $sumBasePrimer = 0.0; $countBasePrimer = 0;

        $perDepartemen = [];
        foreach ($departemen as $d) {
            $id = $d['id_departemen'];
            if (!Auth::isAdmin($user) && $id !== ($user['id_departemen'] ?? null)) continue;

            $item = $map[$id];
            $capaianUmum = $capaianPrimer = $baseUmum = $basePrimer = null;

            if ($item['count_umum'] > 0) {
                $capaianUmum = round(array_sum($item['scores_umum']) / $item['count_umum'], 1);
                $sumUmum += min(100.0, $capaianUmum);
                $countUmum++;
                $baseUmum = round(array_sum($item['base_umum']) / $item['count_umum'], 1);
                $sumBaseUmum += min(100.0, $baseUmum);
                $countBaseUmum++;
            }
            if ($item['count_primer'] > 0) {
                $capaianPrimer = round(array_sum($item['scores_primer']) / $item['count_primer'], 1);
                $sumPrimer += min(100.0, $capaianPrimer);
                $countPrimer++;
                $basePrimer = round(array_sum($item['base_primer']) / $item['count_primer'], 1);
                $sumBasePrimer += min(100.0, $basePrimer);
                $countBasePrimer++;
            }

            $perDepartemen[] = [
                'id_departemen' => $id,
                'nama_departemen' => $d['nama_departemen'],
                'target_umum' => $item['count_umum'] > 0 ? $item['target_umum'] : null,
                'target_primer' => $item['count_primer'] > 0 ? $item['target_primer'] : null,
                'realisasi_umum' => $item['realisasi_umum'],
                'realisasi_primer' => $item['realisasi_primer'],
                'nilai_dasar_umum' => $baseUmum,
                'nilai_dasar_primer' => $basePrimer,
                'capaian_umum' => $capaianUmum,
                'capaian_primer' => $capaianPrimer,
                'jumlah_proker_umum' => $item['count_umum'],
                'jumlah_proker_primer' => $item['count_primer'],
            ];
        }

        $data = [
            'per_departemen' => $perDepartemen,
            'rata_capaian_umum' => $countUmum > 0 ? round($sumUmum / $countUmum, 1) : null,
            'rata_capaian_primer' => $countPrimer > 0 ? round($sumPrimer / $countPrimer, 1) : null,
            'rata_dasar_umum' => $countBaseUmum > 0 ? round($sumBaseUmum / $countBaseUmum, 1) : null,
            'rata_dasar_primer' => $countBasePrimer > 0 ? round($sumBasePrimer / $countBasePrimer, 1) : null,
        ];

        // Format lama tetap dikirim agar frontend tidak perlu berubah.
        return [
            'success' => true,
            'data' => $data,
            'per_departemen' => $data['per_departemen'],
            'rata_capaian_umum' => $data['rata_capaian_umum'],
            'rata_capaian_primer' => $data['rata_capaian_primer'],
        ];
    }
}
