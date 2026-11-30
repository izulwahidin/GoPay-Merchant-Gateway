<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use GopayGateway\Database\Database;

/** Fixed-window rate limiter backed by SQLite, scoped to an arbitrary bucket. */
final class RateLimiter
{
    public function __construct(private readonly Database $database)
    {
    }

    /** Return true when the action is allowed, false when the window is full. */
    public function hit(string $bucket, int $maxHits, int $windowSeconds): bool
    {
        $now = time();
        $pdo = $this->database->pdo();
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare('SELECT hits, window_start FROM rate_limits WHERE bucket = ?');
            $statement->execute([$bucket]);
            $row = $statement->fetch();
            $parsed = $row === false ? false : strtotime((string) $row['window_start']);
            $windowStart = is_int($parsed) ? $parsed : 0;
            $hits = 0;

            if ($row !== false && $now - $windowStart < $windowSeconds) {
                $hits = (int) $row['hits'];
            } else {
                $windowStart = $now;
            }

            if ($hits >= $maxHits) {
                $pdo->commit();

                return false;
            }

            $upsert = $pdo->prepare(<<<'SQL'
                INSERT INTO rate_limits (bucket, hits, window_start, updated_at)
                VALUES (?, ?, ?, ?)
                ON CONFLICT(bucket) DO UPDATE SET
                    hits = excluded.hits,
                    window_start = excluded.window_start,
                    updated_at = excluded.updated_at
                SQL);
            $upsert->execute([
                $bucket,
                $hits + 1,
                gmdate('Y-m-d\TH:i:s\Z', $windowStart),
                now_utc(),
            ]);
            $pdo->commit();

            return true;
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public function reset(string $bucket): void
    {
        $statement = $this->database->pdo()->prepare('DELETE FROM rate_limits WHERE bucket = ?');
        $statement->execute([$bucket]);
    }

    public function prune(int $olderThanSeconds = 86400): int
    {
        $cutoff = gmdate('Y-m-d\TH:i:s\Z', time() - $olderThanSeconds);
        $statement = $this->database->pdo()->prepare('DELETE FROM rate_limits WHERE updated_at < ?');
        $statement->execute([$cutoff]);

        return $statement->rowCount();
    }
}
