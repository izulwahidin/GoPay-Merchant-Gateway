<?php

declare(strict_types=1);

namespace GopayGateway\Domain;

use DateTimeImmutable;
use GopayGateway\Domain\Enums\PaymentStatus;

/** One dynamic QRIS payment request. */
final class Payment
{
    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $qrisId,
        public readonly string $trxId,
        public readonly int $amount,
        public readonly string $qrisCode,
        public readonly PaymentStatus $status,
        public readonly ?array $transaction,
        public readonly DateTimeImmutable $createdAt,
        public readonly DateTimeImmutable $expiresAt,
        public readonly ?DateTimeImmutable $paidAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $transaction = null;
        if (!empty($row['transaction_json'])) {
            $decoded = json_decode((string) $row['transaction_json'], true);
            $transaction = is_array($decoded) ? $decoded : null;
        }

        return new self(
            (int) $row['id'],
            (int) $row['tenant_id'],
            (string) $row['qris_id'],
            (string) $row['trx_id'],
            (int) $row['amount'],
            (string) $row['qris_code'],
            PaymentStatus::from((string) $row['status']),
            $transaction,
            new DateTimeImmutable((string) $row['created_at']),
            new DateTimeImmutable((string) $row['expires_at']),
            empty($row['paid_at']) ? null : new DateTimeImmutable((string) $row['paid_at']),
        );
    }

    public function isExpired(): bool
    {
        return $this->expiresAt->getTimestamp() <= time();
    }

    /** Status untuk ditampilkan: QR PENDING yang sudah lewat waktu tampil EXPIRED. */
    public function effectiveStatus(): PaymentStatus
    {
        if ($this->status === PaymentStatus::Pending && $this->isExpired()) {
            return PaymentStatus::Expired;
        }

        return $this->status;
    }
}
