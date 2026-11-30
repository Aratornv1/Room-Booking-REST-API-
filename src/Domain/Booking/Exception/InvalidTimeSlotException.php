<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking\Exception;

use Roombook\Domain\Exception\DomainException;

/**
 * The message is safe to show to the client.
 */
final class InvalidTimeSlotException extends DomainException
{
}
