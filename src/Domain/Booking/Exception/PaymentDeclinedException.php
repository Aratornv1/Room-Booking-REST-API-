<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking\Exception;

use Roombook\Domain\Exception\DomainException;

final class PaymentDeclinedException extends DomainException
{
    public function __construct(public readonly int $bookingId)
    {
        parent::__construct('The payment was declined.');
    }
}
