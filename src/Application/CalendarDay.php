<?php

declare(strict_types=1);

namespace Roombook\Application;

use DateTimeImmutable;
use DateTimeZone;
use Roombook\Domain\Time\TimeRange;

final class CalendarDay
{
    /**
     * Returns the time from local midnight to the next local midnight.
     * It lasts 23 or 25 hours when the clocks change.
     *
     * @param string $date A valid date as YYYY-MM-DD
     */
    public static function range(string $date, DateTimeZone $timeZone): TimeRange
    {
        $start = new DateTimeImmutable($date . ' 00:00:00', $timeZone);

        return new TimeRange($start, $start->modify('tomorrow'));
    }
}
