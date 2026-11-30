<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use Roombook\Application\Auth\LoginThrottleRepositoryInterface;
use Roombook\Application\Auth\ThrottleState;
use RuntimeException;

final readonly class PdoLoginThrottleRepository implements LoginThrottleRepositoryInterface
{
    private const string TIME_FORMAT = 'Y-m-d H:i:s.uP';

    public function __construct(private Connection $connection)
    {
    }

    public function hit(string $keyHash, DateTimeImmutable $now, DateTimeImmutable $cutoff): ThrottleState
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
            'now_insert' => $now->format(self::TIME_FORMAT),
            'cutoff_attempts' => $cutoff->format(self::TIME_FORMAT),
            'cutoff_window' => $cutoff->format(self::TIME_FORMAT),
            'now_reset' => $now->format(self::TIME_FORMAT),
        ]);

        $row = $statement->fetch();

        if (!is_array($row) || !is_int($row['attempts']) || !is_string($row['window_started_at'])) {
            throw new RuntimeException('Unexpected login throttle row.');
        }

        return new ThrottleState($row['attempts'], new DateTimeImmutable($row['window_started_at']));
    }

    public function delete(string $keyHash): void
    {
        $this->connection->pdo()
            ->prepare('DELETE FROM login_throttles WHERE key_hash = :key_hash')
            ->execute(['key_hash' => $keyHash]);
    }
}
