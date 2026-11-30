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
        $responses = $this->raceBehindALock(
            'SELECT 1 FROM rooms WHERE id = 1 FOR UPDATE',
            $clients,
            [self::booking('10:00', '11:00'), self::booking('10:30', '11:30')],
        );

        self::assertSame([201, 409], self::statuses($responses), $this->serverLog());
        self::assertSame('booking_overlap', self::conflict($responses));
        self::assertSame(1, $this->rowCount('bookings'));
    }

    public function testTheLimitHoldsForSimultaneousRequestsOfOneUser(): void
    {
        $email = $this->createUser(Role::User);
        $this->insertBooking(1, '2098-01-01T10:00:00Z', '2098-01-01T11:00:00Z');
        $this->insertBooking(1, '2098-01-02T10:00:00Z', '2098-01-02T11:00:00Z');
        $this->createRoom('Red');
        $clients = [$this->loginClient($email), $this->loginClient($email)];

        // Different rooms and times, so only the user lock can stop the second booking.
        $responses = $this->raceBehindALock(
            'SELECT 1 FROM users WHERE id = 1 FOR UPDATE',
            $clients,
            [self::booking('10:00', '11:00'), self::booking('12:00', '13:00', ['room_id' => 2])],
        );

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
            $responses = $this->send($clients, array_fill(0, 4, self::booking()), static fn (): null => null);

            self::assertSame([201, 409, 409, 409], self::statuses($responses), $this->serverLog());
            self::assertSame(1, $this->rowCount('bookings'));
            $this->pdo->exec('DELETE FROM bookings');
        }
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
     * Holds a lock until all requests wait for it, and then releases it.
     *
     * @param list<ApiClient>            $clients
     * @param list<array<string, mixed>> $bodies
     *
     * @return list<ApiResponse>
     */
    private function raceBehindALock(string $lockingQuery, array $clients, array $bodies): array
    {
        $locker = $this->secondConnection();
        $locker->beginTransaction();
        $locker->exec($lockingQuery);
        $released = false;

        $responses = $this->send($clients, $bodies, function () use ($locker, &$released, $clients): void {
            if (!$released && $this->waitingForALock() === count($clients)) {
                $locker->rollBack();
                $released = true;
            }
        });

        self::assertTrue($released, 'Not all requests waited for the lock at the same time.');

        return $responses;
    }

    /**
     * @param list<ApiClient>            $clients
     * @param list<array<string, mixed>> $bodies
     * @param callable(): (void|null)    $whileRunning
     *
     * @return list<ApiResponse>
     */
    private function send(array $clients, array $bodies, callable $whileRunning): array
    {
        $multi = curl_multi_init();
        /** @var list<CurlHandle> $handles */
        $handles = [];
        /** @var array<int, array<string, list<string>>> $headers */
        $headers = [];

        foreach ($clients as $index => $client) {
            $clients[$index] = $client = $this->onServer($client, $index);
            $headers[$index] = [];
            $handle = $client->handle('POST', '/api/bookings', $bodies[$index], [], $headers[$index]);
            curl_multi_add_handle($multi, $handle);
            $handles[] = $handle;
        }

        do {
            $status = curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.05);
            $whileRunning();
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
