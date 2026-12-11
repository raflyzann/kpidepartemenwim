<?php

namespace App\Core;

/**
 * App: front controller / bootstrap.
 * Alur: Request → Router → (Auth) → Controller → Response.
 * Aksi yang belum terdaftar di rute diteruskan ke backend lama (migrasi bertahap).
 */
final class App
{
    private array $config;
    private Request $request;
    private Router $router;

    public function __construct()
    {
        $this->config = require dirname(__DIR__, 2) . '/config/app.php';
        $this->request = new Request();
        $this->router = new Router(require dirname(__DIR__, 2) . '/config/routes.php');

        Database::configure($this->config['db']);
    }

    public function run(): void
    {
        if ($this->request->method() === 'OPTIONS') {
            Response::cors($this->config['cors_origins'], $this->request->origin());
            http_response_code(200);
            exit();
        }

        $action = $this->request->action();

        // GET / tanpa action bukan error: tampilkan status API.
        if ($action === '') {
            $this->showStatus();
        }

        $route = $this->router->match($action);

        // BELUM dimigrasi → serahkan ke backend lama, frontend tetap berfungsi.
        if ($route === null) {
            $legacy = (string)($this->config['legacy_api'] ?? '');
            if ($legacy === '') {
                Response::cors($this->config['cors_origins'], $this->request->origin());
                Response::error(
                    'Aksi "' . $action . '" belum dimigrasi dan bridge legacy sedang dinonaktifkan.',
                    200,
                    ['tersedia' => $this->router->actions()]
                );
            }
            LegacyBridge::handle($legacy);
        }

        // Sudah dimigrasi → kirim header keamanan & CORS dari aplikasi baru.
        Response::cors($this->config['cors_origins'], $this->request->origin());
        $this->guardOrigin();

        if ($action === 'ping' && $this->request->token() === '') {
            Response::success(['message' => 'MVC API aktif']);
        }

        $user = null;
        if (!$route['public']) {
            $user = Auth::authenticate($this->request->token());
            if ($user === null) {
                Response::sessionExpired();
            }
            Auth::pruneSessions();
        }

        $controllerClass = $route['controller'];
        if (!class_exists($controllerClass)) {
            Response::error('Controller tidak ditemukan: ' . $controllerClass, 500);
        }

        /** @var Controller $controller */
        $controller = new $controllerClass(
            $this->request,
            Database::connection(),
            $user ?? [],
            $this->request->token(),
            $this->config
        );

        $method = $route['method'];
        if (!method_exists($controller, $method)) {
            Response::error('Method tidak ditemukan: ' . $method, 500);
        }

        try {
            $controller->{$method}();
        } catch (\Throwable $e) {
            error_log('[MVC API] Error ' . $action . ': ' . $e->getMessage());
            Response::json([
                'success' => false,
                'message' => $this->config['debug'] ? $e->getMessage() : 'Terjadi kesalahan pada server.',
            ], 500);
        }

        Response::error('Aksi tidak menghasilkan respons');
    }

    /** Halaman/status ringan untuk GET / tanpa action. */
    private function showStatus(): void
    {
        Response::cors($this->config['cors_origins'], $this->request->origin());

        if (strpos(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html') !== false) {
            $appName = $this->config['app_name'];
            $actions = $this->router->actions();
            $driver = $this->config['db']['driver'] ?? 'mysql';
            require dirname(__DIR__, 2) . '/app/Views/status.php';
            exit();
        }

        Response::success([
            'message' => 'KPI MVC API aktif. Kirim POST JSON: { action, token, payload }.',
            'driver' => $this->config['db']['driver'] ?? 'mysql',
            'actions' => $this->router->actions(),
        ]);
    }

    /**
     * Origin check: hanya domain yang diizinkan yang boleh memanggil API
     * dari browser. Request tanpa Origin (server-side/curl) tetap diterima.
     */
    private function guardOrigin(): void
    {
        $origin = $this->request->origin();
        if ($origin === '') {
            return;
        }
        if (!in_array($origin, $this->config['cors_origins'], true)) {
            Response::error('Origin tidak diizinkan', 403);
        }
    }
}
