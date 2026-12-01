<?php

declare(strict_types=1);

namespace Roombook\Services\Booking;

use Roombook\Domain\Booking\Booking;
use LogicException;
use Roombook\Domain\Booking\BookingRepositoryInterface;
use Roombook\Domain\Booking\Exception\PaymentDeclinedException;
use Roombook\Domain\Booking\Exception\PaymentTokenRequiredException;
use Roombook\Domain\Booking\Exception\PaymentUnavailableException;
use Roombook\Domain\Room\RoomNotFoundException;
use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Domain\User\UserRepositoryInterface;
use Roombook\Services\ClockInterface;
use Roombook\Services\Payment\PaymentGatewayInterface;
use Roombook\Services\Payment\PaymentResult;
use Roombook\Services\Payment\PaymentSettlementService;
use Roombook\Services\TransactionManagerInterface;
use RuntimeException;

final readonly class BookingCreationService
{
    public function __construct(
        private BookingRepositoryInterface $bookings,
        private RoomRepositoryInterface $rooms,
        private UserRepositoryInterface $users,
        private TransactionManagerInterface $transactionManager,
        private BookingPolicy $policy,
        private ClockInterface $clock,
        private PaymentGatewayInterface $gateway,
        private PaymentSettlementService $settlement,
    ) {
    }

    /**
     * A free booking is active at once. A booking of a paid room first holds the time as
     * pending, and is charged after the commit, without locks. If the result of the charge
     * is unknown, the returned booking is still pending.
     *
     * @throws PaymentDeclinedException
     */
    public function create(int $ownerId, NewBookingData $data): Booking
    {
        $booking = $this->reserve($ownerId, $data);

        // Only a booking with an amount has a payment key.
        if ($booking->paymentKey === null) {
            return $booking;
        }

        $result = $this->gateway->charge(
            $booking->paymentKey,
            $booking->amountCents,
            $data->paymentToken ?? throw new LogicException('The payment token is missing.'),
        );
        $this->settlement->settle($booking->id, $result);

        if ($result === PaymentResult::Declined) {
            throw new PaymentDeclinedException($booking->id);
        }

        return $this->getById($booking->id);
    }

    /**
     * Stores the booking, which takes the time. The transaction can run again after a
     * deadlock, so it must not call the payment provider.
     */
    private function reserve(int $ownerId, NewBookingData $data): Booking
    {
        return $this->transactionManager->runInTransaction(function () use ($ownerId, $data): Booking {
            // Lock order: the user first, then the room.
            // The user lock makes bookings of one user wait for each other, so the limit holds.
            $this->users->lockUntilTransactionEnds($ownerId);
            // Bookings of one room wait for each other, and the room cannot change until commit.
            // A shared lock let simultaneous inserts deadlock under the exclusion constraint.
            $room = $this->rooms->findAndLock($data->roomId)
                ?? throw new RoomNotFoundException('The room was not found.');
            // Read after the locks, because waiting for them takes time.
            $now = $this->clock->now();

            $this->policy->assertCanBook(
                $room,
                $data->slot,
                count($data->attendees),
                $this->bookings->countFutureActive($ownerId, $now),
                $now,
            );

            $amountCents = $room->priceFor($data->slot);

            if ($amountCents > 0) {
                $this->assertCanPay($data);
            }

            // The database rejects an overlap. A check before the insert could not do that safely.
            // So nobody is charged for a time that another booking holds.
            $id = $this->bookings->create(
                $room->id,
                $ownerId,
                $data->title,
                $data->slot,
                $data->attendees,
                $amountCents,
                $amountCents > 0 ? bin2hex(random_bytes(16)) : null,
            );

            return $this->getById($id);
        });
    }

    private function assertCanPay(NewBookingData $data): void
    {
        if (!$this->gateway->isAvailable()) {
            throw new PaymentUnavailableException('No payment provider is configured.');
        }

        if ($data->paymentToken === null) {
            throw new PaymentTokenRequiredException('A paid room needs a payment token.');
        }
    }

    private function getById(int $id): Booking
    {
        return $this->bookings->findById($id) ?? throw new RuntimeException('The new booking was not found.');
    }
}
