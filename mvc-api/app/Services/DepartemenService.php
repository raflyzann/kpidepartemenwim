<?php

namespace App\Services;

use App\Models\DepartemenModel;
use App\Support\Security;

/**
 * DepartemenService: aturan bisnis master departemen.
 * Otorisasi dan sanitasi dipaksa di sini — bukan di browser.
 */
final class DepartemenService
{
    public static function create(array $user, array $payload): array
    {
        $nama = Security::sanitize((string)($payload['nama_departemen'] ?? ''));
        if (trim((string)$nama) === '') {
            return ['success' => false, 'message' => 'Nama departemen wajib diisi'];
        }

        $id = 'dept_' . time() . '-' . bin2hex(random_bytes(2));
        DepartemenModel::create(
            $id,
            (string)$nama,
            Security::sanitize((string)($payload['id_ketua'] ?? ''))
        );

        return [
            'success' => true,
            'message' => 'Departemen berhasil ditambahkan',
            'id_departemen' => $id,
        ];
    }

    public static function update(array $payload): array
    {
        $id = (string)($payload['id_departemen'] ?? '');
        if ($id === '') {
            return ['success' => false, 'message' => 'ID departemen wajib diisi'];
        }

        DepartemenModel::update(
            $id,
            Security::sanitize((string)($payload['nama_departemen'] ?? '')),
            Security::sanitize((string)($payload['id_ketua'] ?? ''))
        );

        return ['success' => true, 'message' => 'Departemen berhasil diubah'];
    }

    public static function delete(array $payload): array
    {
        $id = (string)($payload['id_departemen'] ?? '');
        if ($id === '') {
            return ['success' => false, 'message' => 'ID departemen wajib diisi'];
        }

        if (DepartemenModel::countActiveProker($id) > 0) {
            return ['success' => false, 'message' => 'Departemen tidak dapat dihapus karena masih memiliki program kerja aktif'];
        }

        DepartemenModel::delete($id);
        return ['success' => true, 'message' => 'Departemen berhasil dihapus'];
    }
}
