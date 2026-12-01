<?php

declare(strict_types=1);

namespace Roombook\Services\Payment;

enum PaymentResult
{
    case Succeeded;
    case Declined;
    /** No answer from the provider: the money may or may not be taken. */
    case Unknown;
}
