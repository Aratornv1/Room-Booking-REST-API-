<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use DateTimeZone;
use LogicException;
use Roombook\Application\CalendarDay;
use Roombook\Application\ClockInterface;
use Roombook\Application\Schedule\ScheduleReaderInterface;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Http\View\SchedulePage;

final readonly class ScheduleController
{
    public function __construct(
        private ScheduleReaderInterface $schedule,
        private ClockInterface $clock,
        private DateTimeZone $timeZone,
    ) {
    }

    public function today(Request $request): Response
    {
        $user = $request->user ?? throw new LogicException('This route needs authentication.');
        $date = $this->clock->now()->setTimezone($this->timeZone)->format('Y-m-d');
        $rooms = $this->schedule->schedule(CalendarDay::range($date, $this->timeZone));

        return Response::html(SchedulePage::render($date, $this->timeZone, $rooms, $user));
    }
}
