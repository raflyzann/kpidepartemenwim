<?php

namespace App\Core;

/**
 * Router: memetakan nama action ke Controller@method.
 * Daftar rute ada di config/routes.php — menambah aksi baru tinggal edit di sana.
 */
final class Router
{
    private array $routes;

    public function __construct(array $routes)
    {
        $this->routes = $routes;
    }

    public function match(string $action): ?array
    {
        if (!isset($this->routes[$action])) {
            return null;
        }

        $route = $this->routes[$action];

        return [
            'controller' => $route[0],
            'method' => $route[1],
            'public' => (bool)($route['public'] ?? false),
        ];
    }

    /** Aksi yang boleh dipanggil tanpa token. */
    public function isPublic(string $action): bool
    {
        return isset($this->routes[$action]['public']) && $this->routes[$action]['public'] === true;
    }

    /** Semua action yang sudah dimigrasi (untuk halaman status). */
    public function actions(): array
    {
        return array_keys($this->routes);
    }
}
