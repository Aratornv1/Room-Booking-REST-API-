<?php

declare(strict_types=1);

namespace Roombook\Services\Statistics;

use Roombook\Domain\Time\TimeRange;

interface StatisticsReaderInterface
{
    /**
     * Counts active and completed bookings that overlap the period, for every room.
     * Hours are limited to the part inside the period.
     *
     * @return list<RoomStatistics>
     */
    public function roomStatistics(TimeRange $period): array;
}
