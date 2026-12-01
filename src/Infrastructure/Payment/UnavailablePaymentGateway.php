<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Payment;

use Roombook\Services\Payment\PaymentGatewayInterface;
use Roombook\Services\Payment\PaymentResult;
use SensitiveParameter;

/**
 * Used where no real payment provider is connected: paid rooms cannot be booked.
 */
final class UnavailablePaymentGateway implements PaymentGatewayInterface
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function charge(string $key, int $amountCents, #[SensitiveParameter] string $token): PaymentResult
    {
        return PaymentResult::Unknown;
    }

    public function finalize(string $key): PaymentResult
    {
        return PaymentResult::Unknown;
    }

    public function refund(string $key): bool
    {
        return false;
    }
}
