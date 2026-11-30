<?php

declare(strict_types=1);

namespace Roombook\Services\Rendering;

use Roombook\Services\Statistics\RoomStatistics;

final class RoomStatisticsPresenter
{
    /**
     * @return array{room_id: int, room_name: string, bookings_count: int, booked_hours: float}
     */
    public function present(RoomStatistics $statistics): array
    {
        return [
            'room_id' => $statistics->roomId,
            'room_name' => $statistics->roomName,
            'bookings_count' => $statistics->bookingsCount,
            'booked_hours' => $statistics->bookedHours,
        ];
    }
}
