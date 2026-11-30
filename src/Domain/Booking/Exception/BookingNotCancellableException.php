<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking\Exception;

use Roombook\Domain\Exception\DomainException;

final class BookingNotCancellableException extends DomainException
{
}
