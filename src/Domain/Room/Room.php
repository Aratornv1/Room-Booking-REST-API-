<?php

declare(strict_types=1);

namespace Roombook\Domain\Room;

use Roombook\Domain\Booking\TimeSlot;

final readonly class Room
{
    public const int MAX_NAME_LENGTH = 100;
    public const int MIN_CAPACITY = 1;
    public const int MAX_CAPACITY = 500;
    /** Prices are in the smallest unit of one currency. */
    public const int MAX_PRICE_PER_HOUR_CENTS = 10_000_000;

    public function __construct(
        public int $id,
        public string $name,
        public int $capacity,
        public bool $isActive,
        public int $pricePerHourCents = 0,
    ) {
    }

    /**
     * The price of a booking, rounded up, so that a paid room never gives a free booking.
     */
    public function priceFor(TimeSlot $slot): int
    {
        $minutes = intdiv($slot->end->getTimestamp() - $slot->start->getTimestamp(), 60);

        return intdiv($this->pricePerHourCents * $minutes + 59, 60);
    }
}
