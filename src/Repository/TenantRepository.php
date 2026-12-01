<?php

declare(strict_types=1);

namespace GopayGateway\Repository;

use GopayGateway\Database\Database;
use GopayGateway\Domain\Tenant;

final class TenantRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function find(int $id): ?Tenant
    {
        $statement = $this->database->pdo()->prepare('SELECT * FROM tenants WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row === false ? null : Tenant::fromRow($row);
    }

    public function findByApiKeyHash(string $hash): ?Tenant
    {
        $statement = $this->database->pdo()->prepare('SELECT * FROM tenants WHERE api_key_hash = ?');
        $statement->execute([$hash]);
        $row = $statement->fetch();

        return $row === false ? null : Tenant::fromRow($row);
    }

    public function findByPhone(string $phone): ?Tenant
    {
        $statement = $this->database->pdo()->prepare('SELECT * FROM tenants WHERE phone_number = ?');
        $statement->execute([$phone]);
        $row = $statement->fetch();

        return $row === false ? null : Tenant::fromRow($row);
    }

    /** @return list<Tenant> */
    public function all(): array
    {
        $rows = $this->database->pdo()->query('SELECT * FROM tenants ORDER BY id')->fetchAll();

        return array_map(static fn (array $row): Tenant => Tenant::fromRow($row), $rows ?: []);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): Tenant
    {
        $now = now_utc();
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            INSERT INTO tenants (
                name, slug, phone_number, api_key_hash, api_key_prefix, qris_static,
                merchant_id, qris_ttl_seconds, outlet_name, webhook_url, webhook_secret, webhook_enabled,
                status, is_admin, created_at, updated_at
            ) VALUES (
                :name, :slug, :phone_number, :api_key_hash, :api_key_prefix, :qris_static,
                :merchant_id, :qris_ttl_seconds, :outlet_name, :webhook_url, :webhook_secret, :webhook_enabled,
                'active', :is_admin, :created_at, :updated_at
            )
            SQL);
        $statement->execute([
            ':name' => $data['name'],
            ':slug' => $data['slug'],
            ':phone_number' => $data['phone_number'],
            ':api_key_hash' => $data['api_key_hash'],
            ':api_key_prefix' => $data['api_key_prefix'],
            ':qris_static' => $data['qris_static'],
            ':merchant_id' => $data['merchant_id'] ?? '',
            ':qris_ttl_seconds' => $data['qris_ttl_seconds'] ?? null,
            ':outlet_name' => $data['outlet_name'] ?? '',
            ':webhook_url' => $data['webhook_url'] ?? null,
            ':webhook_secret' => $data['webhook_secret'] ?? null,
            ':webhook_enabled' => (int) ($data['webhook_enabled'] ?? false),
            ':is_admin' => (int) ($data['is_admin'] ?? false),
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        return $this->find((int) $this->database->pdo()->lastInsertId());
    }

    /** @param array<string, mixed> $changes */
    public function update(int $id, array $changes): void
    {
        if ($changes === []) {
            return;
        }
        $changes['updated_at'] = now_utc();
        $columns = [];
        $values = [];
        foreach ($changes as $column => $value) {
            $columns[] = "{$column} = :{$column}";
            $values[":{$column}"] = $value;
        }
        $values[':id'] = $id;
        $sql = 'UPDATE tenants SET ' . implode(', ', $columns) . ' WHERE id = :id';
        $this->database->pdo()->prepare($sql)->execute($values);
    }

    public function count(): int
    {
        return (int) $this->database->pdo()->query('SELECT COUNT(*) FROM tenants')->fetchColumn();
    }
}
