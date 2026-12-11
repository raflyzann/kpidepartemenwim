<?php

namespace App\Services;

use App\Support\Format;
use App\Support\Security;

/** Upload berkas LPJ (validasi ekstensi, ukuran, dan magic bytes). */
final class UploadService
{
    public static function handle(array $payload, array $config): array
    {
        $fileData = $payload['fileData'] ?? $payload['file_data'] ?? '';
        $fileName = trim((string)($payload['fileName'] ?? $payload['file_name'] ?? ''));

        if (empty($fileData) && !empty($payload['file_lpj']) && strpos((string)$payload['file_lpj'], 'base64,') !== false) {
            $parts = explode('base64,', (string)$payload['file_lpj'], 2);
            $fileData = $parts[1] ?? '';
            if ($fileName === '') $fileName = 'LPJ_' . time() . '.pdf';
        }

        if ($fileData === '' || $fileName === '') {
            return ['ok' => false, 'message' => 'Berkas LPJ tidak ditemukan dalam data unggahan.'];
        }

        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
        if (!in_array($ext, $allowed, true)) {
            return ['ok' => false, 'message' => 'Berkas LPJ wajib berformat PDF, Word, atau Gambar (.jpg/.png).'];
        }

        $fileData = preg_replace('#^data:[\w/\-+.]+;base64,#i', '', (string)$fileData);
        $fileData = str_replace(' ', '+', trim($fileData));
        $binary = base64_decode($fileData, true);
        if ($binary === false || $binary === '') {
            $binary = base64_decode($fileData);
        }
        if (!$binary) {
            return ['ok' => false, 'message' => 'Data berkas LPJ tidak valid atau rusak.'];
        }
        if (strlen($binary) > 8 * 1024 * 1024) {
            return ['ok' => false, 'message' => 'Ukuran berkas melebihi batas 8 MB.'];
        }

        $signatures = [
            'pdf' => ['%PDF'],
            'doc' => ["\xD0\xCF\x11\xE0", "PK\x03\x04"],
            'docx' => ["PK\x03\x04"],
            'jpg' => ["\xFF\xD8\xFF"],
            'jpeg' => ["\xFF\xD8\xFF"],
            'png' => ["\x89PNG\r\n\x1A\n"],
        ];
        $valid = false;
        foreach ($signatures[$ext] as $sig) {
            if (strncmp($binary, $sig, strlen($sig)) === 0) {
                $valid = true;
                break;
            }
        }
        if (!$valid) {
            return ['ok' => false, 'message' => 'Isi berkas tidak sesuai dengan format ekstensinya.'];
        }

        $dir = $config['upload_dir'] ?? '';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'message' => 'Gagal membuat folder upload. Periksa permission 755.'];
        }

        $safeName = 'LPJ_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (@file_put_contents($dir . $safeName, $binary) === false) {
            return ['ok' => false, 'message' => 'Gagal menyimpan berkas. Periksa permission folder upload.'];
        }

        $base = rtrim((string)($config['upload_url'] ?? ''), '/');
        return ['ok' => true, 'url' => $base . '/' . $safeName];
    }

    public static function hasUpload(array $payload): bool
    {
        return !empty($payload['fileData']) || !empty($payload['file_data'])
            || !empty($payload['fileName']) || !empty($payload['file_name']);
    }

    public static function previewUrl(string $url): string
    {
        return Format::lpjPreviewUrl($url);
    }
}
