<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Domain\Room\Room;
use App\Domain\Time\TimeRange;

final readonly class Availability
{
    /**
     * @param list<TimeRange> $freeSlots
     */
    public function __construct(
        public Room $room,
        public array $freeSlots,
    ) {
    }
}
