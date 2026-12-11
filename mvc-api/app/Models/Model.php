<?php

namespace App\Models;

use App\Core\Database;

/** Base Model: akses database bersama untuk semua model. */
abstract class Model
{
    protected static function db(): \PDO
    {
        return Database::connection();
    }

    protected static function all(string $sql, array $params = []): array
    {
        return Database::all($sql, $params);
    }

    protected static function one(string $sql, array $params = []): ?array
    {
        return Database::one($sql, $params);
    }

    protected static function run(string $sql, array $params = []): int
    {
        return Database::run($sql, $params);
    }
}
