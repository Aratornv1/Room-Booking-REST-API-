<?php

declare(strict_types=1);

namespace Roombook\Application\Auth;

use DateTimeImmutable;

final readonly class ThrottleState
{
    public function __construct(
        public int $attempts,
        public DateTimeImmutable $windowStartedAt,
    ) {
    }
}
