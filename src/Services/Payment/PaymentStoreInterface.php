<?php

declare(strict_types=1);

namespace Roombook\Services\Payment;

use DateTimeImmutable;

/**
 * Records the results of payments. Each change is one atomic operation, so the application
 * and bin/reconcile-payments can record the same result at the same time.
 */
interface PaymentStoreInterface
{
    /**
     * Makes a pending booking active.
     *
     * @return bool False if the booking is not pending
     */
    public function activate(int $bookingId, DateTimeImmutable $now): bool;

    /**
     * Marks a pending booking as not paid, which frees its time.
     *
     * @return bool False if the booking is not pending
     */
    public function markFailed(int $bookingId, DateTimeImmutable $now): bool;

    /**
     * @return bool False if the booking is not cancelled or the refund is already recorded
     */
    public function markRefunded(int $bookingId, DateTimeImmutable $now): bool;

    /**
     * @return list<UnsettledPayment> Bookings that are still pending and were created before the time
     */
    public function pendingCreatedBefore(DateTimeImmutable $time): array;

    /**
     * @return list<UnsettledPayment> Cancelled paid bookings without a confirmed refund
     */
    public function awaitingRefund(): array;
}
