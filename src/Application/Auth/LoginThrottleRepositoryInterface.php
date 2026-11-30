<?php

declare(strict_types=1);

namespace Roombook\Application\Auth;

use DateTimeImmutable;

interface LoginThrottleRepositoryInterface
{
    /**
     * Counts one attempt in a single atomic operation and returns the new state.
     * A window that started at or before the cutoff is restarted.
     */
    public function hit(string $keyHash, DateTimeImmutable $now, DateTimeImmutable $cutoff): ThrottleState;

    public function delete(string $keyHash): void;
}
