<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\ProkerService;

/** Controller proker: tipis, hanya orkestrasi + otorisasi role. */
final class ProkerController extends Controller
{
    public function add(): void
    {
        Response::json(ProkerService::create($this->user, $this->request->payload()));
    }

    public function edit(): void
    {
        Response::json(ProkerService::edit($this->user, $this->request->payload()));
    }

    public function editSchedule(): void
    {
        Response::json(ProkerService::editSchedule($this->user, $this->request->payload()));
    }

    public function delete(): void
    {
        Response::json(ProkerService::remove($this->user, $this->request->payload()));
    }

    public function restore(): void
    {
        Response::json(ProkerService::restore($this->user, $this->request->payload()));
    }

    public function approve(): void
    {
        $this->requireAdmin();
        Response::json(ProkerService::approve($this->user, $this->request->payload()));
    }

    public function reject(): void
    {
        $this->requireAdmin();
        Response::json(ProkerService::reject($this->user, $this->request->payload()));
    }

    public function updateStatus(): void
    {
        Response::json(ProkerService::updateStatus($this->user, $this->request->payload()));
    }

    public function duplicate(): void
    {
        Response::json(ProkerService::duplicate($this->user, $this->request->payload()));
    }

    public function logs(): void
    {
        Response::json(ProkerService::logsByProker($this->user, $this->request->payload()));
    }
}
