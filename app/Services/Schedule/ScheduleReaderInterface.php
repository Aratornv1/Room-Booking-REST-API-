<?php

declare(strict_types=1);

namespace App\Services\Schedule;

use App\Domain\Time\TimeRange;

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
