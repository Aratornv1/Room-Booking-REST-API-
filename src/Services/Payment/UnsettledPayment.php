<?php

declare(strict_types=1);

namespace Roombook\Services\Payment;

final readonly class UnsettledPayment
{
    public function __construct(
        public int $bookingId,
        public string $key,
    ) {
    }
}
