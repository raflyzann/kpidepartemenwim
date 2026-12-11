<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Models\LogModel;
use App\Services\DepartemenService;

/** Controller: hanya mengorkestrasi request → service → response. */
final class DepartemenController extends Controller
{
    public function add(): void
    {
        $this->requireAdmin();
        $payload = $this->request->payload();
        $result = DepartemenService::create($this->user, $payload);

        if (!empty($result['success'])) {
            LogModel::audit($this->user, 'Tambah Departemen', 'Departemen', 'Menambahkan: ' . ($payload['nama_departemen'] ?? ''));
        }
        Response::json($result);
    }

    public function edit(): void
    {
        $this->requireAdmin();
        $result = DepartemenService::update($this->request->payload());
        Response::json($result);
    }

    public function delete(): void
    {
        $this->requireAdmin();
        $payload = $this->request->payload();
        $result = DepartemenService::delete($payload);

        if (!empty($result['success'])) {
            LogModel::audit($this->user, 'Hapus Departemen', 'Departemen', 'Menghapus departemen: ' . ($payload['id_departemen'] ?? ''));
        }
        Response::json($result);
    }
}
