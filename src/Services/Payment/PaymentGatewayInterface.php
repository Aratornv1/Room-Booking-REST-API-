<?php

declare(strict_types=1);

namespace Roombook\Services\Payment;

use SensitiveParameter;

/**
 * The payment provider. Never call it inside a database transaction: a rollback cannot undo
 * a charge, and a retried transaction would charge again.
 *
 * The key names one payment. Every method is safe to repeat with the same key.
 * A network failure is a result, not an exception.
 */
interface PaymentGatewayInterface
{
    public function isAvailable(): bool;

    /**
     * @param string $token Stands for the card. Card numbers never reach this application.
     */
    public function charge(string $key, int $amountCents, #[SensitiveParameter] string $token): PaymentResult;

    /**
     * Returns the final result of a charge. If the provider has no charge with this key, it
     * makes sure that none can happen later, and returns Declined.
     *
     * @return PaymentResult Unknown only if the provider cannot be reached
     */
    public function finalize(string $key): PaymentResult;

    /**
     * @return bool True if the provider confirms that the money is returned
     */
    public function refund(string $key): bool;
}
