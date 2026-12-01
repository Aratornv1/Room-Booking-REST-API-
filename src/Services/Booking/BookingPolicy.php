<?php

declare(strict_types=1);

namespace Roombook\Services\Booking;

use DateTimeImmutable;
use Roombook\Domain\Booking\BookingStatus;
use Roombook\Domain\Booking\Exception\BookingInPastException;
use Roombook\Domain\Booking\Exception\BookingLimitReachedException;
use Roombook\Domain\Booking\Exception\BookingTooFarAheadException;
use Roombook\Domain\Booking\Exception\RoomCapacityExceededException;
use Roombook\Domain\Booking\Exception\RoomDisabledException;
use Roombook\Domain\Booking\TimeSlot;
use Roombook\Domain\Room\Room;

/**
 * Rules that need more context than a TimeSlot has.
 * The overlap rule is enforced by the database.
 */
final class BookingPolicy
{
    /** A future booking is active and has not started. The limit applies to every role. */
    public const int MAX_FUTURE_BOOKINGS = 3;

    /** A booking can start at most this many days from now. */
    public const int MAX_DAYS_AHEAD = 90;

    public static function latestStart(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify('+' . self::MAX_DAYS_AHEAD . ' days');
    }

    /**
     * Checks a new booking. The owner occupies a seat and is not part of the guest count.
     *
     * @throws BookingInPastException
     * @throws BookingTooFarAheadException
     * @throws RoomDisabledException
     * @throws RoomCapacityExceededException
     * @throws BookingLimitReachedException
     */
    public function assertCanBook(
        Room $room,
        TimeSlot $slot,
        int $guestCount,
        int $futureBookingCount,
        DateTimeImmutable $now,
    ): void {
        if ($slot->start <= $now) {
            throw new BookingInPastException('The start must be in the future.');
        }

        if ($slot->start > self::latestStart($now)) {
            throw new BookingTooFarAheadException('The start is too far in the future.');
        }

        if (!$room->isActive) {
            throw new RoomDisabledException('The room does not accept bookings.');
        }

        if (1 + $guestCount > $room->capacity) {
            throw new RoomCapacityExceededException('There are more attendees than the room capacity.');
        }

        if ($futureBookingCount >= self::MAX_FUTURE_BOOKINGS) {
            throw new BookingLimitReachedException('The limit of future active bookings is reached.');
        }
    }

    public function canCancel(BookingStatus $status, TimeSlot $slot, DateTimeImmutable $now): bool
    {
        return $status === BookingStatus::Active && $slot->start > $now;
    }
}
