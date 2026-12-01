<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Auth\LoginThrottleRepositoryInterface;
use App\Services\Auth\ThrottleState;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DatabaseLoginThrottleRepository implements LoginThrottleRepositoryInterface
{
    public function recordAttempt(string $keyHash, DateTimeImmutable $now, DateTimeImmutable $cutoff): ThrottleState
    {
        // One statement, so parallel attempts cannot read the same count.
        $row = DB::selectOne(
            'INSERT INTO login_throttles AS t (key_hash, attempts, window_started_at)
             VALUES (:key_hash, 1, :now_insert)
             ON CONFLICT (key_hash) DO UPDATE SET
                 attempts = CASE WHEN t.window_started_at <= :cutoff_attempts
                                 THEN 1 ELSE t.attempts + 1 END,
                 window_started_at = CASE WHEN t.window_started_at <= :cutoff_window
                                          THEN CAST(:now_reset AS timestamptz) ELSE t.window_started_at END
             RETURNING attempts, window_started_at',
            [
                'key_hash' => $keyHash,
                'now_insert' => PostgresTime::format($now),
                'cutoff_attempts' => PostgresTime::format($cutoff),
                'cutoff_window' => PostgresTime::format($cutoff),
                'now_reset' => PostgresTime::format($now),
            ],
            useReadPdo: false,
        );

        if (
            !is_object($row)
            || !property_exists($row, 'attempts')
            || !property_exists($row, 'window_started_at')
            || !is_int($row->attempts)
            || !is_string($row->window_started_at)
        ) {
            throw new RuntimeException('Unexpected login throttle row.');
        }

        return new ThrottleState($row->attempts, PostgresTime::parse($row->window_started_at));
    }

    public function reset(string $keyHash): void
    {
        DB::table('login_throttles')->where('key_hash', $keyHash)->delete();
    }

    public function deleteExpired(DateTimeImmutable $cutoff): int
    {
        // A window that a parallel attempt restarts no longer matches, so PostgreSQL keeps it.
        return DB::table('login_throttles')
            ->where('window_started_at', '<=', PostgresTime::format($cutoff))
            ->delete();
    }
}
