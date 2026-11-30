<?php

declare(strict_types=1);

namespace Roombook\Application\Room;

final readonly class RoomQuery
{
    public function __construct(
        public int $minCapacity,
        public int $page,
        public int $perPage,
    ) {
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
