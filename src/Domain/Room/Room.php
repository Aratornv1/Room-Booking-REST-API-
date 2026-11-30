<?php

declare(strict_types=1);

namespace Roombook\Domain\Room;

final readonly class Room
{
    public const int MAX_NAME_LENGTH = 100;
    public const int MIN_CAPACITY = 1;
    public const int MAX_CAPACITY = 500;

    public function __construct(
        public int $id,
        public string $name,
        public int $capacity,
        public bool $isActive,
    ) {
    }
}
