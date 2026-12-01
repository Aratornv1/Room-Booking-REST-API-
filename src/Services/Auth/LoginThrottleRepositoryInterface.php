<?php

declare(strict_types=1);

namespace Roombook\Services\Auth;

use DateTimeImmutable;

interface LoginThrottleRepositoryInterface
{
    /**
     * Counts one attempt in a single atomic operation and returns the new state.
     * A window that started at or before the cutoff is restarted.
     */
    public function recordAttempt(string $keyHash, DateTimeImmutable $now, DateTimeImmutable $cutoff): ThrottleState;

    public function reset(string $keyHash): void;

    /**
     * Deletes the windows that started at or before the cutoff.
     *
     * @return int The number of deleted rows
     */
    public function deleteExpired(DateTimeImmutable $cutoff): int;
}
