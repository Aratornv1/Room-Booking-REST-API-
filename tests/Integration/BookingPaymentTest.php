<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration;

use DateTimeImmutable;
use PDO;
use Roombook\Domain\Booking\Exception\PaymentUnavailableException;
use Roombook\Domain\Booking\TimeSlot;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\ConnectionFactory;
use Roombook\Infrastructure\Database\PdoBookingRepository;
use Roombook\Infrastructure\Database\PdoPaymentStore;
use Roombook\Infrastructure\Database\PdoRoomRepository;
use Roombook\Infrastructure\Database\PdoTransactionManager;
use Roombook\Infrastructure\Database\PdoUserRepository;
use Roombook\Infrastructure\Logging\FileLogger;
use Roombook\Infrastructure\Payment\UnavailablePaymentGateway;
use Roombook\Infrastructure\SystemClock;
use Roombook\Services\Booking\BookingCreationService;
use Roombook\Services\Booking\BookingPolicy;
use Roombook\Services\Booking\NewBookingData;
use Roombook\Services\Payment\PaymentGatewayInterface;
use Roombook\Services\Payment\PaymentResult;
use Roombook\Services\Payment\PaymentSettlementService;
use RuntimeException;

/**
 * Checks the order of the steps of a paid booking, with a payment provider made for the test.
 */
final class BookingPaymentTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec("INSERT INTO users (name, email, password_hash) VALUES ('A', 'a@example.com', 'x')");
        $this->pdo->exec("INSERT INTO rooms (name, capacity, price_per_hour_cents) VALUES ('Room', 4, 1000)");
    }

    public function testTheChargeRunsAfterTheCommitAndWithoutLocks(): void
    {
        $other = ConnectionFactory::create(DatabaseConfig::fromEnv(self::testEnv()));
        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('isAvailable')->willReturn(true);
        $gateway->expects(self::once())->method('charge')->willReturnCallback(
            function () use ($other): PaymentResult {
                self::assertFalse($this->pdo->inTransaction());
                // Another connection sees the booking and can lock the room at once.
                $other->exec("SET lock_timeout = '500ms'");
                $other->beginTransaction();
                $other->exec('SELECT 1 FROM rooms WHERE id = 1 FOR UPDATE');
                self::assertSame(1, self::countPending($other));
                $other->rollBack();

                return PaymentResult::Succeeded;
            },
        );

        $booking = $this->service($gateway)->create(1, self::newBooking());

        self::assertNotNull($booking->activatedAt);
    }

    public function testABrokenChargeLeavesThePendingBookingForReconciliation(): void
    {
        $gateway = $this->createStub(PaymentGatewayInterface::class);
        $gateway->method('isAvailable')->willReturn(true);
        $gateway->method('charge')->willThrowException(new RuntimeException('The process stopped.'));

        try {
            $this->service($gateway)->create(1, self::newBooking());
            self::fail('The error did not reach the caller.');
        } catch (RuntimeException $exception) {
            self::assertSame('The process stopped.', $exception->getMessage());
        }

        // The money may be taken, so the booking must not disappear or free its time.
        self::assertSame(1, $this->rowCount('bookings WHERE activated_at IS NULL AND payment_failed_at IS NULL'));
    }

    public function testAPaidRoomCannotBeBookedWithoutAProvider(): void
    {
        try {
            $this->service(new UnavailablePaymentGateway())->create(1, self::newBooking());
            self::fail('The booking was accepted.');
        } catch (PaymentUnavailableException) {
            self::assertSame(0, $this->rowCount('bookings'));
        }
    }

    private function service(PaymentGatewayInterface $gateway): BookingCreationService
    {
        $connection = new Connection(fn (): PDO => $this->pdo);
        $clock = new SystemClock();

        return new BookingCreationService(
            new PdoBookingRepository($connection),
            new PdoRoomRepository($connection),
            new PdoUserRepository($connection),
            new PdoTransactionManager($connection),
            new BookingPolicy(),
            $clock,
            $gateway,
            new PaymentSettlementService(
                $gateway,
                new PdoPaymentStore($connection),
                $clock,
                new FileLogger(sys_get_temp_dir() . '/roombook-payment-test.log'),
            ),
        );
    }

    private static function newBooking(): NewBookingData
    {
        $start = new DateTimeImmutable('tomorrow 10:00 UTC');

        return new NewBookingData(1, 'Planning', new TimeSlot($start, $start->modify('+1 hour')), [], 'token');
    }

    private static function countPending(PDO $pdo): int
    {
        $statement = $pdo->query('SELECT COUNT(*) FROM bookings WHERE activated_at IS NULL');
        self::assertNotFalse($statement);
        $count = $statement->fetchColumn();
        self::assertIsInt($count);

        return $count;
    }
}
