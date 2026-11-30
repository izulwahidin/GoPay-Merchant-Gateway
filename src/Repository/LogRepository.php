<?php

declare(strict_types=1);

namespace GopayGateway\Repository;

use GopayGateway\Database\Database;

final class LogRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function append(?int $tenantId, string $level, string $message, ?array $context = null): void
    {
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            INSERT INTO activity_logs (tenant_id, level, message, context, created_at)
            VALUES (?, ?, ?, ?, ?)
            SQL);
        $statement->execute([
            $tenantId,
            strtoupper($level),
            $message,
            $context === null ? null : json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            now_utc(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function latest(?int $tenantId, int $limit = 50): array
    {
        if ($tenantId === null) {
            $statement = $this->database->pdo()->prepare(
                'SELECT * FROM activity_logs ORDER BY id DESC LIMIT ?'
            );
            $statement->bindValue(1, $limit, \PDO::PARAM_INT);
        } else {
            $statement = $this->database->pdo()->prepare(
                'SELECT * FROM activity_logs WHERE tenant_id = ? ORDER BY id DESC LIMIT ?'
            );
            $statement->bindValue(1, $tenantId, \PDO::PARAM_INT);
            $statement->bindValue(2, $limit, \PDO::PARAM_INT);
        }
        $statement->execute();

        return $statement->fetchAll() ?: [];
    }

    public function prune(int $keep): int
    {
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            DELETE FROM activity_logs
            WHERE id NOT IN (SELECT id FROM activity_logs ORDER BY id DESC LIMIT ?)
            SQL);
        $statement->bindValue(1, $keep, \PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount();
    }
}
