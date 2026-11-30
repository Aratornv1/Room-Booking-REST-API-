<?php

declare(strict_types=1);

namespace Roombook\Application\Room;

final readonly class NewRoomData
{
    public function __construct(
        public string $name,
        public int $capacity,
    ) {
    }
}
