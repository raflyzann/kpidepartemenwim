<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;
use App\Services\AuthService;

final class AuthController extends Controller
{
    public function ping(): void
    {
        Response::success(['message' => 'Sesi aktif', 'user' => [
            'id_user' => $this->user['id_user'] ?? null,
            'role' => $this->user['role'] ?? null,
        ]]);
    }

    public function login(): void
    {
        $payload = $this->request->payload();
        $email = (string)($payload['email'] ?? '');
        $pin = (string)($payload['pin'] ?? '');

        Response::json(AuthService::login(
            $email,
            $pin,
            $this->request->ip(),
            $this->request->userAgent()
        ));
    }

    public function logout(): void
    {
        Response::json(AuthService::logout($this->user, $this->token));
    }

    public function changeOwnPassword(): void
    {
        Response::json(AuthService::changeOwnPassword($this->user, $this->token, $this->request->payload()));
    }
}
