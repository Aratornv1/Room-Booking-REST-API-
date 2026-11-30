<?php

declare(strict_types=1);

namespace Roombook\Http\Controller;

use DateTimeImmutable;
use DateTimeZone;
use Roombook\Application\Availability\AvailabilityService;
use Roombook\Application\Statistics\RoomStatistics;
use Roombook\Application\Statistics\StatisticsReaderInterface;
use Roombook\Domain\Time\TimeRange;
use Roombook\Http\Input\ReportInput;
use Roombook\Http\Request;
use Roombook\Http\Response;

final readonly class ReportController
{
    public function __construct(
        private AvailabilityService $availability,
        private StatisticsReaderInterface $statistics,
        private DateTimeZone $timeZone,
    ) {
    }

    public function availability(Request $request): Response
    {
        $date = ReportInput::date($request->query);
        $result = $this->availability->forDay((int) $request->routeParameter('id'), $date);

        return Response::json(['data' => [
            'room_id' => $result->room->id,
            'date' => $date,
            'timezone' => $this->timeZone->getName(),
            'is_active' => $result->room->isActive,
            'free_slots' => array_map(
                static fn (TimeRange $slot): array => [
                    'starts_at' => self::time($slot->start),
                    'ends_at' => self::time($slot->end),
                ],
                $result->freeSlots,
            ),
        ]]);
    }

    public function roomStatistics(Request $request): Response
    {
        $statistics = $this->statistics->rooms(ReportInput::period($request->query));

        return Response::json(['data' => array_map(
            static fn (RoomStatistics $room): array => [
                'room_id' => $room->roomId,
                'room_name' => $room->roomName,
                'bookings_count' => $room->bookingsCount,
                'booked_hours' => $room->bookedHours,
            ],
            $statistics,
        )]);
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->format('Y-m-d\TH:i:s\Z');
    }
}
