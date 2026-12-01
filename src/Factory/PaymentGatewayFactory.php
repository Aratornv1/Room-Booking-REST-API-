<?php

declare(strict_types=1);

namespace Roombook\Factory;

use Roombook\Infrastructure\Payment\SimulatedPaymentGateway;
use Roombook\Infrastructure\Payment\UnavailablePaymentGateway;
use Roombook\Services\Payment\PaymentGatewayInterface;

final class PaymentGatewayFactory
{
    /**
     * The simulated provider takes no money, so only "dev" and "test" can use it.
     *
     * @param array<string, string> $env
     */
    public static function fromEnv(array $env, string $projectRoot): PaymentGatewayInterface
    {
        if (!in_array($env['APP_ENV'] ?? '', ['dev', 'test'], true)) {
            return new UnavailablePaymentGateway();
        }

        $path = ($env['PAYMENT_LEDGER_PATH'] ?? '') ?: 'var/payments/ledger.jsonl';
        // An absolute path starts with "/" or, on Windows, with a drive letter.
        $isAbsolute = preg_match('~^(/|[A-Za-z]:)~', $path) === 1;

        return new SimulatedPaymentGateway($isAbsolute ? $path : $projectRoot . '/' . $path);
    }
}
