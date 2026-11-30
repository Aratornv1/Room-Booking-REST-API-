<?php

declare(strict_types=1);

namespace Roombook\Services\Schedule;

use Roombook\Domain\Time\TimeRange;

interface ScheduleReaderInterface
{
    /**
     * Returns active rooms and rooms with bookings in the period, ordered by name.
     * Cancelled bookings are not included.
     *
     * @return list<RoomSchedule>
     */
    public function roomSchedules(TimeRange $period): array;
}
