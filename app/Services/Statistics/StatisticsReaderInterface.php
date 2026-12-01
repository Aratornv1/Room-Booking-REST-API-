<?php

declare(strict_types=1);

namespace App\Services\Statistics;

use App\Domain\Time\TimeRange;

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
