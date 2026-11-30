<?php

declare(strict_types=1);

namespace Roombook\Services\Booking;

use Roombook\Services\ClockInterface;

final readonly class BookingCompletionService
{
    public function __construct(
        private BookingCompletionInterface $bookings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return int The number of completed bookings
     */
    public function completeFinished(): int
    {
        return $this->bookings->completeFinished($this->clock->now());
    }
}
