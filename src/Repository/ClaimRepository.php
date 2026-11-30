<?php

declare(strict_types=1);

namespace GopayGateway\Repository;

use GopayGateway\Database\Database;

/** Prevents one GoPay transaction from being claimed by two payments. */
final class ClaimRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $tenantId, string $gopayTxId): ?array
    {
        $statement = $this->database->pdo()->prepare(
            'SELECT * FROM payment_claims WHERE tenant_id = ? AND gopay_tx_id = ?'
        );
        $statement->execute([$tenantId, $gopayTxId]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /** @return array<string, mixed>|null */
    public function claim(int $tenantId, string $gopayTxId, string $scopeId, ?int $paymentId, array $transaction): ?array
    {
        $statement = $this->database->pdo()->prepare(<<<'SQL'
            INSERT OR IGNORE INTO payment_claims (
                tenant_id, gopay_tx_id, scope_id, payment_id, transaction_json, created_at
            ) VALUES (?, ?, ?, ?, ?, ?)
            SQL);
        $statement->execute([
            $tenantId,
            $gopayTxId,
            $scopeId,
            $paymentId,
            json_encode($transaction, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            now_utc(),
        ]);

        return $statement->rowCount() > 0 ? $this->find($tenantId, $gopayTxId) : null;
    }

    public function prune(int $olderThanSeconds = 86400): int
    {
        $cutoff = gmdate('Y-m-d\TH:i:s\Z', time() - $olderThanSeconds);
        $statement = $this->database->pdo()->prepare('DELETE FROM payment_claims WHERE created_at < ?');
        $statement->execute([$cutoff]);

        return $statement->rowCount();
    }
}
