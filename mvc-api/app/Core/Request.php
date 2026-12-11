<?php

namespace App\Core;

/**
 * Request: satu-satunya tempat membaca input (JSON body, query, header).
 * Controller tidak pernah mengakses $_POST / php://input langsung.
 */
final class Request
{
    private ?array $body = null;

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public function origin(): string
    {
        return $_SERVER['HTTP_ORIGIN'] ?? '';
    }

    public function body(): array
    {
        if ($this->body !== null) {
            return $this->body;
        }

        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw ?: '', true);

        if (is_array($decoded)) {
            $this->body = $decoded;
            return $this->body;
        }

        // Kompatibilitas dengan pemanggilan via form/GET (backend lama melakukan hal serupa)
        $this->body = [];
        if (!empty($_REQUEST['action'])) {
            $this->body['action'] = $_REQUEST['action'];
            $this->body['token'] = $_REQUEST['token'] ?? '';
            $payload = $_REQUEST['payload'] ?? [];
            $this->body['payload'] = is_array($payload)
                ? $payload
                : (json_decode($payload ?: '', true) ?: []);
        }

        return $this->body;
    }

    public function action(): string
    {
        return trim((string)($this->body()['action'] ?? $_GET['action'] ?? ''));
    }

    public function token(): string
    {
        return trim((string)($this->body()['token'] ?? $_GET['token'] ?? ''));
    }

    public function payload(): array
    {
        $payload = $this->body()['payload'] ?? [];
        return is_array($payload) ? $payload : [];
    }

    public function query(string $key, $default = null)
    {
        return $_GET[$key] ?? $default;
    }

    public function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }

    public function userAgent(): string
    {
        return $_SERVER['HTTP_USER_AGENT'] ?? '';
    }

    /**
     * Ambil nilai dari payload, lalu fallback ke query string.
     * Berguna untuk aksi lama yang masih mengirim parameter via GET.
     */
    public function input(string $key, $default = null)
    {
        $payload = $this->payload();
        if (array_key_exists($key, $payload)) {
            return $payload[$key];
        }
        return $_GET[$key] ?? $default;
    }
}
