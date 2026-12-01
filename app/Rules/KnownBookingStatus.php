<?php

declare(strict_types=1);

namespace App\Rules;

use App\Domain\Booking\BookingStatus;

final class KnownBookingStatus extends FieldRule
{
    protected function error(mixed $value): ?string
    {
        return is_string($value) && BookingStatus::tryFrom($value) !== null
            ? null
            : 'Must be pending, active, cancelled, completed or payment_failed.';
    }
}
