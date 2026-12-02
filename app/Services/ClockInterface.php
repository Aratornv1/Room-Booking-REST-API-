<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

interface ClockInterface
{
    /**
     * Returns the current time in UTC.
     */
    public function now(): DateTimeImmutable;
}
