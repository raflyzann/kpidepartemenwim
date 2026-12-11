<?php

namespace App\Services;

/**
 * ScoringService — SATU-SATUNYA sumber aturan penilaian (server-side).
 *
 * Dipindah dari index.html dan helpers.php supaya nilai tidak bisa
 * dimanipulasi dengan mengubah JavaScript di browser (DevTools/Inspect).
 */
final class ScoringService
{
    private const GRACE_DAYS = 0;
    private const INCLUDE_UNFINISHED = true;

    public static function penalty(int $afterGrace): float
    {
        if ($afterGrace <= 0) return 0.0;
        if ($afterGrace <= 7) return 5.0;
        if ($afterGrace <= 30) return 10.0;
        if ($afterGrace <= 60) return 20.0;
        return 30.0;
    }

    private static function parseDate($value): ?\DateTime
    {
        if (empty($value)) return null;
        if ($value instanceof \DateTimeInterface) {
            $d = new \DateTime();
            $d->setDate((int)$value->format('Y'), (int)$value->format('m'), (int)$value->format('d'));
            $d->setTime(0, 0, 0);
            return $d;
        }

        $s = trim((string)$value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
            $d = new \DateTime();
            $d->setDate((int)$m[1], (int)$m[2], (int)$m[3]);
            $d->setTime(0, 0, 0);
            return $d;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})/', $s, $m)) {
            $d = new \DateTime();
            $d->setDate((int)$m[3], (int)$m[2], (int)$m[1]);
            $d->setTime(0, 0, 0);
            return $d;
        }

        try {
            $d = new \DateTime($s);
            $d->setTime(0, 0, 0);
            return $d;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Hitung skor proker. Output identik dengan helpers.php / logika lama di browser.
     *
     * @param array $proker
     * @param array $logs
     * @return array{nilai_dasar:float,penalti_waktu:float,nilai_akhir:float,hari_terlambat:int,status_ketepatan:string}
     */
    public static function score(array $proker, array $logs = []): array
    {
        $today = new \DateTime();
        $todayNorm = new \DateTime();
        $todayNorm->setDate((int)$today->format('Y'), (int)$today->format('m'), (int)$today->format('d'));
        $todayNorm->setTime(0, 0, 0);

        $target = (float)($proker['target_angka'] ?? 0);
        $realisasi = (float)($proker['realisasi_angka'] ?? 0);

        $nilaiDasar = $target > 0 ? min(100.0, ($realisasi / $target) * 100.0) : 0.0;

        $approved = [];
        foreach ($logs as $log) {
            if (($log['status_approval'] ?? '') !== 'Disetujui') continue;
            $date = self::parseDate($log['tanggal_iso'] ?? ($log['tanggal_realisasi'] ?? ''));
            if (!$date) continue;
            $log['_date'] = $date;
            $log['jumlah_realisasi'] = (float)($log['jumlah_realisasi'] ?? 0);
            $approved[] = $log;
        }
        usort($approved, fn($a, $b) => $a['_date']->getTimestamp() <=> $b['_date']->getTimestamp());

        $mode = ($proker['mode_jadwal'] ?? 'rentang') === 'per_kali' ? 'per_kali' : 'rentang';
        $penalti = 0.0;
        $terlambat = 0;
        $status = 'Belum jatuh tempo';

        if ($mode === 'rentang') {
            $mulai = !empty($proker['tanggal_mulai']);
            $selesai = !empty($proker['tanggal_selesai']);
            if (!$mulai && !$selesai) {
                $status = 'Jadwal belum diatur';
            } else {
                $deadline = self::parseDate($selesai ? $proker['tanggal_selesai'] : $proker['tanggal_mulai']);
                $reached = null;
                $cum = 0.0;
                foreach ($approved as $log) {
                    $cum += $log['jumlah_realisasi'];
                    if ($target > 0 && $cum >= $target) {
                        $reached = $log['_date'];
                        break;
                    }
                }
                if (!$reached && in_array(($proker['status_proker'] ?? ''), ['Disetujui', 'Selesai'], true) && count($approved) > 0) {
                    $reached = $approved[count($approved) - 1]['_date'];
                }

                if ($reached && $deadline) {
                    $diff = (int)floor(($reached->getTimestamp() - $deadline->getTimestamp()) / 86400);
                    if ($diff <= 0) {
                        $terlambat = 0;
                        $status = 'Tepat Waktu';
                    } else {
                        $terlambat = $diff;
                        $penalti = self::penalty(max(0, $terlambat - self::GRACE_DAYS));
                        $status = $penalti > 0 ? 'Terlambat' : 'Tepat Waktu';
                    }
                } elseif ($deadline && $todayNorm > $deadline) {
                    $diff = (int)floor(($todayNorm->getTimestamp() - $deadline->getTimestamp()) / 86400);
                    $terlambat = $diff;
                    $penalti = self::penalty(max(0, $diff - self::GRACE_DAYS));
                    $status = 'Terlambat - belum selesai';
                }
            }
        } else {
            $raw = $proker['jadwal_rencana'] ?? [];
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : [];
            }
            $schedule = [];
            if (is_array($raw)) {
                foreach ($raw as $item) {
                    $d = self::parseDate($item);
                    if ($d) $schedule[] = $d;
                }
                usort($schedule, fn($a, $b) => $a->getTimestamp() <=> $b->getTimestamp());
            }

            if (!$schedule) {
                $status = 'Jadwal belum diatur';
            } else {
                $totalPenalty = 0.0;
                $maxLate = 0;
                $overdueUnfinished = false;
                $lateFinished = false;
                $allFinished = true;

                foreach ($schedule as $k => $scheduled) {
                    $log = $approved[$k] ?? null;
                    if ($log) {
                        $diff = (int)floor(($log['_date']->getTimestamp() - $scheduled->getTimestamp()) / 86400);
                        if ($diff > 0) {
                            $maxLate = max($maxLate, $diff);
                            $p = self::penalty(max(0, $diff - self::GRACE_DAYS));
                            $totalPenalty += $p;
                            if ($p > 0 || $diff > 0) $lateFinished = true;
                        }
                    } else {
                        $allFinished = false;
                        if ($todayNorm > $scheduled) {
                            $overdueUnfinished = true;
                            $diff = (int)floor(($todayNorm->getTimestamp() - $scheduled->getTimestamp()) / 86400);
                            $maxLate = max($maxLate, $diff);
                            $totalPenalty += self::penalty(max(0, $diff - self::GRACE_DAYS));
                        }
                    }
                }

                $terlambat = $maxLate;
                $penalti = round($totalPenalty / count($schedule), 1);
                $status = $overdueUnfinished
                    ? 'Terlambat - belum selesai'
                    : ($lateFinished ? 'Terlambat' : ($allFinished ? 'Tepat Waktu' : 'Belum jatuh tempo'));
            }
        }

        return [
            'nilai_dasar' => round($nilaiDasar, 1),
            'penalti_waktu' => round($penalti, 1),
            'nilai_akhir' => max(0.0, min(100.0, round($nilaiDasar - $penalti, 1))),
            'hari_terlambat' => $terlambat,
            'status_ketepatan' => $status,
        ];
    }

    /** Lampirkan field skor ke tiap proker (dipakai getAllData). */
    public static function attachScores(array $prokers, array $logsByProker): array
    {
        foreach ($prokers as &$p) {
            $logs = $logsByProker[(string)($p['id_proker'] ?? '')] ?? [];
            $score = self::score($p, $logs);
            $p['nilai_dasar'] = $score['nilai_dasar'];
            $p['penalti_waktu'] = $score['penalti_waktu'];
            $p['nilai_akhir'] = $score['nilai_akhir'];
            $p['hari_terlambat'] = $score['hari_terlambat'];
            $p['status_ketepatan'] = $score['status_ketepatan'];
        }
        unset($p);
        return $prokers;
    }
}
