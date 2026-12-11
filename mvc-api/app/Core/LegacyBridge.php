<?php

namespace App\Core;

/**
 * LegacyBridge: menjembatani aksi yang BELUM dimigrasi ke backend lama.
 *
 * Cara kerja:
 * - Front controller belum mengirim header apa pun ketika bridge dipanggil.
 * - File backend lama (backend-cpanel/index.php) akan membaca php://input,
 *   melakukan auth, memproses aksi, lalu exit().
 * - Dengan ini frontend tidak perlu diubah sama sekali selama migrasi bertahap.
 */
final class LegacyBridge
{
    public static function handle(string $legacyPath): void
    {
        if (!is_file($legacyPath)) {
            Response::error('Backend legacy tidak ditemukan: ' . $legacyPath, 500);
        }

        require $legacyPath;
        Response::error('Aksi tidak diproses oleh backend legacy');
    }
}
