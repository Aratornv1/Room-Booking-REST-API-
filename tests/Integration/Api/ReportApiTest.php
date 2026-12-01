<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use Roombook\Domain\User\Role;

final class ReportApiTest extends BookingApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createRoom();
    }

    public function testShowsTheFreeTimeOfAFutureDay(): void
    {
        $user = $this->loggedInAs(Role::User);
        $user->request('POST', '/api/bookings', self::booking('10:00', '11:00'));
        $user->request('POST', '/api/bookings', self::booking('12:00', '13:00'));
        $user->request('DELETE', '/api/bookings/2');

        $response = $user->request('GET', '/api/rooms/1/availability?date=' . self::day());

        self::assertSame(200, $response->status, $response->body . $this->serverLog());
        self::assertSame([
            'room_id' => 1,
            'date' => self::day(),
            'timezone' => 'UTC',
            'is_active' => true,
            'free_slots' => [
                ['starts_at' => self::day() . 'T00:00:00Z', 'ends_at' => self::day() . 'T10:00:00Z'],
                ['starts_at' => self::day() . 'T11:00:00Z', 'ends_at' => self::day(1) . 'T00:00:00Z'],
            ],
        ], $response->json()['data']);
    }

    public function testAPastDayAndADisabledRoomHaveNoFreeTime(): void
    {
        $user = $this->loggedInAs(Role::User);

        $past = $user->request('GET', '/api/rooms/1/availability?date=2000-01-01')->json();
        $this->pdo->exec('UPDATE rooms SET is_active = FALSE');
        $disabled = $user->request('GET', '/api/rooms/1/availability?date=' . self::day())->json();

        self::assertIsArray($past['data']);
        self::assertIsArray($disabled['data']);
        self::assertSame([], $past['data']['free_slots']);
        self::assertSame([], $disabled['data']['free_slots']);
    }

    public function testADayBeyondTheBookingHorizonHasNoFreeTime(): void
    {
        $user = $this->loggedInAs(Role::User);

        $inside = $user->request('GET', '/api/rooms/1/availability?date=' . self::dayFromToday(89))->json();
        $beyond = $user->request('GET', '/api/rooms/1/availability?date=' . self::dayFromToday(92))->json();

        self::assertIsArray($inside['data']);
        self::assertIsArray($beyond['data']);
        self::assertNotSame([], $inside['data']['free_slots']);
        self::assertSame([], $beyond['data']['free_slots']);
    }

    #[DataProvider('invalidDates')]
    public function testAvailabilityNeedsAValidDate(string $query): void
    {
        $response = $this->loggedInAs(Role::User)->request('GET', '/api/rooms/1/availability' . $query);

        self::assertSame(422, $response->status, $response->body);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDates(): iterable
    {
        yield 'missing' => [''];
        yield 'impossible' => ['?date=2099-02-30'];
        yield 'other format' => ['?date=01.01.2099'];
        yield 'array' => ['?date[]=2099-01-01'];
        yield 'year before the range' => ['?date=0001-01-01'];
        yield 'year after the range' => ['?date=9999-12-31'];
    }

    public function testAvailabilityNeedsALoginAndAnExistingRoom(): void
    {
        $guest = $this->client()->request('GET', '/api/rooms/1/availability?date=' . self::day());
        $missing = $this->loggedInAs(Role::User)->request('GET', '/api/rooms/9/availability?date=' . self::day());

        self::assertSame([401, 404], [$guest->status, $missing->status]);
    }

    public function testStatisticsClipHoursAndSkipCancelledBookings(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        $this->createRoom('Empty');
        // Half of this booking is inside the period.
        $this->insertBooking(1, '2029-12-31T23:00:00Z', '2030-01-01T01:00:00Z', 'completed');
        $this->insertBooking(1, '2030-01-01T10:00:00Z', '2030-01-01T10:30:00Z');
        // These end or start exactly at an edge of the period, so they are outside it.
        $this->insertBooking(1, '2029-12-31T20:00:00Z', '2029-12-31T21:00:00Z');
        $this->insertBooking(1, '2030-01-02T00:00:00Z', '2030-01-02T01:00:00Z');
        // One user can have only 3 future active bookings, so this one is cancelled in the insert.
        $this->pdo->exec(
            "INSERT INTO bookings
                 (room_id, user_id, title, starts_at, ends_at, status, cancelled_at, cancelled_by)
             VALUES (1, 1, 'Cancelled', '2030-01-01T12:00:00Z', '2030-01-01T13:00:00Z',
                     'cancelled', now(), 1)",
        );

        $response = $admin->request(
            'GET',
            '/api/stats/rooms?from=2030-01-01T00:00:00Z&to=2030-01-02T02:00:00%2B02:00',
        );

        self::assertSame(200, $response->status, $response->body . $this->serverLog());
        self::assertSame([
            ['room_id' => 1, 'room_name' => 'Blue', 'bookings_count' => 2, 'booked_hours' => 1.5],
            ['room_id' => 2, 'room_name' => 'Empty', 'bookings_count' => 0, 'booked_hours' => 0.0],
        ], $response->json()['data']);
    }

    public function testStatisticsIncludeTheLongestBookingThatReachesIntoThePeriod(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        // Starts 3 hours 59 minutes before the period and lasts 4 hours.
        $this->insertBooking(1, '2029-12-31T20:01:00Z', '2030-01-01T00:01:00Z', 'completed');

        $response = $admin->request('GET', '/api/stats/rooms?from=2030-01-01T00:00:00Z&to=2030-01-02T00:00:00Z');

        self::assertSame(
            [['room_id' => 1, 'room_name' => 'Blue', 'bookings_count' => 1, 'booked_hours' => 0.02]],
            $response->json()['data'],
        );
    }

    public function testOnlyAdminsSeeStatistics(): void
    {
        $query = '/api/stats/rooms?from=2030-01-01T00:00:00Z&to=2030-02-01T00:00:00Z';

        self::assertSame(401, $this->client()->request('GET', $query)->status);
        self::assertSame(403, $this->loggedInAs(Role::User)->request('GET', $query)->status);
    }

    #[DataProvider('invalidPeriods')]
    public function testStatisticsNeedAValidPeriod(string $query): void
    {
        $response = $this->loggedInAs(Role::Admin)->request('GET', '/api/stats/rooms?' . $query);

        self::assertSame(422, $response->status, $response->body);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPeriods(): iterable
    {
        yield 'missing end' => ['from=2030-01-01T00:00:00Z'];
        yield 'no time zone' => ['from=2030-01-01T00:00:00&to=2030-02-01T00:00:00Z'];
        yield 'empty period' => ['from=2030-01-01T00:00:00Z&to=2030-01-01T00:00:00Z'];
        yield 'too long' => ['from=2030-01-01T00:00:00Z&to=2031-01-02T00:01:00Z'];
        // PostgreSQL has no year zero, which this start is in UTC.
        yield 'year zero in UTC' => ['from=0001-01-01T00:00:00%2B02:00&to=0001-02-01T00:00:00Z'];
        yield 'year 10000 in UTC' => ['from=9999-12-01T00:00:00Z&to=9999-12-31T23:00:00-05:00'];
    }

    public function testTheScheduleNeedsALogin(): void
    {
        $response = $this->client()->request('GET', '/schedule');

        self::assertSame(401, $response->status);
        self::assertSame('text/html; charset=utf-8', $response->header('Content-Type'));
        self::assertStringContainsString('Log in required', $response->body);
        self::assertStringNotContainsString('Blue', $response->body);
    }

    public function testTheScheduleEscapesTextAndHidesDetailsFromOtherUsers(): void
    {
        $this->pdo->exec("UPDATE rooms SET name = '<b>Room</b>'");
        $ownerEmail = $this->createUser(Role::User);
        $this->pdo->exec("UPDATE users SET name = 'Owner \"&\" <i>'");
        // A meeting that is in progress now is always part of today.
        $this->pdo->exec(
            "INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at)
             VALUES (1, 1, '<script>alert(1)</script>', date_trunc('minute', now()) - interval '10 minutes',
                     date_trunc('minute', now()) + interval '10 minutes')",
        );

        $owner = $this->loginClient($ownerEmail)->request('GET', '/schedule');
        $other = $this->loggedInAs(Role::User)->request('GET', '/schedule');
        $admin = $this->loggedInAs(Role::Admin)->request('GET', '/schedule');

        self::assertSame(200, $owner->status, $owner->body . $this->serverLog());

        foreach ([$owner, $admin] as $response) {
            self::assertStringNotContainsString('<script>', $response->body);
            self::assertStringNotContainsString('<b>Room', $response->body);
            self::assertStringNotContainsString('<i>', $response->body);
            self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $response->body);
            self::assertStringContainsString('&lt;b&gt;Room&lt;/b&gt;', $response->body);
            self::assertStringContainsString('Owner &quot;&amp;&quot; &lt;i&gt;', $response->body);
        }

        self::assertStringContainsString('<td>Booked</td><td></td>', $other->body);
        self::assertStringNotContainsString('alert(1)', $other->body);
        self::assertStringNotContainsString('Owner', $other->body);
    }
}
