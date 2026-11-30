<?php

declare(strict_types=1);

namespace Roombook\Services\Schedule;

final readonly class RoomSchedule
{
    /**
     * @param list<ScheduleEntry> $entries Ordered by start
     */
    public function __construct(
        public string $roomName,
        public array $entries,
    ) {
    }
}
