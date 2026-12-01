<?php

declare(strict_types=1);

namespace Roombook\Services\Room;

final readonly class NewRoomData
{
    public function __construct(
        public string $name,
        public int $capacity,
        public int $pricePerHourCents = 0,
    ) {
    }
}
