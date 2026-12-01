<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration;

use DateTimeImmutable;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoBookingCompletion;

final class CompleteBookingsTest extends DatabaseTestCase
{
    public function testCompletesOnlyFinishedActiveBookingsAndIsSafeToRepeat(): void
    {
        $this->pdo->exec("INSERT INTO users (name, email, password_hash) VALUES ('A', 'a@example.com', 'x')");
        $this->pdo->exec("INSERT INTO rooms (name, capacity) VALUES ('Blue', 4)");
        $this->pdo->exec(
            "INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at) VALUES
             (1, 1, 'ended', '2030-01-01T08:00:00Z', '2030-01-01T09:00:00Z'),
             (1, 1, 'ends now', '2030-01-01T09:00:00Z', '2030-01-01T10:00:00Z'),
             (1, 1, 'in progress', '2030-01-01T10:00:00Z', '2030-01-01T11:00:00Z')",
        );
        $this->pdo->exec(
            "INSERT INTO bookings
                 (room_id, user_id, title, starts_at, ends_at, cancelled_at, cancelled_by)
             VALUES (1, 1, 'cancelled', '2030-01-01T07:00:00Z', '2030-01-01T08:00:00Z', now(), 1)",
        );
        // A booking without a confirmed payment is never completed. Another user owns it,
        // because the first one already holds 3 future times.
        $this->pdo->exec("INSERT INTO users (name, email, password_hash) VALUES ('B', 'b@example.com', 'x')");
        $this->pdo->exec(
            "INSERT INTO bookings
                 (room_id, user_id, title, starts_at, ends_at, amount_cents, payment_key, activated_at)
             VALUES (1, 2, 'pending', '2030-01-01T05:00:00Z', '2030-01-01T06:00:00Z', 100, 'key', NULL)",
        );
        $repository = new PdoBookingCompletion(new Connection(fn () => $this->pdo));
        $now = new DateTimeImmutable('2030-01-01T10:00:00Z');

        self::assertSame(2, $repository->completeFinished($now));
        self::assertSame(0, $repository->completeFinished($now));
        // The repeated call did not change the times.
        self::assertSame(2, $this->rowCount("bookings WHERE completed_at = '2030-01-01T10:00:00Z'"));
        self::assertSame(1, $this->rowCount('bookings WHERE activated_at IS NOT NULL AND ' . self::ACTIVE));
        self::assertSame(1, $this->rowCount('bookings WHERE activated_at IS NULL AND completed_at IS NULL'));
        self::assertSame(1, $this->rowCount('bookings WHERE cancelled_at IS NOT NULL AND completed_at IS NULL'));
    }
}
