<?php

declare(strict_types=1);

namespace Roombook\Application\Booking;

use DateTimeImmutable;

interface BookingCompletionInterface
{
    /**
     * Marks active bookings that have ended as completed. Safe to call repeatedly.
     *
     * @return int The number of changed bookings
     */
    public function completeFinished(DateTimeImmutable $now): int;
}
