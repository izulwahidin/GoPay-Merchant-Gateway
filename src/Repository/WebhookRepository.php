<?php

declare(strict_types=1);

namespace GopayGateway\Repository;

use GopayGateway\Database\Database;
use GopayGateway\Domain\Enums\DeliveryStatus;

final class WebhookRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $statement = $this->database->pdo()->prepare('SELECT * FROM webhook_deliveries WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public function due(int $limit = 50): array
    {
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            SELECT * FROM webhook_deliveries
            WHERE status = ? AND next_attempt_at <= ?
            ORDER BY next_attempt_at, id
            LIMIT ?
            SQL);
        $statement->execute([DeliveryStatus::Pending->value, now_utc(), $limit]);

        return $statement->fetchAll() ?: [];
    }

    /** @return list<array<string, mixed>> */
    public function forTenant(int $tenantId, int $limit = 50): array
    {
        $statement = $this->database->pdo()->prepare(
            'SELECT * FROM webhook_deliveries WHERE tenant_id = ? ORDER BY id DESC LIMIT ?'
        );
        $statement->execute([$tenantId, $limit]);

        return $statement->fetchAll() ?: [];
    }

    /** @return array<string, mixed> */
    public function enqueue(int $tenantId, string $event, array $payload, string $url, string $secret): array
    {
        $now = now_utc();
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            INSERT INTO webhook_deliveries (
                tenant_id, event, payload, url, webhook_secret, status, attempts, next_attempt_at, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?)
            SQL);
        $statement->execute([
            $tenantId,
            $event,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $url,
            $secret,
            DeliveryStatus::Pending->value,
            $now,
            $now,
            $now,
        ]);
        $id = (int) $this->database->pdo()->lastInsertId();

        return $this->find($id) ?? [];
    }

    /** Re-sign queued deliveries after a tenant rotates its webhook secret. */
    public function updatePendingSecrets(int $tenantId, string $secret): void
    {
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            UPDATE webhook_deliveries
            SET webhook_secret = ?, updated_at = ?
            WHERE tenant_id = ? AND status = 'PENDING'
            SQL);
        $statement->execute([$secret, now_utc(), $tenantId]);
    }

    /** @param array<string, mixed> $updates */
    public function update(int $id, array $updates): void
    {
        if ($updates === []) {
            return;
        }
        $updates['updated_at'] = now_utc();
        $columns = [];
        $values = [];
        foreach ($updates as $column => $value) {
            $columns[] = "{$column} = :{$column}";
            $values[":{$column}"] = $value;
        }
        $values[':id'] = $id;
        $this->database->pdo()
            ->prepare('UPDATE webhook_deliveries SET ' . implode(', ', $columns) . ' WHERE id = :id')
            ->execute($values);
    }
}
