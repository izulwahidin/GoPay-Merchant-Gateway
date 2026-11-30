<?php

declare(strict_types=1);

namespace GopayGateway\Repository;

use GopayGateway\Database\Database;
use GopayGateway\Domain\GopaySession;

final class SessionRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function find(int $tenantId): ?GopaySession
    {
        $statement = $this->database->pdo()->prepare('SELECT * FROM gopay_sessions WHERE tenant_id = ?');
        $statement->execute([$tenantId]);
        $row = $statement->fetch();

        return $row === false ? null : GopaySession::fromRow($row);
    }

    /** @param array<string, mixed> $data */
    public function save(int $tenantId, array $data): GopaySession
    {
        $now = now_utc();
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            INSERT INTO gopay_sessions (
                tenant_id, phone_number, merchant_id, outlet_name, access_token,
                refresh_token, cookie, expires_at, updated_at
            ) VALUES (
                :tenant_id, :phone_number, :merchant_id, :outlet_name, :access_token,
                :refresh_token, :cookie, :expires_at, :updated_at
            )
            ON CONFLICT(tenant_id) DO UPDATE SET
                phone_number = excluded.phone_number,
                merchant_id = excluded.merchant_id,
                outlet_name = excluded.outlet_name,
                access_token = excluded.access_token,
                refresh_token = excluded.refresh_token,
                cookie = excluded.cookie,
                expires_at = excluded.expires_at,
                updated_at = excluded.updated_at
            SQL);
        $statement->execute([
            ':tenant_id' => $tenantId,
            ':phone_number' => $data['phone_number'],
            ':merchant_id' => $data['merchant_id'] ?? '',
            ':outlet_name' => $data['outlet_name'] ?? '',
            ':access_token' => $data['access_token'],
            ':refresh_token' => $data['refresh_token'],
            ':cookie' => $data['cookie'] ?? '',
            ':expires_at' => $data['expires_at'],
            ':updated_at' => $now,
        ]);

        return $this->find($tenantId);
    }

    public function delete(int $tenantId): void
    {
        $statement = $this->database->pdo()->prepare('DELETE FROM gopay_sessions WHERE tenant_id = ?');
        $statement->execute([$tenantId]);
    }
}
