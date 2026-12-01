<?php

declare(strict_types=1);

namespace Tests\Integration\Api;

use App\Domain\User\Role;
use RuntimeException;

/**
 * Checks what leaves the server. The real Sentry package sends its events to a local server.
 */
final class SentryApiTest extends BookingApiTestCase
{
    private const string PASSWORD = 'correct horse battery';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearSentryEvents();
        $this->clearPaymentRecords();
    }

    public function testAnUnexpectedErrorIsSentOnceAndWithoutPrivateData(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        // The insert of the user fails. PostgreSQL puts the whole new row into the error details.
        $this->pdo->exec("ALTER TABLE users ADD CONSTRAINT users_test_check CHECK (name <> 'Private Name')");

        $response = $admin->request(
            'POST',
            '/api/register?secret=query-value',
            ['name' => 'Private Name', 'email' => 'private@example.com', 'password' => self::PASSWORD],
            ['User-Agent' => 'private-agent', 'X-Forwarded-For' => '198.51.100.77'],
        );

        self::assertSame(500, $response->status, $response->body);
        $events = $this->sentryEvents();
        // The error is also in the log, which must not make a second event.
        self::assertCount(1, $events, $this->sentryTraffic() . $this->serverLog());
        $traffic = $this->sentryTraffic();
        self::assertStringContainsString('Database error (SQLSTATE 23514)', $traffic);
        $tags = $events[0]['tags'] ?? null;
        self::assertIsArray($tags);
        self::assertSame($response->header('X-Request-ID'), $tags['request_id'] ?? null);
        self::assertSame('roombook', $events[0]['server_name'] ?? null);

        foreach (
            [
                'private@example.com',
                'Private Name',
                self::PASSWORD,
                '$2y$',
                'insert into',
                'users_test_check',
                'Failing row',
                'query-value',
                'private-agent',
                '198.51.100.77',
                'roombook_session',
                (string) $admin->csrfToken,
                (string) $admin->sessionCookie,
                $this->sessionIdOf($admin),
                '"request":{"',
                '"user":',
                '"breadcrumbs"',
                (string) gethostname(),
            ] as $secret
        ) {
            self::assertStringNotContainsStringIgnoringCase($secret, $traffic);
        }
    }

    public function testExpectedRefusalsAreNotSent(): void
    {
        $this->createPaidRoom();
        $client = $this->loggedInAs(Role::User);
        $guest = $this->client();
        $booking = self::booking(changes: ['room_id' => 1, 'payment_token' => 'tok_declined']);

        $statuses = [
            $guest->request('GET', '/api/rooms')->status,
            $guest->request('GET', '/api/missing')->status,
            $client->request('POST', '/api/bookings', '{}')->status,
            $client->request('POST', '/api/rooms', [])->status,
            $client->request('POST', '/api/bookings', $booking)->status,
        ];

        self::assertSame([401, 404, 422, 403, 402], $statuses, $this->serverLog());
        self::assertSame('', $this->sentryTraffic());
    }

    public function testAPaymentWithoutAnAnswerIsSentWithTheBookingId(): void
    {
        $this->createPaidRoom();
        $client = $this->loggedInAs(Role::User);

        $response = $client->request(
            'POST',
            '/api/bookings',
            self::booking(changes: ['room_id' => 1, 'payment_token' => 'tok_lost_response']),
        );

        self::assertSame(202, $response->status, $response->body . $this->serverLog());
        $events = $this->sentryEvents();
        self::assertCount(1, $events, $this->sentryTraffic());
        self::assertStringContainsString('Payment result unknown', $this->sentryTraffic());
        $tags = $events[0]['tags'] ?? null;
        self::assertIsArray($tags);
        self::assertEqualsCanonicalizing(['booking_id', 'request_id'], array_keys($tags));
        self::assertSame('1', $tags['booking_id']);
        self::assertSame($response->header('X-Request-ID'), $tags['request_id']);
        self::assertStringNotContainsString('tok_lost_response', $this->sentryTraffic());
    }

    private function createPaidRoom(): void
    {
        $this->createRoom('Paid');
        $this->pdo->exec('UPDATE rooms SET price_per_hour_cents = 1000');
    }

    public function testAFailedCommandIsSent(): void
    {
        $this->pdo->exec('ALTER TABLE login_throttles RENAME TO login_throttles_old');
        $process = proc_open(
            [PHP_BINARY, (string) realpath(self::ROOT . '/artisan'), 'login-throttles:prune'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            // Laravel sends no events of commands when APP_ENV is "testing".
            array_merge(self::testEnv(), self::applicationPaths(), ['APP_ENV' => 'local']),
        );

        if ($process === false) {
            throw new RuntimeException('Cannot start the command.');
        }

        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        self::assertNotSame(0, proc_close($process), $output);
        $events = $this->sentryEvents();
        self::assertCount(1, $events, $this->sentryTraffic() . $output);
        self::assertStringContainsString('Database error (SQLSTATE 42P01)', $this->sentryTraffic());
        $tags = $events[0]['tags'] ?? null;
        self::assertIsArray($tags);
        self::assertSame('login-throttles:prune', $tags['artisan_command'] ?? null);
    }
}
