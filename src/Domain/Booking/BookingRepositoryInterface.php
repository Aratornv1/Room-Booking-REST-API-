<?php

declare(strict_types=1);

namespace Roombook\Domain\Booking;

use DateTimeImmutable;
use Roombook\Domain\Booking\Exception\BookingLimitReachedException;
use Roombook\Domain\Booking\Exception\BookingOverlapException;

interface BookingRepositoryInterface
{
    public function countFutureActive(int $userId, DateTimeImmutable $now): int;

    /**
     * Stores a new active booking with its attendees. Call it inside a transaction.
     *
     * @param list<string> $attendees
     *
     * @return int The ID of the booking
     *
     * @throws BookingOverlapException
     * @throws BookingLimitReachedException
     */
    public function create(int $roomId, int $ownerId, string $title, TimeSlot $slot, array $attendees): int;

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
