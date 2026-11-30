<?php

declare(strict_types=1);

namespace GopayGateway\Repository;

use GopayGateway\Database\Database;
use GopayGateway\Domain\Enums\PaymentStatus;
use GopayGateway\Domain\Payment;

final class PaymentRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function find(string $qrisId): ?Payment
    {
        $statement = $this->database->pdo()->prepare('SELECT * FROM payments WHERE qris_id = ?');
        $statement->execute([$qrisId]);
        $row = $statement->fetch();

        return $row === false ? null : Payment::fromRow($row);
    }

    public function findByTrxId(string $trxId): ?Payment
    {
        $statement = $this->database->pdo()->prepare('SELECT * FROM payments WHERE trx_id = ?');
        $statement->execute([$trxId]);
        $row = $statement->fetch();

        return $row === false ? null : Payment::fromRow($row);
    }

    public function findById(int $id): ?Payment
    {
        $statement = $this->database->pdo()->prepare('SELECT * FROM payments WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row === false ? null : Payment::fromRow($row);
    }

    /** @return list<Payment> */
    public function forTenant(int $tenantId, int $limit = 50): array
    {
        $statement = $this->database->pdo()->prepare(
            'SELECT * FROM payments WHERE tenant_id = ? ORDER BY id DESC LIMIT ?'
        );
        $statement->bindValue(1, $tenantId, \PDO::PARAM_INT);
        $statement->bindValue(2, $limit, \PDO::PARAM_INT);
        $statement->execute();

        return array_map(
            static fn (array $row): Payment => Payment::fromRow($row),
            $statement->fetchAll() ?: []
        );
    }

    /** @return list<Payment> */
    public function pendingRecent(int $limit = 20, int $minutes = 30): array
    {
        $cutoff = gmdate('Y-m-d\TH:i:s\Z', time() - $minutes * 60);
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            SELECT * FROM payments
            WHERE status = ? AND created_at >= ?
            ORDER BY created_at DESC
            LIMIT ?
            SQL);
        $statement->execute([PaymentStatus::Pending->value, $cutoff, $limit]);

        return array_map(
            static fn (array $row): Payment => Payment::fromRow($row),
            $statement->fetchAll() ?: []
        );
    }

    /** @return list<Payment> */
    public function expiring(int $limit = 200): array
    {
        $statement = $this->database->pdo()->prepare(
            'SELECT * FROM payments WHERE status = ? AND expires_at <= ? ORDER BY expires_at LIMIT ?'
        );
        $statement->execute([PaymentStatus::Pending->value, now_utc(), $limit]);

        return array_map(
            static fn (array $row): Payment => Payment::fromRow($row),
            $statement->fetchAll() ?: []
        );
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): Payment
    {
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            INSERT INTO payments (
                tenant_id, qris_id, trx_id, amount, qris_code, status, created_at, expires_at
            ) VALUES (?, ?, ?, ?, ?, 'PENDING', ?, ?)
            SQL);
        $statement->execute([
            $data['tenant_id'],
            $data['qris_id'],
            $data['trx_id'],
            $data['amount'],
            $data['qris_code'],
            $data['created_at'],
            $data['expires_at'],
        ]);

        return $this->find($data['qris_id']);
    }

    public function markPaid(string $qrisId, array $transaction): bool
    {
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            UPDATE payments
            SET status = :status, transaction_json = :transaction, paid_at = :paid_at
            WHERE qris_id = :qris_id AND status = :pending
            SQL);
        $statement->execute([
            ':status' => PaymentStatus::Paid->value,
            ':transaction' => json_encode($transaction, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':paid_at' => now_utc(),
            ':qris_id' => $qrisId,
            ':pending' => PaymentStatus::Pending->value,
        ]);

        return $statement->rowCount() > 0;
    }

    public function markExpired(string $qrisId): bool
    {
        $statement = $this->database->pdo()->prepare(
            'UPDATE payments SET status = ? WHERE qris_id = ? AND status = ?'
        );
        $statement->execute([PaymentStatus::Expired->value, $qrisId, PaymentStatus::Pending->value]);

        return $statement->rowCount() > 0;
    }

    public function countForTenant(int $tenantId, PaymentStatus $status): int
    {
        $statement = $this->database->pdo()->prepare(
            'SELECT COUNT(*) FROM payments WHERE tenant_id = ? AND status = ?'
        );
        $statement->execute([$tenantId, $status->value]);

        return (int) $statement->fetchColumn();
    }

    public function sumPaidForTenant(int $tenantId): int
    {
        $statement = $this->database->pdo()->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE tenant_id = ? AND status = ?'
        );
        $statement->execute([$tenantId, PaymentStatus::Paid->value]);

        return (int) $statement->fetchColumn();
    }
}
