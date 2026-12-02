<?php

declare(strict_types=1);

namespace App\Payment;

use App\Services\Payment\PaymentGatewayInterface;

final class PaymentGatewayFactory
{
    /**
     * The simulated provider takes no money, so only "local" and "testing" can use it.
     */
    public static function create(string $environment, string $ledgerPath): PaymentGatewayInterface
    {
        return in_array($environment, ['local', 'testing'], true)
            ? new SimulatedPaymentGateway($ledgerPath)
            : new UnavailablePaymentGateway();
    }
}
