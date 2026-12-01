<?php

declare(strict_types=1);

namespace GopayGateway\Domain;

/** A merchant account that owns its own credentials, QRIS and webhook. */
final class Tenant
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly string $phoneNumber,
        public readonly string $apiKeyHash,
        public readonly string $apiKeyPrefix,
        public readonly string $qrisStatic,
        public readonly string $merchantId,
        public readonly ?int $qrisTtlSeconds,
        public readonly string $outletName,
        public readonly ?string $webhookUrl,
        public readonly ?string $webhookSecret,
        public readonly bool $webhookEnabled,
        public readonly string $status,
        public readonly bool $isAdmin,
        public readonly string $createdAt,
        public readonly string $updatedAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['slug'],
            (string) $row['phone_number'],
            (string) $row['api_key_hash'],
            (string) $row['api_key_prefix'],
            (string) $row['qris_static'],
            (string) ($row['merchant_id'] ?? ''),
            isset($row['qris_ttl_seconds']) && $row['qris_ttl_seconds'] !== null
                ? (int) $row['qris_ttl_seconds']
                : null,
            (string) ($row['outlet_name'] ?? ''),
            isset($row['webhook_url']) && $row['webhook_url'] !== '' ? (string) $row['webhook_url'] : null,
            isset($row['webhook_secret']) && $row['webhook_secret'] !== '' ? (string) $row['webhook_secret'] : null,
            (bool) ($row['webhook_enabled'] ?? false),
            (string) ($row['status'] ?? 'active'),
            (bool) ($row['is_admin'] ?? false),
            (string) $row['created_at'],
            (string) $row['updated_at'],
        );
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function hasWebhook(): bool
    {
        return $this->webhookEnabled && $this->webhookUrl !== null && $this->webhookUrl !== '';
    }

    /** Per-tenant QRIS lifetime in seconds, falling back to the global config. */
    public function qrisTtl(int $fallback): int
    {
        return $this->qrisTtlSeconds !== null && $this->qrisTtlSeconds > 0
            ? $this->qrisTtlSeconds
            : $fallback;
    }
}
