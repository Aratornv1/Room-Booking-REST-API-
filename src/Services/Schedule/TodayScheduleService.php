<?php

declare(strict_types=1);

namespace Roombook\Services\Schedule;

use DateTimeZone;
use Roombook\Services\CalendarDay;
use Roombook\Services\ClockInterface;

final readonly class TodayScheduleService
{
    public function __construct(
        private ScheduleReaderInterface $reader,
        private ClockInterface $clock,
        private DateTimeZone $timeZone,
    ) {
    }

    public function buildTodaySchedule(): DailySchedule
    {
        $date = $this->clock->now()->setTimezone($this->timeZone)->format('Y-m-d');

        return new DailySchedule(
            $date,
            $this->timeZone,
            $this->reader->roomSchedules(CalendarDay::range($date, $this->timeZone)),
        );
    }
}
