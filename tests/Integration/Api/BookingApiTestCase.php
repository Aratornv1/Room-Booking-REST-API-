<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

use DateTimeImmutable;
use DateTimeZone;

abstract class BookingApiTestCase extends ApiTestCase
{
    private static ?DateTimeImmutable $today = null;

    protected function createRoom(string $name = 'Blue', int $capacity = 4): void
    {
        $this->pdo
            ->prepare('INSERT INTO rooms (name, capacity) VALUES (:name, :capacity)')
            ->execute(['name' => $name, 'capacity' => $capacity]);
    }

    /**
     * Returns a date from today in UTC. The same today is used for the whole run, so a run
     * over midnight gets the same dates in the requests and in the expected values.
     *
     * @return string A date as YYYY-MM-DD
     */
    protected static function dayFromToday(int $days): string
    {
        self::$today ??= new DateTimeImmutable('today', new DateTimeZone('UTC'));

        return self::$today->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /**
     * Returns the day of the test bookings, which is inside the booking horizon.
     */
    protected static function day(int $offset = 0): string
    {
        return self::dayFromToday(30 + $offset);
    }

    /**
     * Returns the body of a booking request for a day in the future.
     *
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    protected static function booking(string $start = '10:00', string $end = '11:00', array $changes = []): array
    {
        return array_merge([
            'room_id' => 1,
            'title' => 'Planning',
            'starts_at' => self::day() . 'T' . $start . ':00Z',
            'ends_at' => self::day() . 'T' . $end . ':00Z',
            'attendees' => [],
        ], $changes);
    }

    /**
     * Inserts a booking directly, also in the past, which the API does not allow.
     */
    protected function insertBooking(
        int $userId,
        string $startsAt,
        string $endsAt,
        bool $isCompleted = false,
    ): void {
        $this->pdo
            ->prepare(
                'INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at, completed_at)
                 VALUES (1, :user_id, :title, :starts_at, :ends_at, :completed_at)',
            )
            ->execute([
                'user_id' => $userId,
                'title' => 'Old meeting',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'completed_at' => $isCompleted ? $endsAt : null,
            ]);
    }
}
