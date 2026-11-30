<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

abstract class BookingApiTestCase extends ApiTestCase
{
    protected function createRoom(string $name = 'Blue', int $capacity = 4): void
    {
        $this->pdo
            ->prepare('INSERT INTO rooms (name, capacity) VALUES (:name, :capacity)')
            ->execute(['name' => $name, 'capacity' => $capacity]);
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
            'starts_at' => '2099-01-01T' . $start . ':00Z',
            'ends_at' => '2099-01-01T' . $end . ':00Z',
            'attendees' => [],
        ], $changes);
    }

    /**
     * Inserts a booking directly, also in the past, which the API does not allow.
     */
    protected function insertBooking(int $userId, string $startsAt, string $endsAt, string $status = 'active'): void
    {
        $this->pdo
            ->prepare(
                'INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at, status)
                 VALUES (1, :user_id, :title, :starts_at, :ends_at, :status)',
            )
            ->execute([
                'user_id' => $userId,
                'title' => 'Old meeting',
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => $status,
            ]);
    }
}
