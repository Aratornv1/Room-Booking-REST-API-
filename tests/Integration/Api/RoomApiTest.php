<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use Roombook\Domain\User\Role;

final class RoomApiTest extends ApiTestCase
{
    public function testAdminCreatesARoom(): void
    {
        $response = $this->loggedInAs(Role::Admin)
            ->request('POST', '/api/rooms', ['name' => ' Blue ', 'capacity' => 8]);

        self::assertSame(201, $response->status, $response->body);
        self::assertSame(
            ['id' => 1, 'name' => 'Blue', 'capacity' => 8, 'is_active' => true, 'price_per_hour_cents' => 0],
            $response->json()['data'],
        );
        self::assertSame('/api/rooms/1', $response->header('Location'));
    }

    public function testAUserCannotCreateOrChangeRooms(): void
    {
        $this->createRoom('Blue', 8);
        $user = $this->loggedInAs(Role::User);

        $create = $user->request('POST', '/api/rooms', ['name' => 'Red', 'capacity' => 4]);
        $update = $user->request('PATCH', '/api/rooms/1', ['is_active' => false]);
        // The role is checked before the room is looked up and before the body is read.
        $missing = $user->request('PATCH', '/api/rooms/999', '{broken');

        self::assertSame([403, 403, 403], [$create->status, $update->status, $missing->status]);
        self::assertSame('forbidden', $create->string('error', 'code'));
        self::assertSame(1, $this->rowCount('rooms WHERE is_active'));
        self::assertSame(1, $this->rowCount('rooms'));
    }

    public function testAGuestGetsUnauthorized(): void
    {
        $guest = $this->client();

        self::assertSame(401, $guest->request('GET', '/api/rooms')->status);
        self::assertSame(401, $guest->request('POST', '/api/rooms', [])->status);
        self::assertSame(401, $guest->request('PATCH', '/api/rooms/1', [])->status);
    }

    public function testChangesNeedACsrfToken(): void
    {
        $this->createRoom('Blue', 8);
        $admin = $this->loggedInAs(Role::Admin);
        $admin->csrfToken = null;

        $create = $admin->request('POST', '/api/rooms', ['name' => 'Red', 'capacity' => 4]);
        $update = $admin->request('PATCH', '/api/rooms/1', ['is_active' => false]);

        self::assertSame([403, 403], [$create->status, $update->status]);
        self::assertSame('csrf_token_invalid', $update->string('error', 'code'));
        self::assertSame(1, $this->rowCount('rooms WHERE is_active'));
    }

    public function testARoleChangeAppliesToTheNextRequest(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        $this->pdo->exec("UPDATE users SET role = 'user'");

        self::assertSame(403, $admin->request('POST', '/api/rooms', ['name' => 'A', 'capacity' => 1])->status);
    }

    public function testAdminUpdatesOnlyTheGivenValues(): void
    {
        $this->createRoom('Blue', 8);
        $admin = $this->loggedInAs(Role::Admin);

        $disabled = $admin->request('PATCH', '/api/rooms/1', ['is_active' => false]);
        $resized = $admin->request('PATCH', '/api/rooms/1', ['capacity' => 10]);
        $enabled = $admin->request('PATCH', '/api/rooms/1', ['is_active' => true, 'name' => 'Navy']);

        self::assertSame(
            ['id' => 1, 'name' => 'Blue', 'capacity' => 8, 'is_active' => false, 'price_per_hour_cents' => 0],
            $disabled->json()['data'],
        );
        self::assertSame(
            ['id' => 1, 'name' => 'Blue', 'capacity' => 10, 'is_active' => false, 'price_per_hour_cents' => 0],
            $resized->json()['data'],
        );
        self::assertSame(
            ['id' => 1, 'name' => 'Navy', 'capacity' => 10, 'is_active' => true, 'price_per_hour_cents' => 0],
            $enabled->json()['data'],
        );
    }

    public function testAdminSetsAndRemovesThePrice(): void
    {
        $admin = $this->loggedInAs(Role::Admin);

        $created = $admin->request(
            'POST',
            '/api/rooms',
            ['name' => 'Blue', 'capacity' => 8, 'price_per_hour_cents' => 1500],
        );
        $renamed = $admin->request('PATCH', '/api/rooms/1', ['name' => 'Navy']);
        $free = $admin->request('PATCH', '/api/rooms/1', ['price_per_hour_cents' => 0]);

        self::assertStringContainsString('"price_per_hour_cents":1500', $created->body);
        self::assertStringContainsString('"price_per_hour_cents":1500', $renamed->body);
        self::assertStringContainsString('"price_per_hour_cents":0', $free->body);
    }

    public function testAMissingRoomIsNotFound(): void
    {
        $response = $this->loggedInAs(Role::Admin)->request('PATCH', '/api/rooms/999', ['capacity' => 5]);

        self::assertSame(404, $response->status);
        self::assertSame('room_not_found', $response->string('error', 'code'));
    }

    public function testARoomNameIsUnique(): void
    {
        $this->createRoom('Blue', 8);
        $this->createRoom('Red', 4);
        $admin = $this->loggedInAs(Role::Admin);

        $create = $admin->request('POST', '/api/rooms', ['name' => 'Blue', 'capacity' => 2]);
        $rename = $admin->request('PATCH', '/api/rooms/2', ['name' => 'Blue']);

        self::assertSame([409, 409], [$create->status, $rename->status]);
        self::assertSame('room_name_taken', $rename->string('error', 'code'));
    }

    /**
     * @param non-empty-string $method
     */
    #[DataProvider('invalidRequests')]
    public function testInvalidRoomDataIsRejected(string $method, string $path, string $body): void
    {
        $this->createRoom('Blue', 8);

        $response = $this->loggedInAs(Role::Admin)->request($method, $path, $body);

        self::assertSame(422, $response->status, $response->body);
        self::assertSame('validation_failed', $response->string('error', 'code'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'capacity 0' => ['POST', '/api/rooms', '{"name":"A","capacity":0}'];
        yield 'capacity 501' => ['POST', '/api/rooms', '{"name":"A","capacity":501}'];
        yield 'capacity as text' => ['POST', '/api/rooms', '{"name":"A","capacity":"5"}'];
        yield 'capacity as a fraction' => ['POST', '/api/rooms', '{"name":"A","capacity":5.0}'];
        yield 'blank name' => ['POST', '/api/rooms', '{"name":" ","capacity":5}'];
        yield 'ID set by the client' => ['POST', '/api/rooms', '{"id":7,"name":"A","capacity":5}'];
        yield 'empty change' => ['PATCH', '/api/rooms/1', '{}'];
        yield 'null value' => ['PATCH', '/api/rooms/1', '{"capacity":null}'];
        yield 'flag as a number' => ['PATCH', '/api/rooms/1', '{"is_active":0}'];
        yield 'negative price' => ['PATCH', '/api/rooms/1', '{"price_per_hour_cents":-1}'];
        yield 'price over the maximum' => ['PATCH', '/api/rooms/1', '{"price_per_hour_cents":10000001}'];
        yield 'price as a fraction' => ['PATCH', '/api/rooms/1', '{"price_per_hour_cents":9.5}'];
        yield 'unknown field' => ['PATCH', '/api/rooms/1', '{"created_at":"2000-01-01"}'];
    }

    public function testCapacityBoundariesAreAccepted(): void
    {
        $admin = $this->loggedInAs(Role::Admin);

        $small = $admin->request('POST', '/api/rooms', ['name' => 'Small', 'capacity' => 1]);
        $large = $admin->request('POST', '/api/rooms', ['name' => 'Large', 'capacity' => 500]);

        self::assertSame([201, 201], [$small->status, $large->status]);
    }

    public function testUsersSeeOnlyActiveRoomsAndAdminsSeeAll(): void
    {
        $this->createRoom('Red', 4);
        $this->createRoom('Blue', 8);
        $this->createRoom('Closed', 8, false);

        self::assertSame(['Blue', 'Red'], $this->roomNames($this->loggedInAs(Role::User), ''));
        self::assertSame(['Blue', 'Closed', 'Red'], $this->roomNames($this->loggedInAs(Role::Admin), ''));
    }

    public function testFiltersByCapacityAndPaginates(): void
    {
        $this->createRoom('A', 2);
        $this->createRoom('B', 6);
        $this->createRoom('C', 8);
        $this->createRoom('D', 10);
        $user = $this->loggedInAs(Role::User);

        $response = $user->request('GET', '/api/rooms?min_capacity=6&page=2&per_page=2');

        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 3], $response->json()['meta']);
        self::assertSame(['D'], $this->roomNames($user, '?min_capacity=6&page=2&per_page=2'));
        self::assertSame([], $this->roomNames($user, '?page=3&per_page=2'));
        self::assertSame(['A', 'B', 'C', 'D'], $this->roomNames($user, '?per_page=100'));
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQueryParametersAreRejected(string $query): void
    {
        $response = $this->loggedInAs(Role::User)->request('GET', '/api/rooms?' . $query);

        self::assertSame(422, $response->status, $response->body);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'page 0' => ['page=0'];
        yield 'per_page over the limit' => ['per_page=101'];
        yield 'negative capacity' => ['min_capacity=-1'];
        yield 'text' => ['page=two'];
        yield 'array' => ['page[]=1'];
        yield 'huge number' => ['page=99999999999999999999'];
    }

    private function createRoom(string $name, int $capacity, bool $active = true): void
    {
        $this->pdo
            ->prepare('INSERT INTO rooms (name, capacity, is_active) VALUES (:name, :capacity, :active)')
            ->execute(['name' => $name, 'capacity' => $capacity, 'active' => $active ? 'true' : 'false']);
    }

    /**
     * @return list<mixed>
     */
    private function roomNames(ApiClient $client, string $query): array
    {
        $response = $client->request('GET', '/api/rooms' . $query);
        self::assertSame(200, $response->status, $response->body);
        $rooms = $response->json()['data'];
        self::assertIsArray($rooms);

        return array_column($rooms, 'name');
    }
}
