<?php

declare(strict_types=1);

namespace Roombook\Services\Booking;

use Roombook\Domain\Booking\Booking;

final readonly class BookingPage
{
    /**
     * @param list<Booking> $bookings
     */
    public function __construct(
        public array $bookings,
        public int $total,
    ) {
    }
}
