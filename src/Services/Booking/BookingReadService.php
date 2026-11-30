<?php

declare(strict_types=1);

namespace Roombook\Services\Booking;

use Roombook\Domain\Booking\Booking;
use Roombook\Domain\Booking\BookingRepositoryInterface;
use Roombook\Domain\Booking\Exception\BookingNotFoundException;
use Roombook\Domain\User\Role;
use Roombook\Domain\User\User;

/**
 * Reads bookings and decides which of them a user can see.
 */
final readonly class BookingReadService
{
    public function __construct(private BookingRepositoryInterface $bookings)
    {
    }

    /**
     * Admins see all bookings, users only their own.
     */
    public function list(User $user, BookingQuery $query): BookingPage
    {
        $ownerId = $user->role === Role::Admin ? null : $user->id;

        return new BookingPage(
            $this->bookings->find($ownerId, $query->status, $query->perPage, $query->offset()),
            $this->bookings->count($ownerId, $query->status),
        );
    }

    /**
     * The same error is used for a missing booking and a booking of another user,
     * so that a user cannot learn which bookings exist.
     *
     * @throws BookingNotFoundException
     */
    public function get(User $user, int $id): Booking
    {
        $booking = $this->bookings->findById($id);

        if ($booking === null || ($user->role !== Role::Admin && $booking->ownerId !== $user->id)) {
            throw new BookingNotFoundException('The booking was not found.');
        }

        return $booking;
    }
}
