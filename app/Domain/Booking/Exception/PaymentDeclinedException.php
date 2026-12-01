<?php

declare(strict_types=1);

namespace App\Domain\Booking\Exception;

use App\Domain\Exception\DomainException;

final class PaymentDeclinedException extends DomainException
{
    public function __construct(public readonly int $bookingId)
    {
        parent::__construct('The payment was declined.');
    }
}
