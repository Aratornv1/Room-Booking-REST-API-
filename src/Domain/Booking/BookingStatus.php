<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking;

enum BookingStatus: string
{
    /** Holds the time while the payment is not confirmed. */
    case Pending = 'pending';
    case Active = 'active';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    /** The payment was declined, so the time is free again. */
    case PaymentFailed = 'payment_failed';
}
