<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Database;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Config\Env;
use Roombook\Infrastructure\Database\ConnectionFactory;
use Roombook\Infrastructure\Database\Migrator;
use Roombook\Infrastructure\Database\Seeder;
use RuntimeException;

final class SchemaTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private PDO $pdo;

    protected function setUp(): void
    {
        $env = Env::load(self::ROOT . '/.env.test');

        if (!isset($env['DB_NAME'])) {
            self::markTestSkipped('The test database is not configured. See README.md.');
        }

        // These tests delete all data, so they must never run against another database.
        if (($env['APP_ENV'] ?? '') !== 'test' || !str_ends_with($env['DB_NAME'], '_test')) {
            throw new RuntimeException('Tests need APP_ENV=test and a database name ending with "_test".');
        }

        $this->pdo = ConnectionFactory::create(DatabaseConfig::fromEnv($env));
        $this->pdo->exec('DROP SCHEMA IF EXISTS public CASCADE');
        $this->pdo->exec('CREATE SCHEMA public');
        $this->migrator()->migrate();
    }

    public function testMigrationsAreAppliedOnlyOnce(): void
    {
        self::assertSame([], $this->migrator()->migrate());
        self::assertSame(count($this->migrator()->files()), $this->rowCount('schema_migrations'));
    }

    public function testSeedCanBeLoadedTwice(): void
    {
        $seeder = new Seeder($this->pdo, self::ROOT . '/database/seeds/dev.sql');
        $seeder->seed();
        $seeder->seed();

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
        $this->pdo->exec("UPDATE bookings SET status = 'cancelled', cancelled_at = now(), cancelled_by = 1");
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

        $this->pdo->exec("UPDATE bookings SET status = 'cancelled'");
    }

    private function migrator(): Migrator
    {
        return new Migrator($this->pdo, self::ROOT . '/database/migrations');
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

    private function rowCount(string $table): int
    {
        $statement = $this->pdo->query('SELECT COUNT(*) FROM ' . $table);
        self::assertNotFalse($statement);
        $count = $statement->fetchColumn();
        self::assertIsInt($count);

        return $count;
    }
}
