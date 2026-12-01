<?php

declare(strict_types=1);

namespace Roombook\Services\Booking;

use Roombook\Domain\Booking\BookingRepositoryInterface;
use Roombook\Domain\Booking\Exception\BookingNotCancellableException;
use Roombook\Domain\Booking\Exception\BookingNotFoundException;
use Roombook\Domain\User\User;
use Roombook\Services\ClockInterface;
use Roombook\Services\Payment\PaymentSettlementService;
use Roombook\Services\Payment\UnsettledPayment;

final readonly class BookingCancellationService
{
    public function __construct(
        private BookingReadService $bookingReader,
        private BookingRepositoryInterface $bookings,
        private BookingPolicy $policy,
        private ClockInterface $clock,
        private PaymentSettlementService $settlement,
    ) {
    }

    /**
     * A paid booking gets a full refund. The cancellation stays even if the refund is not
     * confirmed yet.
     *
     * @throws BookingNotFoundException
     * @throws BookingNotCancellableException
     */
    public function cancel(User $user, int $id): void
    {
        $booking = $this->bookingReader->getBooking($user, $id);
        $now = $this->clock->now();

        // The repository repeats the check atomically, for two cancellations at the same time.
        if (
            !$this->policy->canCancel($booking->status(), $booking->slot, $now)
            || !$this->bookings->cancel($booking->id, $user->id, $now)
        ) {
            throw new BookingNotCancellableException('The booking cannot be cancelled.');
        }

        // Only the request that cancelled the booking gets here.
        if ($booking->paymentKey !== null) {
            $this->settlement->refund(new UnsettledPayment($booking->id, $booking->paymentKey));
        }
    }
}
