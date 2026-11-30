<?php

declare(strict_types=1);

namespace GopayGateway\Database;

use PDO;
use PDOException;
use RuntimeException;

/** SQLite connection factory with sane defaults for a single-server gateway. */
final class Database
{
    private ?PDO $pdo = null;

    public function __construct(private readonly string $path)
    {
        // Refuse to open a database inside the public document root: SQLite
        // files must never be reachable over HTTP.
        $normalized = str_replace('\\', '/', $path);
        $publicRoot = str_replace('\\', '/', dirname(__DIR__, 2)) . '/public';
        if (str_starts_with($normalized, $publicRoot . '/')) {
            throw new RuntimeException('DB_PATH tidak boleh berada di dalam folder public/');
        }
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $directory = dirname($this->path);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException("Cannot create database directory: {$directory}");
        }

        try {
            $pdo = new PDO('sqlite:' . $this->path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 10,
            ]);
        } catch (PDOException $exception) {
            throw new RuntimeException('Cannot open SQLite database: ' . $exception->getMessage(), 0, $exception);
        }

        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 10000');
        $pdo->exec('PRAGMA synchronous = NORMAL');

        // Token, API key hashes and webhook secrets live here: keep the file
        // readable/writable only by the account running the app.
        @chmod($this->path, 0600);

        return $this->pdo = $pdo;
    }
}
