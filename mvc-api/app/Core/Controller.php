<?php

namespace App\Core;

/**
 * Base Controller. Menyimpan dependency yang sama untuk semua controller.
 */
abstract class Controller
{
    protected Request $request;
    protected \PDO $db;
    protected array $user;
    protected string $token;
    protected array $config;

    public function __construct(Request $request, \PDO $db, array $user, string $token, array $config)
    {
        $this->request = $request;
        $this->db = $db;
        $this->user = $user;
        $this->token = $token;
        $this->config = $config;
    }

    protected function ok(array $extra = []): void
    {
        Response::success($extra);
    }

    protected function fail(string $message, array $extra = []): void
    {
        Response::error($message, 200, $extra);
    }

    protected function requireAdmin(): void
    {
        if (!Auth::isAdmin($this->user)) {
            $this->fail('Akses ditolak: hanya Admin yang dapat melakukan aksi ini');
        }
    }

    protected function requireSuperAdmin(): void
    {
        if (!Auth::isSuperAdmin($this->user)) {
            $this->fail('Akses ditolak: hanya Super Admin yang dapat melakukan aksi ini');
        }
    }
}
