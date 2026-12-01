<?php

declare(strict_types=1);

namespace Roombook\Services\Availability;

use DateTimeImmutable;
use DateTimeZone;
use Roombook\Services\Booking\BookingPolicy;
use Roombook\Services\CalendarDay;
use Roombook\Services\ClockInterface;
use Roombook\Domain\Room\RoomNotFoundException;
use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Domain\Time\TimeRange;

final readonly class AvailabilityService
{
    public function __construct(
        private RoomRepositoryInterface $rooms,
        private BusyTimeReaderInterface $busyTimes,
        private FreeSlotCalculator $calculator,
        private ClockInterface $clock,
        private DateTimeZone $timeZone,
    ) {
    }

    /**
     * @param string $date A valid date as YYYY-MM-DD in the application time zone
     *
     * @throws RoomNotFoundException
     */
    public function freeSlotsForDay(int $roomId, string $date): Availability
    {
        $room = $this->rooms->findById($roomId) ?? throw new RoomNotFoundException('The room was not found.');
        $day = CalendarDay::range($date, $this->timeZone);
        $now = $this->clock->now();
        $earliestStart = self::nextWholeMinute($now);
        $windowStart = max($day->start, $earliestStart);

        // On such a day no booking can start.
        $isTooFarAhead = $windowStart > BookingPolicy::latestStart($now);

        if (!$room->isActive || $windowStart >= $day->end || $isTooFarAhead) {
            return new Availability($room, []);
        }

        $window = new TimeRange($windowStart, $day->end);

        return new Availability(
            $room,
            $this->calculator->calculate($window, $this->busyTimes->busyTimes($roomId, $window)),
        );
    }

    /**
     * A booking must start after the current moment, on a whole minute.
     */
    private static function nextWholeMinute(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->setTimestamp(intdiv($now->getTimestamp(), 60) * 60 + 60);
    }
}
