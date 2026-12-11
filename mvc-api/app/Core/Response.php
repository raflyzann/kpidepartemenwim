<?php

namespace App\Core;

/**
 * Response: satu-satunya tempat mengirim output ke client.
 */
final class Response
{
    private static bool $headersSent = false;

    public static function cors(array $allowedOrigins, string $origin): void
    {
        if (in_array($origin, $allowedOrigins, true)) {
            header("Access-Control-Allow-Origin: {$origin}");
            header('Vary: Origin');
        }
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https:; script-src 'self' 'unsafe-inline' https:; connect-src 'self' https:; font-src 'self' https:; frame-ancestors 'none'");
        self::$headersSent = true;
    }

    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit();
    }

    public static function success(array $extra = [], int $status = 200): void
    {
        self::json(array_merge(['success' => true], $extra), $status);
    }

    public static function error(string $message, int $status = 200, array $extra = []): void
    {
        self::json(array_merge(['success' => false, 'message' => $message], $extra), $status);
    }

    public static function sessionExpired(): void
    {
        self::json([
            'success' => false,
            'message' => 'Sesi berakhir, silakan login kembali',
            'sessionExpired' => true,
        ]);
    }

    public static function download(string $filePath, string $fileName, string $contentType): void
    {
        if (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . basename($fileName) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        readfile($filePath);
        exit();
    }
}
