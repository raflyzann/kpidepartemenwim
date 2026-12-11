<?php

namespace App\Services;

use App\Models\DepartemenModel;
use App\Models\EvaluasiModel;
use App\Models\NotifikasiModel;
use App\Models\ProkerModel;
use App\Models\RealisasiModel;
use App\Models\UserModel;

/** DataService: menyusun payload getAllData sesuai kontrak API lama. */
final class DataService
{
    public static function getAllData(array $user): array
    {
        $departemen = DepartemenModel::allOrdered();
        $users = UserModel::list($user);
        $proker = ProkerModel::allForUser($user);
        $evaluasi = EvaluasiModel::allForUser($user);
        $realisasiLog = RealisasiModel::allForUser($user);
        $notifikasi = NotifikasiModel::forUser((string)($user['id_user'] ?? ''));

        $logsByProker = RealisasiModel::groupByProker($realisasiLog);
        $proker = ScoringService::attachScores($proker, $logsByProker);

        return [
            'success' => true,
            'data' => [
                'departemen' => $departemen,
                'users' => $users,
                'proker' => $proker,
                'evaluasi' => $evaluasi,
                'realisasiLog' => $realisasiLog,
                'notifikasi' => $notifikasi,
                'auditLog' => [],
                'loginHistory' => [],
            ],
        ];
    }
}
