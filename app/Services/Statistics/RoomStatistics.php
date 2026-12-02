<?php

declare(strict_types=1);

namespace App\Services\Statistics;

final readonly class RoomStatistics
{
    public function __construct(
        public int $roomId,
        public string $roomName,
        public int $bookingsCount,
        public float $bookedHours,
    ) {
    }
}
