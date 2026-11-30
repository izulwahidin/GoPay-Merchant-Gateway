<?php

declare(strict_types=1);

namespace GopayGateway\Database;

use PDO;

/** Applies versioned SQL files exactly once. */
final class Migrator
{
    public function __construct(private readonly Database $database)
    {
    }

    /** @return list<string> applied migration versions */
    public function migrate(): array
    {
        $pdo = $this->database->pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version TEXT PRIMARY KEY,
            applied_at TEXT NOT NULL
        )');

        $applied = [];
        foreach (glob(dirname(__DIR__) . '/Database/migrations/*.sql') ?: [] as $file) {
            $version = basename($file, '.sql');
            $statement = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE version = ?');
            $statement->execute([$version]);
            if ($statement->fetchColumn() !== false) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false || trim($sql) === '') {
                continue;
            }

            $pdo->beginTransaction();
            try {
                foreach ($this->splitStatements($sql) as $statementSql) {
                    $pdo->exec($statementSql);
                }
                $insert = $pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)');
                $insert->execute([$version, now_utc()]);
                $pdo->commit();
            } catch (\Throwable $exception) {
                $pdo->rollBack();
                throw $exception;
            }

            $applied[] = $version;
        }

        return $applied;
    }

    /** @return list<string> */
    private function splitStatements(string $sql): array
    {
        $sql = preg_replace('/--[^\n]*/', '', $sql) ?? $sql;

        return array_values(array_filter(
            array_map('trim', explode(';', $sql)),
            static fn (string $statement): bool => $statement !== ''
        ));
    }
}
