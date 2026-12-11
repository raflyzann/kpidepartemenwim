<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Models\DepartemenModel;
use App\Models\ProkerModel;
use App\Models\RealisasiModel;
use App\Services\DataService;
use App\Services\KetercapaianService;

final class DataController extends Controller
{
    /** Semua data aplikasi + skor yang dihitung di server. */
    public function getAllData(): void
    {
        Response::json(DataService::getAllData($this->user));
    }

    /** Capaian target Umum & Primer — sumber kebenaran untuk dashboard. */
    public function getKetercapaianTarget(): void
    {
        $filterYear = trim((string)(
            $this->request->input('filterYear')
            ?: $this->request->input('tahun')
            ?: ''
        ));

        $response = KetercapaianService::calculate(
            DepartemenModel::allOrdered(),
            ProkerModel::allForUser($this->user),
            RealisasiModel::groupByProker(RealisasiModel::allForUser($this->user)),
            $filterYear,
            $this->user
        );

        Response::json($response);
    }
}
