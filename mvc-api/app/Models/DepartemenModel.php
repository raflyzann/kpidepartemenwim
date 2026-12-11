<?php

namespace App\Models;

final class DepartemenModel extends Model
{
    public static function allOrdered(): array
    {
        return self::all("SELECT * FROM departemen ORDER BY nama_departemen ASC");
    }

    public static function find(string $id): ?array
    {
        return self::one("SELECT * FROM departemen WHERE id_departemen = ? LIMIT 1", [$id]);
    }

    public static function create(string $id, string $nama, string $idKetua): void
    {
        self::run(
            "INSERT INTO departemen (id_departemen, nama_departemen, id_ketua) VALUES (?, ?, ?)",
            [$id, $nama, $idKetua]
        );
    }

    public static function update(string $id, string $nama, string $idKetua): void
    {
        self::run(
            "UPDATE departemen SET nama_departemen = ?, id_ketua = ? WHERE id_departemen = ?",
            [$nama, $idKetua, $id]
        );
    }

    public static function countActiveProker(string $id): int
    {
        return (int)self::db()->query(
            "SELECT COUNT(*) FROM proker WHERE id_departemen = " . self::db()->quote($id) . " AND is_deleted = 'false'"
        )->fetchColumn();
    }

    public static function delete(string $id): void
    {
        self::run("DELETE FROM departemen WHERE id_departemen = ?", [$id]);
    }
}
