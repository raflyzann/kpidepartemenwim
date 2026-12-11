<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\RealisasiService;

final class RealisasiController extends Controller
{
    public function add(): void
    {
        Response::json(RealisasiService::create($this->user, $this->request->payload(), $this->config));
    }

    public function edit(): void
    {
        Response::json(RealisasiService::update($this->user, $this->request->payload(), $this->config));
    }

    public function approve(): void
    {
        $this->requireAdmin();
        Response::json(RealisasiService::approve($this->user, $this->request->payload()));
    }

    public function reject(): void
    {
        $this->requireAdmin();
        Response::json(RealisasiService::reject($this->user, $this->request->payload()));
    }

    public function delete(): void
    {
        Response::json(RealisasiService::delete($this->user, $this->request->payload()));
    }
}
