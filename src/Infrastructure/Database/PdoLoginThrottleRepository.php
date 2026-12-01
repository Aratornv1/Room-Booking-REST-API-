<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use Roombook\Services\Auth\LoginThrottleRepositoryInterface;
use Roombook\Services\Auth\ThrottleState;
use RuntimeException;

final readonly class PdoLoginThrottleRepository implements LoginThrottleRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function recordAttempt(string $keyHash, DateTimeImmutable $now, DateTimeImmutable $cutoff): ThrottleState
    {
        $statement = $this->connection->pdo()->prepare(
            'INSERT INTO login_throttles AS t (key_hash, attempts, window_started_at)
             VALUES (:key_hash, 1, :now_insert)
             ON CONFLICT (key_hash) DO UPDATE SET
                 attempts = CASE WHEN t.window_started_at <= :cutoff_attempts
                                 THEN 1 ELSE t.attempts + 1 END,
                 window_started_at = CASE WHEN t.window_started_at <= :cutoff_window
                                          THEN CAST(:now_reset AS timestamptz) ELSE t.window_started_at END
             RETURNING attempts, window_started_at',
        );
        $statement->execute([
            'key_hash' => $keyHash,
            'now_insert' => PostgresTime::format($now),
            'cutoff_attempts' => PostgresTime::format($cutoff),
            'cutoff_window' => PostgresTime::format($cutoff),
            'now_reset' => PostgresTime::format($now),
        ]);

        $row = $statement->fetch();

        if (!is_array($row) || !is_int($row['attempts']) || !is_string($row['window_started_at'])) {
            throw new RuntimeException('Unexpected login throttle row.');
        }

        return new ThrottleState($row['attempts'], new DateTimeImmutable($row['window_started_at']));
    }

    public function reset(string $keyHash): void
    {
        $this->connection->pdo()
            ->prepare('DELETE FROM login_throttles WHERE key_hash = :key_hash')
            ->execute(['key_hash' => $keyHash]);
    }

    public function deleteExpired(DateTimeImmutable $cutoff): int
    {
        // A window that a parallel attempt restarts no longer matches, so PostgreSQL keeps it.
        $statement = $this->connection->pdo()->prepare(
            'DELETE FROM login_throttles WHERE window_started_at <= :cutoff',
        );
        $statement->execute(['cutoff' => PostgresTime::format($cutoff)]);

        return $statement->rowCount();
    }
}
