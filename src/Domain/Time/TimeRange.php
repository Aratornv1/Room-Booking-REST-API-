<?php

declare(strict_types=1);

namespace Roombook\Domain\Time;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A half-open interval [start, end) of any length, stored in UTC.
 */
final readonly class TimeRange
{
    public DateTimeImmutable $start;

    public DateTimeImmutable $end;

    public function __construct(DateTimeImmutable $start, DateTimeImmutable $end)
    {
        if ($end <= $start) {
            throw new InvalidArgumentException('The end must be after the start.');
        }

        $utc = new DateTimeZone('UTC');
        $this->start = $start->setTimezone($utc);
        $this->end = $end->setTimezone($utc);
    }
}
