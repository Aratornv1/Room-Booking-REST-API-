<?php

declare(strict_types=1);

namespace Roombook\Services\Payment;

use Roombook\Services\ClockInterface;

/**
 * Finishes the payments that a request could not finish. Safe to run repeatedly.
 */
final readonly class PaymentReconciliationService
{
    /** A younger pending booking may still be waiting for its own request. */
    public const int PENDING_SECONDS = 120;

    public function __construct(
        private PaymentGatewayInterface $gateway,
        private PaymentStoreInterface $payments,
        private PaymentSettlementService $settlement,
        private ClockInterface $clock,
    ) {
    }

    public function reconcile(): ReconciliationReport
    {
        $activated = $failed = $refunded = $unresolved = 0;
        $createdBefore = $this->clock->now()->modify('-' . self::PENDING_SECONDS . ' seconds');

        foreach ($this->payments->pendingCreatedBefore($createdBefore) as $payment) {
            $result = $this->gateway->finalize($payment->key);
            $this->settlement->settle($payment->bookingId, $result);

            match ($result) {
                PaymentResult::Succeeded => $activated++,
                PaymentResult::Declined => $failed++,
                PaymentResult::Unknown => $unresolved++,
            };
        }

        foreach ($this->payments->awaitingRefund() as $payment) {
            if ($this->settlement->refund($payment)) {
                $refunded++;
            } else {
                $unresolved++;
            }
        }

        return new ReconciliationReport($activated, $failed, $refunded, $unresolved);
    }
}
