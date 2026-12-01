<?php

declare(strict_types=1);

namespace Roombook\Services\Booking;

use Roombook\Domain\Booking\BookingRepositoryInterface;
use Roombook\Domain\Booking\Exception\BookingNotCancellableException;
use Roombook\Domain\Booking\Exception\BookingNotFoundException;
use Roombook\Domain\User\User;
use Roombook\Services\ClockInterface;

final readonly class BookingCancellationService
{
    public function __construct(
        private BookingReadService $bookingReader,
        private BookingRepositoryInterface $bookings,
        private BookingPolicy $policy,
        private ClockInterface $clock,
    ) {
    }

    /**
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
    }
}
