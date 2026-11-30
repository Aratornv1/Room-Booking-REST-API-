<?php

declare(strict_types=1);

namespace Roombook\Services\Booking;

use Roombook\Domain\Booking\Booking;
use Roombook\Domain\Booking\BookingRepositoryInterface;
use Roombook\Domain\Room\RoomNotFoundException;
use Roombook\Domain\Room\RoomRepositoryInterface;
use Roombook\Domain\User\UserRepositoryInterface;
use Roombook\Services\ClockInterface;
use Roombook\Services\TransactionManagerInterface;
use RuntimeException;

final readonly class BookingCreationService
{
    public function __construct(
        private BookingRepositoryInterface $bookings,
        private RoomRepositoryInterface $rooms,
        private UserRepositoryInterface $users,
        private TransactionManagerInterface $transactions,
        private BookingPolicy $policy,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Creates a booking in one transaction. It fails with a domain exception if the room is missing
     * or disabled, a rule is broken, the time is taken, or the database stays busy.
     */
    public function create(int $ownerId, NewBookingData $data): Booking
    {
        return $this->transactions->run(function () use ($ownerId, $data): Booking {
            // Lock order: the user first, then the room.
            // The user lock makes bookings of one user wait for each other, so the limit holds.
            $this->users->lock($ownerId);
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
                $this->bookings->countFuture($ownerId, $now),
                $now,
            );

            // The database rejects an overlap. A check before the insert could not do that safely.
            $id = $this->bookings->create($room->id, $ownerId, $data->title, $data->slot, $data->attendees);

            return $this->bookings->findById($id)
                ?? throw new RuntimeException('The new booking was not found.');
        });
    }
}
