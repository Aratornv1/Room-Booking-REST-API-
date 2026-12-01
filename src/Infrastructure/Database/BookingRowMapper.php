<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use DateTimeImmutable;
use DateTimeZone;
use Roombook\Domain\Booking\Booking;
use Roombook\Domain\Booking\TimeSlot;
use RuntimeException;

final class BookingRowMapper
{
    /**
     * Groups the joined rows, one per attendee, into bookings. The row order is kept.
     *
     * @param array<array-key, mixed> $rows
     *
     * @return list<Booking>
     */
    public function mapToBookings(array $rows): array
    {
        $firstRowById = [];
        $attendeesById = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !is_int($row['id'])) {
                throw new RuntimeException('Unexpected booking row.');
            }

            $firstRowById[$row['id']] ??= $row;
            $attendeesById[$row['id']] ??= [];

            if (is_string($row['attendee'])) {
                $attendeesById[$row['id']][] = $row['attendee'];
            }
        }

        $bookings = [];

        foreach ($firstRowById as $id => $row) {
            if (
                !is_int($row['room_id'])
                || !is_string($row['room_name'])
                || !is_int($row['user_id'])
                || !is_string($row['title'])
                || !is_string($row['starts_at'])
                || !is_string($row['ends_at'])
                || !is_int($row['amount_cents'])
                || ($row['payment_key'] !== null && !is_string($row['payment_key']))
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
                self::toOptionalUtc($row['activated_at']),
                self::toOptionalUtc($row['cancelled_at']),
                self::toOptionalUtc($row['completed_at']),
                $attendeesById[$id],
                $row['amount_cents'],
                $row['payment_key'],
                self::toOptionalUtc($row['payment_failed_at']),
                self::toOptionalUtc($row['refunded_at']),
            );
        }

        return $bookings;
    }

    private static function toUtc(string $time): DateTimeImmutable
    {
        return (new DateTimeImmutable($time))->setTimezone(new DateTimeZone('UTC'));
    }

    private static function toOptionalUtc(mixed $time): ?DateTimeImmutable
    {
        return match (true) {
            $time === null => null,
            is_string($time) => self::toUtc($time),
            default => throw new RuntimeException('Unexpected booking row.'),
        };
    }
}
