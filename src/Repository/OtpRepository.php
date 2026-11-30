<?php

declare(strict_types=1);

namespace GopayGateway\Repository;

use GopayGateway\Database\Database;

/** Server-side storage for in-flight OTP challenges. */
final class OtpRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id, int $tenantId): ?array
    {
        $statement = $this->database->pdo()->prepare(
            'SELECT * FROM otp_requests WHERE id = ? AND tenant_id = ?'
        );
        $statement->execute([$id, $tenantId]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function findAny(int $id): ?array
    {
        $statement = $this->database->pdo()->prepare('SELECT * FROM otp_requests WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function latestForTenant(int $tenantId): ?array
    {
        $statement = $this->database->pdo()->prepare(
            'SELECT * FROM otp_requests WHERE tenant_id = ? ORDER BY id DESC LIMIT 1'
        );
        $statement->execute([$tenantId]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed> */
    public function create(
        int $tenantId,
        string $phone,
        string $otpToken,
        int $otpLength,
        int $ttlSeconds,
        string $uniqueId = '',
    ): array {
        $now = time();
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            INSERT INTO otp_requests (tenant_id, otp_token, phone_number, otp_length, unique_id, expires_at, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            SQL);
        $statement->execute([
            $tenantId,
            $otpToken,
            $phone,
            $otpLength,
            $uniqueId,
            gmdate('Y-m-d\TH:i:s\Z', $now + $ttlSeconds),
            gmdate('Y-m-d\TH:i:s\Z', $now),
        ]);
        $id = (int) $this->database->pdo()->lastInsertId();

        return $this->find($id, $tenantId) ?? [];
    }

    public function consume(int $id): void
    {
        $statement = $this->database->pdo()->prepare('DELETE FROM otp_requests WHERE id = ?');
        $statement->execute([$id]);
    }

    public function prune(): int
    {
        $statement = $this->database->pdo()->prepare('DELETE FROM otp_requests WHERE expires_at < ?');
        $statement->execute([now_utc()]);

        return $statement->rowCount();
    }
}
