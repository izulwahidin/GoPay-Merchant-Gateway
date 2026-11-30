<?php

declare(strict_types=1);

namespace GopayGateway\Domain;

use DateTimeImmutable;

/** GoPay merchant credentials belonging to one tenant. */
final class GopaySession
{
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $phoneNumber,
        public readonly string $merchantId,
        public readonly string $outletName,
        public readonly string $accessToken,
        public readonly string $refreshToken,
        public readonly string $cookie,
        public readonly DateTimeImmutable $expiresAt,
        public readonly DateTimeImmutable $updatedAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['tenant_id'],
            (string) $row['phone_number'],
            (string) ($row['merchant_id'] ?? ''),
            (string) ($row['outlet_name'] ?? ''),
            (string) $row['access_token'],
            (string) $row['refresh_token'],
            (string) ($row['cookie'] ?? ''),
            new DateTimeImmutable((string) $row['expires_at']),
            new DateTimeImmutable((string) $row['updated_at']),
        );
    }

    /** True when the token is expired or will expire within the given window. */
    public function isExpiring(int $seconds): bool
    {
        return $this->expiresAt->getTimestamp() - time() <= $seconds;
    }
}
