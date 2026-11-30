<?php

declare(strict_types=1);

namespace Roombook\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Roombook\Services\ClockInterface;

final class SystemClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
