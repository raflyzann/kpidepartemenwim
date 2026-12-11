<?php

namespace App\Core;

/**
 * Database: lazy PDO factory.
 * Mendukung MySQL (produksi cPanel) dan SQLite (development/test lokal).
 */
final class Database
{
    private static ?\PDO $pdo = null;
    private static array $config = [];

    public static function configure(array $dbConfig): void
    {
        self::$config = $dbConfig;
    }

    public static function connection(): \PDO
    {
        if (self::$pdo instanceof \PDO) {
            return self::$pdo;
        }

        $cfg = self::$config;
        $driver = $cfg['driver'] ?? 'mysql';

        try {
            if ($driver === 'sqlite') {
                $path = $cfg['sqlite'];
                if (!is_dir(dirname($path))) {
                    mkdir(dirname($path), 0700, true);
                }
                self::$pdo = new \PDO('sqlite:' . $path, null, null, [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                ]);
                self::$pdo->exec('PRAGMA foreign_keys = ON');
            } else {
                $dsn = sprintf(
                    'mysql:host=%s;dbname=%s;charset=%s',
                    $cfg['host'],
                    $cfg['name'],
                    $cfg['charset']
                );
                self::$pdo = new \PDO($dsn, $cfg['user'], $cfg['pass'], [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                    \PDO::ATTR_EMULATE_PREPARES => false,
                ]);
            }
        } catch (\PDOException $e) {
            error_log('[MVC API] Koneksi database gagal: ' . $e->getMessage());
            Response::json([
                'success' => false,
                'message' => 'Layanan database sedang tidak tersedia. Silakan coba lagi nanti.',
            ], 500);
        }

        return self::$pdo;
    }

    /** Ekspresi waktu SQL yang portable untuk MySQL dan SQLite. */
    public static function now(): string
    {
        return (self::$config['driver'] ?? 'mysql') === 'sqlite'
            ? "datetime('now')"
            : 'NOW()';
    }

    /** Helper singkat: SELECT banyak baris. */
    public static function all(string $sql, array $params = []): array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Helper singkat: SELECT satu baris. */
    public static function one(string $sql, array $params = []): ?array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Helper singkat: INSERT/UPDATE/DELETE, mengembalikan jumlah baris. */
    public static function run(string $sql, array $params = []): int
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
