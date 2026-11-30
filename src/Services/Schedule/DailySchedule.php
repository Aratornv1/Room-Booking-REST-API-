<?php

declare(strict_types=1);

namespace Roombook\Services\Schedule;

use DateTimeZone;

final readonly class DailySchedule
{
    /**
     * @param string             $date  The day as YYYY-MM-DD in the given time zone
     * @param list<RoomSchedule> $rooms
     */
    public function __construct(
        public string $date,
        public DateTimeZone $timeZone,
        public array $rooms,
    ) {
    }
}
