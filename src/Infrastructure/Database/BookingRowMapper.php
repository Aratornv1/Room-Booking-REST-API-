<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use Roombook\Domain\Booking\Booking;
use Roombook\Domain\Booking\BookingStatus;
use Roombook\Domain\Booking\TimeSlot;
use RuntimeException;

/**
 * Turns the rows of a booking query into Booking objects.
 */
final class BookingRowMapper
{
    /**
     * Groups the joined rows, one per attendee, into bookings. The row order is kept.
     *
     * @param array<array-key, mixed> $rows
     *
     * @return list<Booking>
     */
    public function map(array $rows): array
    {
        $first = [];
        $attendees = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !is_int($row['id'])) {
                throw new RuntimeException('Unexpected booking row.');
            }

            $first[$row['id']] ??= $row;
            $attendees[$row['id']] ??= [];

            if (is_string($row['attendee'])) {
                $attendees[$row['id']][] = $row['attendee'];
            }
        }

        $bookings = [];

        foreach ($first as $id => $row) {
            if (
                !is_int($row['room_id'])
                || !is_string($row['room_name'])
                || !is_int($row['user_id'])
                || !is_string($row['title'])
                || !is_string($row['starts_at'])
                || !is_string($row['ends_at'])
                || !is_string($row['status'])
            ) {
                throw new RuntimeException('Unexpected booking row.');
            }

            $bookings[] = new Booking(
                $id,
                $row['room_id'],
                $row['room_name'],
                $row['user_id'],
                $row['title'],
                new TimeSlot(new DateTimeImmutable($row['starts_at']), new DateTimeImmutable($row['ends_at'])),
                BookingStatus::from($row['status']),
                $attendees[$id],
            );
        }

        return $bookings;
    }
}
