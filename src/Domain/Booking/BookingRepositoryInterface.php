<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking;

use DateTimeImmutable;
use Roombook\Domain\Booking\Exception\BookingLimitReachedException;
use Roombook\Domain\Booking\Exception\BookingOverlapException;

interface BookingRepositoryInterface
{
    /**
     * Counts the future bookings that hold a time: the active and the pending ones.
     */
    public function countFutureActive(int $userId, DateTimeImmutable $now): int;

    /**
     * Stores a new booking with its attendees. Call it inside a transaction.
     * A free booking is active at once. A booking with an amount is pending.
     *
     * @param list<string> $attendees
     * @param string|null  $paymentKey Required if the amount is above 0
     *
     * @return int The ID of the booking
     *
     * @throws BookingOverlapException
     * @throws BookingLimitReachedException
     */
    public function create(
        int $roomId,
        int $ownerId,
        string $title,
        TimeSlot $slot,
        array $attendees,
        int $amountCents = 0,
        ?string $paymentKey = null,
    ): int;

    public function findById(int $id): ?Booking;

    /**
     * Returns bookings ordered by start time, newest first, and then by ID.
     *
     * @param int|null $ownerId Null returns the bookings of all users
     *
     * @return list<Booking>
     */
    public function findPage(?int $ownerId, ?BookingStatus $status, int $limit, int $offset): array;

    public function countMatching(?int $ownerId, ?BookingStatus $status): int;

    /**
     * Cancels the booking only if it is active and has not started, in one atomic operation.
     *
     * @return bool False if the booking could not be cancelled
     */
    public function cancel(int $id, int $cancelledBy, DateTimeImmutable $now): bool;
}
