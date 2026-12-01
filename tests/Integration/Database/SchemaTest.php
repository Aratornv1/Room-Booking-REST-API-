<?php

declare(strict_types=1);

namespace Tests\Integration\Database;

use Illuminate\Support\Facades\Artisan;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Integration\DatabaseTestCase;

final class SchemaTest extends DatabaseTestCase
{
    public function testMigrationsAreAppliedOnlyOnce(): void
    {
        $applied = $this->rowCount('migrations');

        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        // output() empties the buffer, so it is read only once.
        self::assertStringContainsString('Nothing to migrate', Artisan::output());
        self::assertSame($applied, $this->rowCount('migrations'));
        self::assertSame(count(glob(self::ROOT . '/database/migrations/*.php') ?: []), $applied);
    }

    public function testSeedCanBeLoadedTwice(): void
    {
        foreach (['first run', 'second run'] as $run) {
            self::assertSame(0, Artisan::call('db:seed', ['--force' => true]), $run . ': ' . Artisan::output());
        }

        self::assertSame(3, $this->rowCount('users'));
        self::assertSame(4, $this->rowCount('rooms'));
        self::assertSame(6, $this->rowCount('bookings'));
        self::assertSame(1, $this->rowCount('booking_attendees'));
    }

    public function testAdjacentBookingsAreAllowed(): void
    {
        $this->createUserAndRoom();
        $this->insertBooking('10:00', '11:00');
        $this->insertBooking('11:00', '12:00');
        $this->insertBooking('09:00', '10:00');

        self::assertSame(3, $this->rowCount('bookings'));
    }

    #[DataProvider('overlappingTimes')]
    public function testOverlappingActiveBookingsAreRejected(string $start, string $end): void
    {
        $this->createUserAndRoom();
        $this->insertBooking('10:00', '11:00');

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('bookings_no_overlap');

        $this->insertBooking($start, $end);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function overlappingTimes(): iterable
    {
        yield 'same time' => ['10:00', '11:00'];
        yield 'overlaps the start' => ['09:30', '10:01'];
        yield 'overlaps the end' => ['10:59', '11:30'];
        yield 'inside' => ['10:15', '10:45'];
        yield 'around' => ['09:00', '12:00'];
    }

    public function testACancelledBookingFreesTheTime(): void
    {
        $this->createUserAndRoom();
        $this->insertBooking('10:00', '11:00');
        $this->pdo->exec('UPDATE bookings SET cancelled_at = now(), cancelled_by = 1');
        $this->insertBooking('10:00', '11:00');

        self::assertSame(2, $this->rowCount('bookings'));
    }

    public function testDurationBoundariesAreAccepted(): void
    {
        $this->createUserAndRoom();
        $this->insertBooking('08:00', '08:15');
        $this->insertBooking('12:00', '16:00');

        self::assertSame(2, $this->rowCount('bookings'));
    }

    #[DataProvider('invalidDurations')]
    public function testInvalidDurationsAreRejected(string $start, string $end): void
    {
        $this->createUserAndRoom();

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('bookings_duration');

        $this->insertBooking($start, $end);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidDurations(): iterable
    {
        yield '14 minutes' => ['10:00', '10:14'];
        yield '241 minutes' => ['10:00', '14:01'];
    }

    public function testACancelledBookingNeedsCancellationData(): void
    {
        $this->createUserAndRoom();
        $this->insertBooking('10:00', '11:00');

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('bookings_cancellation');

        $this->pdo->exec('UPDATE bookings SET cancelled_at = now()');
    }

    public function testABookingCannotBeBothCancelledAndCompleted(): void
    {
        $this->createUserAndRoom();
        $this->insertBooking('10:00', '11:00');

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('bookings_one_final_state');

        $this->pdo->exec('UPDATE bookings SET cancelled_at = now(), cancelled_by = 1, completed_at = now()');
    }

    #[DataProvider('impossiblePaymentStates')]
    public function testAnImpossiblePaymentStateIsRejected(string $changes, string $constraint): void
    {
        $this->createUserAndRoom();
        $this->insertBooking('10:00', '11:00');

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage($constraint);

        $this->pdo->exec('UPDATE bookings SET ' . $changes);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function impossiblePaymentStates(): iterable
    {
        yield 'a free booking that waits for a payment' => ['activated_at = NULL', 'bookings_activation'];
        yield 'an amount without a payment key' => ['amount_cents = 100', 'bookings_payment_key'];
        yield 'a failed payment of an active booking' => ['payment_failed_at = now()', 'bookings_payment_failure'];
        yield 'a refund without a cancellation' => [
            "amount_cents = 100, payment_key = 'key', refunded_at = now()",
            'bookings_refund',
        ];
    }

    private function createUserAndRoom(): void
    {
        $this->pdo->exec("INSERT INTO users (name, email, password_hash) VALUES ('A', 'a@example.com', 'x')");
        $this->pdo->exec("INSERT INTO rooms (name, capacity) VALUES ('Room', 4)");
    }

    private function insertBooking(string $start, string $end): void
    {
        $this->pdo
            ->prepare(
                'INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at)
                 VALUES (1, 1, :title, :starts_at, :ends_at)',
            )
            ->execute([
                'title' => 'Meeting',
                'starts_at' => '2030-01-01 ' . $start . ':00+00',
                'ends_at' => '2030-01-01 ' . $end . ':00+00',
            ]);
    }
}
