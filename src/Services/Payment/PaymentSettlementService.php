<?php

declare(strict_types=1);

namespace Roombook\Services\Payment;

use Roombook\Services\ClockInterface;
use Roombook\Services\Logging\LoggerInterface;

/**
 * Applies the answers of the payment provider to the bookings.
 */
final readonly class PaymentSettlementService
{
    public function __construct(
        private PaymentGatewayInterface $gateway,
        private PaymentStoreInterface $payments,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Records the result of a charge. An unknown result leaves the booking pending.
     */
    public function settle(int $bookingId, PaymentResult $result): void
    {
        match ($result) {
            PaymentResult::Succeeded => $this->payments->activate($bookingId, $this->clock->now()),
            PaymentResult::Declined => $this->payments->markFailed($bookingId, $this->clock->now()),
            PaymentResult::Unknown => $this->logger->error('Payment result unknown', [
                'booking_id' => $bookingId,
            ]),
        };
    }

    /**
     * Returns the money of a cancelled booking. Without a confirmation the refund stays open,
     * and bin/reconcile-payments tries again.
     *
     * @return bool True if the refund is confirmed
     */
    public function refund(UnsettledPayment $payment): bool
    {
        if (!$this->gateway->refund($payment->key)) {
            $this->logger->error('Refund not confirmed', ['booking_id' => $payment->bookingId]);

            return false;
        }

        $this->payments->markRefunded($payment->bookingId, $this->clock->now());

        return true;
    }
}
