<?php

declare(strict_types=1);

namespace Roombook\Services\Room;

use Roombook\Domain\Room\Room;

final readonly class RoomPage
{
    /**
     * @param list<Room> $rooms
     */
    public function __construct(
        public array $rooms,
        public int $total,
    ) {
    }
}
