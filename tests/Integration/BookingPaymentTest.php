<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\Booking\Exception\PaymentUnavailableException;
use App\Domain\Booking\TimeSlot;
use App\Payment\UnavailablePaymentGateway;
use App\Services\Booking\BookingCreationService;
use App\Services\Booking\NewBookingData;
use App\Services\Payment\PaymentGatewayInterface;
use App\Services\Payment\PaymentResult;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PDO;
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
        $other = self::newPdo();
        $gateway = $this->createMock(PaymentGatewayInterface::class);
        $gateway->method('isAvailable')->willReturn(true);
        $gateway->expects(self::once())->method('charge')->willReturnCallback(
            function () use ($other): PaymentResult {
                self::assertSame(0, DB::transactionLevel());
                self::assertFalse(DB::getPdo()->inTransaction());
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
        $this->app->instance(PaymentGatewayInterface::class, $gateway);

        return $this->app->make(BookingCreationService::class);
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
