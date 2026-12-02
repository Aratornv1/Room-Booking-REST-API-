<?php

declare(strict_types=1);

namespace App\Domain\Booking\Exception;

use App\Domain\Exception\DomainException;

/**
 * The message is safe to show to the client.
 */
final class InvalidTimeSlotException extends DomainException
{
}
