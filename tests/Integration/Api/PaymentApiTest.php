<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

use Roombook\Domain\User\Role;
use RuntimeException;

/**
 * Bookings of a paid room with the simulated payment provider.
 */
final class PaymentApiTest extends BookingApiTestCase
{
    private const int PRICE_PER_HOUR = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createRoom();
        $this->pdo->exec('UPDATE rooms SET price_per_hour_cents = ' . self::PRICE_PER_HOUR);
        $this->clearPaymentRecords();
    }

    public function testASuccessfulChargeActivatesTheBooking(): void
    {
        $user = $this->loggedInAs(Role::User);

        $response = $user->request('POST', '/api/bookings', self::paid('tok_success', '10:00', '11:30'));

        self::assertSame(201, $response->status, $response->body . $this->serverLog());
        self::assertSame('active', $response->string('data', 'status'));
        self::assertNotSame('', $response->string('data', 'activated_at'));
        self::assertSame(1500, self::data($response)['amount_cents']);
        self::assertSame([['charge', 'succeeded', 1500]], $this->payments());
        // The token must not reach the records of the provider or a log.
        self::assertStringNotContainsString('tok_success', $this->serverLog() . $this->rawPaymentRecords());
    }

    public function testADeclinedPaymentFreesTheTime(): void
    {
        $first = $this->loggedInAs(Role::User);
        $second = $this->loggedInAs(Role::User);

        $declined = $first->request('POST', '/api/bookings', self::paid('tok_declined'));
        $next = $second->request('POST', '/api/bookings', self::paid('tok_success'));

        self::assertSame(402, $declined->status, $declined->body . $this->serverLog());
        self::assertSame('payment_declined', $declined->string('error', 'code'));
        self::assertSame('1', $declined->string('error', 'details', 'booking_id'));
        self::assertSame(201, $next->status, $next->body);
        // The failed attempt stays in the history of its owner.
        $failed = $first->request('GET', '/api/bookings/1');
        self::assertSame('payment_failed', $failed->string('data', 'status'));
        self::assertNull(self::data($failed)['activated_at']);
        self::assertSame(
            ['page' => 1, 'per_page' => 20, 'total' => 1],
            $first->request('GET', '/api/bookings?status=payment_failed')->json()['meta'],
        );
    }

    public function testDeclinedPaymentsDoNotCountTowardsTheLimit(): void
    {
        $user = $this->loggedInAs(Role::User);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            self::assertSame(402, $user->request('POST', '/api/bookings', self::paid('tok_declined'))->status);
        }

        self::assertSame(201, $user->request('POST', '/api/bookings', self::paid('tok_success'))->status);
    }

    public function testALostAnswerKeepsTheTimeUntilReconciliation(): void
    {
        $owner = $this->loggedInAs(Role::User);
        $other = $this->loggedInAs(Role::User);
        $admin = $this->loggedInAs(Role::Admin);

        $pending = $owner->request('POST', '/api/bookings', self::paid('tok_lost_response'));
        $overlap = $other->request('POST', '/api/bookings', self::paid('tok_success'));
        $cancel = $owner->request('DELETE', '/api/bookings/1');
        $statistics = $admin->request(
            'GET',
            '/api/stats/rooms?from=' . self::day() . 'T00:00:00Z&to=' . self::day(1) . 'T00:00:00Z',
        );

        self::assertSame(202, $pending->status, $pending->body . $this->serverLog());
        self::assertSame('pending', $pending->string('data', 'status'));
        self::assertNull(self::data($pending)['activated_at']);
        self::assertSame('booking_overlap', $overlap->string('error', 'code'));
        self::assertSame('booking_not_cancellable', $cancel->string('error', 'code'));
        // A booking that is not paid yet is not a booked time in the statistics.
        self::assertStringContainsString('"bookings_count":0', $statistics->body);
        // Only the first booking was charged: nobody pays for a time that is taken.
        self::assertSame([['charge', 'succeeded', 1000]], $this->payments());

        // The request of a young pending booking can still be running.
        self::assertSame('Activated: 0, failed: 0, refunded: 0, unresolved: 0', $this->reconcile());
        $this->makePendingBookingsOld();
        self::assertSame('Activated: 1, failed: 0, refunded: 0, unresolved: 0', $this->reconcile());
        self::assertSame('Activated: 0, failed: 0, refunded: 0, unresolved: 0', $this->reconcile());

        self::assertSame('active', $owner->request('GET', '/api/bookings/1')->string('data', 'status'));
        self::assertSame([['charge', 'succeeded', 1000]], $this->payments());
    }

    public function testAPaymentThatNeverReachedTheProviderFails(): void
    {
        $owner = $this->loggedInAs(Role::User);
        $other = $this->loggedInAs(Role::User);

        $pending = $owner->request('POST', '/api/bookings', self::paid('tok_no_connection'));
        $this->makePendingBookingsOld();
        $report = $this->reconcile();
        $next = $other->request('POST', '/api/bookings', self::paid('tok_success'));

        self::assertSame(202, $pending->status, $pending->body . $this->serverLog());
        self::assertSame('Activated: 0, failed: 1, refunded: 0, unresolved: 0', $report);
        self::assertSame(201, $next->status, $next->body);
        self::assertSame(
            'payment_failed',
            $owner->request('GET', '/api/bookings/1')->string('data', 'status'),
        );
    }

    public function testAPendingBookingCountsTowardsTheLimit(): void
    {
        $user = $this->loggedInAs(Role::User);
        $this->insertBooking(1, '2098-01-01T10:00:00Z', '2098-01-01T11:00:00Z');
        $this->insertBooking(1, '2098-01-02T10:00:00Z', '2098-01-02T11:00:00Z');
        $user->request('POST', '/api/bookings', self::paid('tok_no_connection'));

        $fourth = $user->request('POST', '/api/bookings', self::paid('tok_success', '12:00', '13:00'));

        self::assertSame('booking_limit_reached', $fourth->string('error', 'code'));
        self::assertSame([], $this->payments());
    }

    public function testAPaidRoomNeedsAPaymentToken(): void
    {
        $response = $this->loggedInAs(Role::User)->request('POST', '/api/bookings', self::booking());

        self::assertSame(422, $response->status, $response->body);
        self::assertSame('Is required for a paid room.', $response->string('error', 'details', 'payment_token'));
        self::assertSame(0, $this->rowCount('bookings'));
        self::assertSame([], $this->payments());
    }

    public function testAFreeRoomIsNeverCharged(): void
    {
        $this->pdo->exec('UPDATE rooms SET price_per_hour_cents = 0');

        $response = $this->loggedInAs(Role::User)
            ->request('POST', '/api/bookings', self::paid('tok_declined'));

        self::assertSame(201, $response->status, $response->body);
        self::assertSame(0, self::data($response)['amount_cents']);
        self::assertSame([], $this->payments());
    }

    public function testANewPriceDoesNotChangeEarlierBookings(): void
    {
        $user = $this->loggedInAs(Role::User);
        $user->request('POST', '/api/bookings', self::paid('tok_success'));
        $this->loggedInAs(Role::Admin)->request('PATCH', '/api/rooms/1', ['price_per_hour_cents' => 5000]);

        self::assertSame(1000, self::data($user->request('GET', '/api/bookings/1'))['amount_cents']);
    }

    public function testACancelledPaidBookingIsRefundedOnce(): void
    {
        $user = $this->loggedInAs(Role::User);
        $user->request('POST', '/api/bookings', self::paid('tok_success'));

        $cancel = $user->request('DELETE', '/api/bookings/1');
        $report = $this->reconcile();

        self::assertSame(204, $cancel->status, $cancel->body . $this->serverLog());
        self::assertNotSame('', $user->request('GET', '/api/bookings/1')->string('data', 'refunded_at'));
        self::assertSame('Activated: 0, failed: 0, refunded: 0, unresolved: 0', $report);
        self::assertSame([['charge', 'succeeded', 1000], ['refund', 'succeeded', null]], $this->payments());
    }

    public function testARefundWithoutConfirmationIsRepeated(): void
    {
        $user = $this->loggedInAs(Role::User);
        $user->request('POST', '/api/bookings', self::paid('tok_success'));
        // The provider does not confirm a refund while its record of the charge is missing.
        $records = $this->rawPaymentRecords();
        $this->clearPaymentRecords();

        $cancel = $user->request('DELETE', '/api/bookings/1');
        $whileFailing = $this->reconcile();
        file_put_contents(self::$directory . '/payments.jsonl', $records);
        $afterRecovery = $this->reconcile();

        self::assertSame(204, $cancel->status, $cancel->body . $this->serverLog());
        self::assertSame('Activated: 0, failed: 0, refunded: 0, unresolved: 1', $whileFailing);
        self::assertSame('Activated: 0, failed: 0, refunded: 1, unresolved: 0', $afterRecovery);
        self::assertSame(1, $this->rowCount('bookings WHERE refunded_at IS NOT NULL'));
        self::assertStringContainsString('Refund not confirmed', $this->serverLog());
    }

    /**
     * @return array<string, mixed>
     */
    private static function paid(string $token, string $start = '10:00', string $end = '11:00'): array
    {
        return self::booking($start, $end, ['payment_token' => $token]);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function data(ApiResponse $response): array
    {
        $data = $response->json()['data'];
        self::assertIsArray($data);

        return $data;
    }

    private function makePendingBookingsOld(): void
    {
        $this->pdo->exec("UPDATE bookings SET created_at = now() - INTERVAL '3 minutes'");
    }

    /**
     * Runs bin/reconcile-payments as a real process on the same database and records.
     *
     * @return string The report of the script
     */
    private function reconcile(): string
    {
        // A relative path starts at the project root. The directory var/ is not committed.
        $log = 'var/log/reconcile-test-' . bin2hex(random_bytes(6)) . '.log';
        $process = proc_open(
            [PHP_BINARY, (string) realpath(self::ROOT . '/bin/reconcile-payments')],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            // Real variables take precedence over .env, so the script uses the test database.
            array_merge(self::testEnv(), [
                'LOG_PATH' => $log,
                'PAYMENT_LEDGER_PATH' => self::$directory . '/payments.jsonl',
            ]),
        );

        if ($process === false) {
            throw new RuntimeException('Cannot start the script.');
        }

        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if (is_file(self::ROOT . '/' . $log)) {
            file_put_contents(
                self::$directory . '/server.log',
                (string) file_get_contents(self::ROOT . '/' . $log),
                FILE_APPEND,
            );
            unlink(self::ROOT . '/' . $log);
        }

        self::assertSame(0, $exitCode, $output . $errors);
        // The report is the last line. PHP can print warnings about its own settings first.
        $lines = explode("\n", trim($output));

        return trim($lines[count($lines) - 1]);
    }
}
