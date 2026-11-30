<?php

declare(strict_types=1);

namespace Roombook\Application;

use DateTimeImmutable;

interface ClockInterface
{
    /**
     * Returns the current time in UTC.
     */
    public function now(): DateTimeImmutable;
}
