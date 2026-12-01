<?php

declare(strict_types=1);

namespace Roombook\Services\Room;

/**
 * A null value means "do not change".
 */
final readonly class RoomChanges
{
    public function __construct(
        public ?string $name = null,
        public ?int $capacity = null,
        public ?bool $isActive = null,
        public ?int $pricePerHourCents = null,
    ) {
    }
}
