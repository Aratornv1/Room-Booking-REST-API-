<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking;

enum BookingStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
}
