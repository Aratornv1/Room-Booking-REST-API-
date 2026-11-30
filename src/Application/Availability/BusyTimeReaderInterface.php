<?php

declare(strict_types=1);

namespace Roombook\Application\Availability;

use Roombook\Domain\Time\TimeRange;

interface BusyTimeReaderInterface
{
    /**
     * Returns the times of active bookings that overlap the period, ordered by start.
     *
     * @return list<TimeRange>
     */
    public function busyTimes(int $roomId, TimeRange $period): array;
}
