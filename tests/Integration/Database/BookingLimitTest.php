<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Database;

use DateTimeImmutable;
use PDOException;
use Roombook\Domain\Booking\Exception\BookingLimitReachedException;
use Roombook\Domain\Booking\TimeSlot;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\ConnectionFactory;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Tests\Integration\DatabaseTestCase;

/**
 * Checks the trigger that keeps the booking limit for writers that skip the application.
 */
final class BookingLimitTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec(
            "INSERT INTO users (name, email, password_hash)
             VALUES ('A', 'a@example.com', 'x'), ('B', 'b@example.com', 'x')",
        );
        $this->pdo->exec("INSERT INTO rooms (name, capacity) VALUES ('Room', 4)");
    }

    public function testAFourthFutureActiveBookingIsRejected(): void
    {
        $this->insertBookings(1, 2, 3);

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('bookings_future_limit');

        $this->insertBookings(4);
    }

    public function testOneStatementCannotPassTheLimit(): void
    {
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('bookings_future_limit');

        $this->pdo->exec(
            "INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at)
             SELECT 1, 1, 'Meeting', day + INTERVAL '10 hours', day + INTERVAL '11 hours'
             FROM generate_series(TIMESTAMPTZ '2098-01-01Z', TIMESTAMPTZ '2098-01-04Z', INTERVAL '1 day') day",
        );
    }

    public function testPastCancelledAndForeignBookingsDoNotCount(): void
    {
        $this->pdo->exec(
            "INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at)
             VALUES (1, 1, 'Past', '2000-01-01T10:00:00Z', '2000-01-01T11:00:00Z')",
        );
        $this->insertBookings(1, 2, 3);
        $this->cancel(3);
        $this->insertBookings(4);
        $this->insertBooking(2, 5);

        self::assertSame(3, $this->rowCount("bookings WHERE user_id = 1 AND status = 'active'
            AND starts_at > now()"));
        self::assertSame(6, $this->rowCount('bookings'));
    }

    public function testACancelledBookingCannotBecomeActiveOverTheLimit(): void
    {
        $this->insertBookings(1, 2, 3);
        $this->cancel(3);
        $this->insertBookings(4);

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('bookings_future_limit');

        $this->pdo->exec(
            "UPDATE bookings SET status = 'active', cancelled_at = NULL, cancelled_by = NULL
             WHERE status = 'cancelled'",
        );
    }

    public function testAnotherWriterOfTheSameUserWaits(): void
    {
        $this->insertBookings(1, 2);
        $this->pdo->beginTransaction();
        $this->insertBookings(3);

        $other = ConnectionFactory::create(DatabaseConfig::fromEnv(self::testEnv()));
        $other->exec("SET lock_timeout = '500ms'");

        try {
            // Without the lock in the trigger, this writer would not see the third booking.
            $other->exec(
                "INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at)
                 VALUES (1, 1, 'Meeting', '2098-01-04T10:00:00Z', '2098-01-04T11:00:00Z')",
            );
            self::fail('The second writer did not wait.');
        } catch (PDOException $exception) {
            self::assertSame('55P03', $exception->getCode());
        } finally {
            $this->pdo->rollBack();
        }
    }

    public function testTheRepositoryReportsTheErrorOfTheTrigger(): void
    {
        $this->insertBookings(1, 2, 3);
        $repository = new PdoBookingRepository(new Connection(fn () => $this->pdo));
        $slot = new TimeSlot(
            new DateTimeImmutable('2098-01-04T10:00:00Z'),
            new DateTimeImmutable('2098-01-04T11:00:00Z'),
        );

        $this->expectException(BookingLimitReachedException::class);

        $repository->create(1, 1, 'Meeting', $slot, []);
    }

    private function insertBookings(int ...$days): void
    {
        foreach ($days as $day) {
            $this->insertBooking(1, $day);
        }
    }

    private function insertBooking(int $userId, int $day): void
    {
        $this->pdo
            ->prepare(
                "INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at)
                 VALUES (1, :user_id, 'Meeting', :starts_at, :ends_at)",
            )
            ->execute([
                'user_id' => $userId,
                'starts_at' => sprintf('2098-01-%02dT10:00:00Z', $day),
                'ends_at' => sprintf('2098-01-%02dT11:00:00Z', $day),
            ]);
    }

    private function cancel(int $day): void
    {
        $this->pdo
            ->prepare(
                "UPDATE bookings SET status = 'cancelled', cancelled_at = now(), cancelled_by = 1
                 WHERE starts_at = :starts_at",
            )
            ->execute(['starts_at' => sprintf('2098-01-%02dT10:00:00Z', $day)]);
    }
}
