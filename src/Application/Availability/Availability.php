<?php

declare(strict_types=1);

namespace Roombook\Application\Availability;

use Roombook\Domain\Room\Room;
use Roombook\Domain\Time\TimeRange;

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
