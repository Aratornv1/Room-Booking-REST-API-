<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

use CurlHandle;
use PDO;
use Roombook\Domain\User\Role;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Database\ConnectionFactory;

/**
 * Sends real simultaneous requests. Every request goes to its own server process and uses its
 * own session, because PHP runs the requests of one session one after another.
 */
final class BookingConcurrencyTest extends BookingApiTestCase
{
    private ?PDO $locker = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createRoom();
    }

    protected function tearDown(): void
    {
        if ($this->locker?->inTransaction()) {
            $this->locker->rollBack();
        }

        $this->locker = null;
    }

    public function testSimultaneousOverlappingRequestsCreateOneBooking(): void
    {
        $clients = [$this->loggedInAs(Role::User), $this->loggedInAs(Role::User)];

        // Both requests stop at the room lock, so both are inside a transaction at once.
        $responses = $this->raceBehindALock('SELECT 1 FROM rooms WHERE id = 1 FOR UPDATE', [
            self::create($clients[0], self::booking('10:00', '11:00')),
            self::create($clients[1], self::booking('10:30', '11:30')),
        ]);

        self::assertSame([201, 409], self::statuses($responses), $this->serverLog());
        self::assertSame('booking_overlap', self::conflict($responses));
        self::assertSame(1, $this->rowCount('bookings'));
    }

    public function testOnlyTheWinnerOfARaceForAPaidRoomIsCharged(): void
    {
        $this->pdo->exec('UPDATE rooms SET price_per_hour_cents = 1000');
        $this->clearPaymentRecords();
        $clients = [$this->loggedInAs(Role::User), $this->loggedInAs(Role::User)];
        $body = self::booking(changes: ['payment_token' => 'tok_success']);

        $responses = $this->raceBehindALock('SELECT 1 FROM rooms WHERE id = 1 FOR UPDATE', [
            self::create($clients[0], $body),
            self::create($clients[1], $body),
        ]);

        self::assertSame([201, 409], self::statuses($responses), $this->serverLog());
        self::assertSame([['charge', 'succeeded', 1000]], $this->payments());
    }

    public function testTheLimitHoldsForSimultaneousRequestsOfOneUser(): void
    {
        $email = $this->createUser(Role::User);
        $this->insertBooking(1, '2098-01-01T10:00:00Z', '2098-01-01T11:00:00Z');
        $this->insertBooking(1, '2098-01-02T10:00:00Z', '2098-01-02T11:00:00Z');
        $this->createRoom('Red');
        $clients = [$this->loginClient($email), $this->loginClient($email)];

        // Different rooms and times, so only the user lock can stop the second booking.
        $responses = $this->raceBehindALock('SELECT 1 FROM users WHERE id = 1 FOR UPDATE', [
            self::create($clients[0], self::booking('10:00', '11:00')),
            self::create($clients[1], self::booking('12:00', '13:00', ['room_id' => 2])),
        ]);

        self::assertSame([201, 409], self::statuses($responses), $this->serverLog());
        self::assertSame('booking_limit_reached', self::conflict($responses));
        self::assertSame(3, $this->rowCount('bookings'));
    }

    public function testRepeatedUncontrolledRacesNeverCreateAnOverlap(): void
    {
        $clients = [];

        for ($number = 0; $number < 4; $number++) {
            $clients[] = $this->loggedInAs(Role::User);
        }

        for ($round = 0; $round < 15; $round++) {
            $responses = $this->send(array_map(
                static fn (ApiClient $client): array => self::create($client, self::booking()),
                $clients,
            ));

            self::assertSame([201, 409, 409, 409], self::statuses($responses), $this->serverLog());
            self::assertSame(1, $this->rowCount('bookings'));
            $this->pdo->exec('DELETE FROM bookings');
        }
    }

    public function testABookingThatWaitsForADisablingUpdateIsRejected(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        $user = $this->loggedInAs(Role::User);

        $responses = $this->raceBehindALock('SELECT 1 FROM rooms WHERE id = 1 FOR UPDATE', [
            [$admin, 'PATCH', '/api/rooms/1', ['is_active' => false]],
            self::create($user, self::booking()),
        ], inOrder: true);

        [$update, $booking] = $responses;
        self::assertSame([200, 409], [$update->status, $booking->status], $this->serverLog());
        self::assertSame('room_disabled', $booking->string('error', 'code'));
        self::assertSame(0, $this->rowCount('bookings'));
    }

    public function testADisablingUpdateThatWaitsForABookingKeepsIt(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        $user = $this->loggedInAs(Role::User);

        $responses = $this->raceBehindALock('SELECT 1 FROM rooms WHERE id = 1 FOR UPDATE', [
            self::create($user, self::booking()),
            [$admin, 'PATCH', '/api/rooms/1', ['is_active' => false]],
        ], inOrder: true);

        [$booking, $update] = $responses;
        self::assertSame([201, 200], [$booking->status, $update->status], $this->serverLog());
        self::assertSame(1, $this->rowCount('bookings WHERE ' . self::ACTIVE));
        self::assertSame(1, $this->rowCount('rooms WHERE NOT is_active'));
    }

    public function testSimultaneousCancellationsCancelABookingOnce(): void
    {
        $email = $this->createUser(Role::User);
        $this->insertBooking(1, '2098-01-01T10:00:00Z', '2098-01-01T11:00:00Z');
        $owner = $this->loginClient($email);
        $admin = $this->loggedInAs(Role::Admin);

        // Both requests read the booking as active, and then both wait to update it.
        $responses = $this->raceBehindALock('SELECT 1 FROM bookings WHERE id = 1 FOR UPDATE', [
            [$owner, 'DELETE', '/api/bookings/1', null],
            [$admin, 'DELETE', '/api/bookings/1', null],
        ]);

        self::assertSame([204, 409], self::statuses($responses), $this->serverLog());
        self::assertSame('booking_not_cancellable', self::conflict($responses));
        // The data must name the user whose request succeeded.
        $winner = $responses[0]->status === 204 ? 1 : 2;
        self::assertSame(1, $this->rowCount("bookings WHERE cancelled_at IS NOT NULL AND cancelled_by = $winner"));
    }

    public function testALockTimeoutOfARoomUpdateGivesServiceUnavailable(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        $locker = $this->secondConnection();
        $locker->beginTransaction();
        $locker->exec('SELECT 1 FROM rooms WHERE id = 1 FOR UPDATE');

        $response = $admin->request('PATCH', '/api/rooms/1', ['is_active' => false]);
        $locker->rollBack();

        self::assertSame(503, $response->status, $response->body);
        self::assertSame('temporarily_unavailable', $response->string('error', 'code'));
        self::assertSame('1', $response->header('Retry-After'));
        self::assertSame(1, $this->rowCount('rooms WHERE is_active'));
    }

    public function testALockTimeoutGivesServiceUnavailable(): void
    {
        $client = $this->loggedInAs(Role::User);
        $locker = $this->secondConnection();
        $locker->beginTransaction();
        $locker->exec('SELECT 1 FROM rooms WHERE id = 1 FOR UPDATE');

        $response = $client->request('POST', '/api/bookings', self::booking());
        $locker->rollBack();

        self::assertSame(503, $response->status, $response->body);
        self::assertSame('temporarily_unavailable', $response->string('error', 'code'));
        self::assertSame('1', $response->header('Retry-After'));
        self::assertSame(0, $this->rowCount('bookings'));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{ApiClient, non-empty-string, string, array<string, mixed>}
     */
    private static function create(ApiClient $client, array $body): array
    {
        return [$client, 'POST', '/api/bookings', $body];
    }

    /**
     * Holds a lock until all requests wait for it, and then releases it.
     *
     * @param list<array{ApiClient, non-empty-string, string, array<string, mixed>|null}> $requests
     * @param bool $inOrder Start each request when the earlier ones wait, so they queue in this order
     *
     * @return list<ApiResponse> In the order of the requests
     */
    private function raceBehindALock(string $lockingQuery, array $requests, bool $inOrder = false): array
    {
        $locker = $this->secondConnection();
        $locker->beginTransaction();
        $locker->exec($lockingQuery);
        $released = false;

        $responses = $this->send(
            $requests,
            function () use ($locker, &$released, $requests): void {
                if (!$released && $this->waitingForALock() === count($requests)) {
                    $locker->rollBack();
                    $released = true;
                }
            },
            $inOrder ? fn (int $started): bool => $this->waitingForALock() >= $started : null,
        );

        self::assertTrue($released, 'Not all requests waited for the lock at the same time.');

        return $responses;
    }

    /**
     * Sends the requests at the same time, each one to its own server.
     *
     * @param list<array{ApiClient, non-empty-string, string, array<string, mixed>|null}> $requests
     * @param (callable(): void)|null   $whileRunning
     * @param (callable(int): bool)|null $mayStart Gets the number of started requests
     *
     * @return list<ApiResponse> In the order of the requests that started
     */
    private function send(array $requests, ?callable $whileRunning = null, ?callable $mayStart = null): array
    {
        $multi = curl_multi_init();
        /** @var list<ApiClient> $clients */
        $clients = [];
        /** @var list<CurlHandle> $handles */
        $handles = [];
        /** @var array<int, array<string, list<string>>> $headers */
        $headers = [];

        do {
            while (
                count($handles) < count($requests)
                && ($mayStart === null || $mayStart(count($handles)))
            ) {
                $index = count($handles);
                [$client, $method, $path, $body] = $requests[$index];
                $clients[$index] = $this->onServer($client, $index);
                $headers[$index] = [];
                $handle = $clients[$index]->handle($method, $path, $body, [], $headers[$index]);
                curl_multi_add_handle($multi, $handle);
                $handles[] = $handle;
            }

            $status = curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.05);

            if ($whileRunning !== null) {
                $whileRunning();
            }
        } while ($status === CURLM_OK && $running > 0);

        $responses = [];

        foreach ($handles as $index => $handle) {
            $responses[] = $clients[$index]->response(
                $handle,
                $headers[$index],
                (string) curl_multi_getcontent($handle),
            );
            curl_multi_remove_handle($multi, $handle);
        }

        return $responses;
    }

    private function secondConnection(): PDO
    {
        return $this->locker = ConnectionFactory::create(DatabaseConfig::fromEnv(self::testEnv()));
    }

    private function waitingForALock(): int
    {
        $statement = $this->pdo->query(
            "SELECT COUNT(*) FROM pg_stat_activity
             WHERE datname = current_database() AND wait_event_type = 'Lock'",
        );
        self::assertNotFalse($statement);
        $count = $statement->fetchColumn();

        return is_int($count) ? $count : 0;
    }

    /**
     * @param list<ApiResponse> $responses
     *
     * @return list<int>
     */
    private static function statuses(array $responses): array
    {
        $statuses = array_map(static fn (ApiResponse $response): int => $response->status, $responses);
        sort($statuses);

        return $statuses;
    }

    /**
     * @param list<ApiResponse> $responses
     */
    private static function conflict(array $responses): string
    {
        foreach ($responses as $response) {
            if ($response->status === 409) {
                return $response->string('error', 'code');
            }
        }

        return '';
    }
}
