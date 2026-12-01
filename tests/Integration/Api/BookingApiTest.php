<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use Roombook\Domain\User\Role;

final class BookingApiTest extends BookingApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createRoom();
    }

    public function testCreatesABookingWithAttendeesInUtc(): void
    {
        $response = $this->loggedInAs(Role::User)->request('POST', '/api/bookings', self::booking(changes: [
            'starts_at' => self::day() . 'T12:00:00+02:00',
            'ends_at' => self::day() . 'T13:00:00+02:00',
            'attendees' => [' Carol@Example.com', 'bob@example.com'],
        ]));

        self::assertSame(201, $response->status, $response->body . $this->serverLog());
        self::assertSame('/api/bookings/1', $response->header('Location'));
        $data = $response->json()['data'];
        self::assertIsArray($data);
        // The database sets this time, so only its format is checked.
        self::assertIsString($data['activated_at']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $data['activated_at']);
        unset($data['activated_at']);
        self::assertSame([
            'id' => 1,
            'title' => 'Planning',
            'status' => 'active',
            'amount_cents' => 0,
            'cancelled_at' => null,
            'completed_at' => null,
            'payment_failed_at' => null,
            'refunded_at' => null,
            // The request used the offset +02:00.
            'starts_at' => self::day() . 'T10:00:00Z',
            'ends_at' => self::day() . 'T11:00:00Z',
            'room' => ['id' => 1, 'name' => 'Blue'],
            'owner_id' => 1,
            'attendees' => ['bob@example.com', 'carol@example.com'],
        ], $data);
    }

    public function testAdjacentBookingsAreAllowedAndOverlapsAreNot(): void
    {
        $user = $this->loggedInAs(Role::User);

        $first = $user->request('POST', '/api/bookings', self::booking('10:00', '11:00'));
        $next = $user->request('POST', '/api/bookings', self::booking('11:00', '12:00'));
        $overlap = $this->loggedInAs(Role::User)
            ->request('POST', '/api/bookings', self::booking('10:59', '11:30'));

        self::assertSame([201, 201, 409], [$first->status, $next->status, $overlap->status]);
        self::assertSame('booking_overlap', $overlap->string('error', 'code'));
        self::assertSame(2, $this->rowCount('bookings'));
    }

    public function testAFailedBookingLeavesNothingBehind(): void
    {
        $user = $this->loggedInAs(Role::User);
        $user->request('POST', '/api/bookings', self::booking());

        $user->request('POST', '/api/bookings', self::booking(changes: ['attendees' => ['a@example.com']]));

        self::assertSame(1, $this->rowCount('bookings'));
        self::assertSame(0, $this->rowCount('booking_attendees'));
    }

    public function testTheOwnerCountsTowardTheCapacity(): void
    {
        $user = $this->loggedInAs(Role::User);
        $guests = ['a@example.com', 'b@example.com', 'c@example.com', 'd@example.com'];

        $tooMany = $user->request('POST', '/api/bookings', self::booking(changes: ['attendees' => $guests]));
        $full = $user->request(
            'POST',
            '/api/bookings',
            self::booking(changes: ['attendees' => array_slice($guests, 1)]),
        );

        self::assertSame([422, 201], [$tooMany->status, $full->status]);
        self::assertSame('room_capacity_exceeded', $tooMany->string('error', 'code'));
    }

    public function testAUserCanHaveThreeFutureBookings(): void
    {
        $user = $this->loggedInAs(Role::User);
        // Neither a finished booking nor a meeting in progress counts.
        $this->insertBooking(1, '2000-01-01T10:00:00Z', '2000-01-01T11:00:00Z', isCompleted: true);
        $this->pdo->exec(
            "INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at)
             VALUES (1, 1, 'Now', date_trunc('minute', now()) - interval '10 minutes',
                     date_trunc('minute', now()) + interval '10 minutes')",
        );

        $statuses = [];

        foreach (['10', '11', '12', '13'] as $hour) {
            $response = $user->request('POST', '/api/bookings', self::booking("$hour:00", "$hour:30"));
            $statuses[] = $response->status;
        }

        self::assertSame([201, 201, 201, 409], $statuses);
        self::assertSame('booking_limit_reached', $response->string('error', 'code'));
    }

    public function testTheLimitAppliesToAdmins(): void
    {
        $admin = $this->loggedInAs(Role::Admin);

        foreach (['10', '11', '12'] as $hour) {
            $admin->request('POST', '/api/bookings', self::booking("$hour:00", "$hour:30"));
        }

        self::assertSame(409, $admin->request('POST', '/api/bookings', self::booking('13:00', '13:30'))->status);
    }

    public function testCancellationKeepsHistoryAndFreesTheTimeAndTheLimit(): void
    {
        $user = $this->loggedInAs(Role::User);

        foreach (['10', '11', '12'] as $hour) {
            $user->request('POST', '/api/bookings', self::booking("$hour:00", "$hour:30"));
        }

        self::assertSame(204, $user->request('DELETE', '/api/bookings/1')->status);

        $again = $user->request('POST', '/api/bookings', self::booking('10:00', '10:30'));
        $cancelled = $user->request('GET', '/api/bookings/1');

        self::assertSame(201, $again->status, $again->body);
        self::assertSame('cancelled', $cancelled->string('data', 'status'));
        self::assertMatchesRegularExpression('/Z$/D', $cancelled->string('data', 'cancelled_at'));
        self::assertSame(1, $this->rowCount('bookings WHERE cancelled_by = 1 AND cancelled_at IS NOT NULL'));
    }

    public function testACancelledOrStartedBookingCannotBeCancelled(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        $admin->request('POST', '/api/bookings', self::booking());
        $this->insertBooking(1, '2000-01-01T10:00:00Z', '2000-01-01T11:00:00Z');
        $admin->request('DELETE', '/api/bookings/1');

        $twice = $admin->request('DELETE', '/api/bookings/1');
        $started = $admin->request('DELETE', '/api/bookings/2');

        self::assertSame([409, 409], [$twice->status, $started->status]);
        self::assertSame('booking_not_cancellable', $started->string('error', 'code'));
    }

    public function testAUserCannotReadOrCancelAnotherUsersBooking(): void
    {
        $owner = $this->loggedInAs(Role::User);
        $owner->request('POST', '/api/bookings', self::booking());
        $other = $this->loggedInAs(Role::User);

        $read = $other->request('GET', '/api/bookings/1');
        $cancel = $other->request('DELETE', '/api/bookings/1');
        $missing = $other->request('GET', '/api/bookings/999');

        self::assertSame([404, 404], [$read->status, $cancel->status]);
        self::assertSame($missing->body, $read->body);
        self::assertSame([], $other->request('GET', '/api/bookings')->json()['data']);
        self::assertSame(1, $this->rowCount('bookings WHERE ' . self::ACTIVE));
    }

    public function testAnAttendeeHasNoAccessToTheBooking(): void
    {
        $guest = $this->createUser(Role::User);
        $this->loggedInAs(Role::User)
            ->request('POST', '/api/bookings', self::booking(changes: ['attendees' => [$guest]]));

        self::assertSame(404, $this->loginClient($guest)->request('GET', '/api/bookings/1')->status);
    }

    public function testAnAdminCanReadAndCancelAnyBooking(): void
    {
        $this->loggedInAs(Role::User)->request('POST', '/api/bookings', self::booking());
        $admin = $this->loggedInAs(Role::Admin);

        self::assertSame(200, $admin->request('GET', '/api/bookings/1')->status);
        self::assertSame(204, $admin->request('DELETE', '/api/bookings/1')->status);
        self::assertSame(1, $this->rowCount('bookings WHERE cancelled_by = 2'));
    }

    public function testChangesNeedAuthenticationAndACsrfToken(): void
    {
        $guest = $this->client();
        self::assertSame(401, $guest->request('POST', '/api/bookings', self::booking())->status);
        self::assertSame(401, $guest->request('GET', '/api/bookings')->status);

        $user = $this->loggedInAs(Role::User);
        $user->request('POST', '/api/bookings', self::booking());
        $user->csrfToken = null;

        $create = $user->request('POST', '/api/bookings', self::booking('12:00', '13:00'));
        $cancel = $user->request('DELETE', '/api/bookings/1');

        self::assertSame([403, 403], [$create->status, $cancel->status]);
        self::assertSame(1, $this->rowCount('bookings WHERE ' . self::ACTIVE));
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('invalidData')]
    public function testInvalidDataIsRejected(string $field, array $changes): void
    {
        $user = $this->loggedInAs(Role::User);

        $response = $user->request('POST', '/api/bookings', self::booking(changes: $changes));

        self::assertSame(422, $response->status, $response->body);
        self::assertSame('validation_failed', $response->string('error', 'code'));
        self::assertNotSame('', $response->string('error', 'details', $field));
        self::assertSame(0, $this->rowCount('bookings'));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function invalidData(): iterable
    {
        yield 'owner set by the client' => ['user_id', ['user_id' => 99]];
        yield 'status set by the client' => ['status', ['status' => 'completed']];
        yield 'time without a zone' => ['starts_at', ['starts_at' => self::day() . 'T10:00:00']];
        yield 'too short' => ['ends_at', ['ends_at' => self::day() . 'T10:14:00Z']];
        yield 'too long' => ['ends_at', ['ends_at' => self::day() . 'T14:01:00Z']];
        yield 'in the past' => [
            'starts_at',
            ['starts_at' => '2000-01-01T10:00:00Z', 'ends_at' => '2000-01-01T11:00:00Z'],
        ];
        yield 'beyond the horizon' => [
            'starts_at',
            [
                'starts_at' => self::dayFromToday(92) . 'T10:00:00Z',
                'ends_at' => self::dayFromToday(92) . 'T11:00:00Z',
            ],
        ];
        // In UTC this is the year 10000, which could not be read back from the database.
        yield 'year after 9999 in UTC' => [
            'starts_at',
            ['starts_at' => '9999-12-31T23:00:00-05:00', 'ends_at' => '9999-12-31T23:30:00-05:00'],
        ];
        yield 'blank title' => ['title', ['title' => ' ']];
        yield 'title too long' => ['title', ['title' => str_repeat('a', 201)]];
        yield 'room ID as text' => ['room_id', ['room_id' => '1']];
        yield 'attendees not a list' => ['attendees', ['attendees' => ['a' => 'a@example.com']]];
        yield 'invalid attendee' => ['attendees', ['attendees' => ['nobody']]];
        yield 'repeated attendee' => ['attendees', ['attendees' => ['a@example.com', 'A@example.com']]];
    }

    public function testABookingNearTheEndOfTheHorizonIsAccepted(): void
    {
        $day = self::dayFromToday(89);

        $response = $this->loggedInAs(Role::User)->request('POST', '/api/bookings', self::booking(changes: [
            'starts_at' => $day . 'T10:00:00Z',
            'ends_at' => $day . 'T11:00:00Z',
        ]));

        self::assertSame(201, $response->status, $response->body . $this->serverLog());
    }

    public function testTheOwnerCannotBeListedAsAnAttendee(): void
    {
        $email = $this->createUser(Role::User);

        $response = $this->loginClient($email)
            ->request('POST', '/api/bookings', self::booking(changes: ['attendees' => [strtoupper($email)]]));

        self::assertSame(422, $response->status);
    }

    public function testAMissingOrDisabledRoomCannotBeBooked(): void
    {
        $user = $this->loggedInAs(Role::User);
        $missing = $user->request('POST', '/api/bookings', self::booking(changes: ['room_id' => 999]));
        $this->pdo->exec('UPDATE rooms SET is_active = FALSE');
        $disabled = $user->request('POST', '/api/bookings', self::booking());

        self::assertSame([404, 409], [$missing->status, $disabled->status]);
        self::assertSame('room_disabled', $disabled->string('error', 'code'));
    }

    public function testTheListPaginatesBookingsAndNotAttendees(): void
    {
        $user = $this->loggedInAs(Role::User);
        $guests = ['a@example.com', 'b@example.com', 'c@example.com'];

        foreach (['10', '11', '12'] as $hour) {
            $user->request(
                'POST',
                '/api/bookings',
                self::booking("$hour:00", "$hour:30", ['attendees' => $guests]),
            );
        }

        $user->request('DELETE', '/api/bookings/2');

        $page = $user->request('GET', '/api/bookings?per_page=2')->json();
        $cancelled = $user->request('GET', '/api/bookings?status=cancelled')->json();
        $active = $user->request('GET', '/api/bookings?status=active')->json();
        $completed = $user->request('GET', '/api/bookings?status=completed')->json();
        self::assertSame(['page' => 1, 'per_page' => 20, 'total' => 2], $active['meta']);
        self::assertSame(['page' => 1, 'per_page' => 20, 'total' => 0], $completed['meta']);
        $data = $page['data'];
        self::assertIsArray($data);

        self::assertSame(['page' => 1, 'per_page' => 2, 'total' => 3], $page['meta']);
        self::assertSame([3, 2], array_column($data, 'id'));
        self::assertSame([$guests, $guests], array_column($data, 'attendees'));
        self::assertSame(['page' => 1, 'per_page' => 20, 'total' => 1], $cancelled['meta']);
        self::assertSame(422, $user->request('GET', '/api/bookings?status=unknown')->status);
    }
}
