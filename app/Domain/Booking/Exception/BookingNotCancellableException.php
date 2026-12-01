<?php

declare(strict_types=1);

namespace App\Domain\Booking\Exception;

use App\Domain\Exception\DomainException;

final class BookingNotCancellableException extends DomainException
{
}
