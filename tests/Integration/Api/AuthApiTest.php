<?php

declare(strict_types=1);

namespace Tests\Integration\Api;

use App\Domain\User\Role;
use CurlHandle;
use PHPUnit\Framework\Attributes\DataProvider;

final class AuthApiTest extends ApiTestCase
{
    private const string PASSWORD = 'correct horse battery';

    public function testTheSessionCookieHasSafeAttributes(): void
    {
        $response = $this->client()->request('GET', '/api/csrf-token');

        self::assertSame(200, $response->status);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $response->string('data', 'csrf_token'));
        $cookie = strtolower((string) $response->header('Set-Cookie'));
        self::assertStringContainsString('httponly', $cookie);
        self::assertStringContainsString('secure', $cookie);
        self::assertStringContainsString('samesite=lax', $cookie);
        self::assertStringContainsString('path=/', $cookie);
        self::assertSame('no-store, private', $response->header('Cache-Control'));
    }

    /**
     * The test client of Laravel removes such a slash, so this needs a real server.
     */
    public function testASlashAtTheEndIsAnUnknownRoute(): void
    {
        $response = $this->client()->request('GET', '/api/csrf-token/');

        self::assertSame([404, 'route_not_found'], [$response->status, $response->string('error', 'code')]);
        self::assertNull($response->header('Set-Cookie'));
    }

    public function testOnlyTheTokenEndpointCreatesSessionFiles(): void
    {
        $files = static fn (): int => count(glob(self::$directory . '/sessions/*') ?: []);
        $before = $files();
        $unknown = ['Cookie' => 'roombook_session=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'];

        $this->client()->request('POST', '/api/login', '{}', $unknown);
        $this->client()->request('POST', '/api/logout');
        $this->client()->request('GET', '/api/rooms', headers: $unknown);
        $this->client()->request('GET', '/schedule', headers: $unknown);

        self::assertSame($before, $files());

        $this->client()->fetchCsrfToken();

        self::assertSame($before + 1, $files());
    }

    public function testTheTokenStaysTheSameWithinASession(): void
    {
        $client = $this->client();

        self::assertSame($client->fetchCsrfToken(), $client->fetchCsrfToken());
    }

    public function testAnAdminCreatesAUserAndStaysLoggedIn(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        $adminSessionId = $this->sessionIdOf($admin);

        $response = $admin->request('POST', '/api/register', [
            'name' => ' Alice ',
            'email' => 'Alice@Example.com',
            'password' => self::PASSWORD,
        ]);

        self::assertSame(201, $response->status, $response->body);
        self::assertSame('Alice', $response->string('data', 'name'));
        self::assertSame('alice@example.com', $response->string('data', 'email'));
        self::assertSame('user', $response->string('data', 'role'));
        self::assertStringNotContainsString('password', $response->body);
        // The admin does not become the new user.
        self::assertSame($adminSessionId, $this->sessionIdOf($admin));
        self::assertSame(200, $admin->request('GET', '/api/stats/rooms?from=2030-01-01T00:00:00Z'
            . '&to=2030-02-01T00:00:00Z')->status);

        $statement = $this->pdo->query("SELECT password_hash FROM users WHERE email = 'alice@example.com'");
        self::assertNotFalse($statement);
        self::assertTrue(password_verify(self::PASSWORD, (string) $statement->fetchColumn()));
    }

    public function testOnlyAnAdminCanCreateAccounts(): void
    {
        $body = ['name' => 'Mallory', 'email' => 'mallory@example.com', 'password' => self::PASSWORD];
        $guest = $this->client();
        $guest->fetchCsrfToken();
        $user = $this->loggedInAs(Role::User);

        $byGuest = $guest->request('POST', '/api/register', $body);
        $byUser = $user->request('POST', '/api/register', $body);

        self::assertSame([401, 'unauthenticated'], [$byGuest->status, $byGuest->string('error', 'code')]);
        self::assertSame([403, 'forbidden'], [$byUser->status, $byUser->string('error', 'code')]);
        // Only the account of the user who tried exists.
        self::assertSame(1, $this->rowCount('users'));
    }

    public function testRegistrationNeedsACsrfToken(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        $admin->csrfToken = null;

        $response = $admin->request('POST', '/api/register', []);

        self::assertSame([403, 'csrf_token_invalid'], [$response->status, $response->string('error', 'code')]);
    }

    #[DataProvider('protectedFields')]
    public function testAClientCannotSetProtectedFields(string $field): void
    {
        $response = $this->loggedInAs(Role::Admin)->request('POST', '/api/register', [
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => self::PASSWORD,
            $field => 'admin',
        ]);

        self::assertSame(422, $response->status);
        self::assertSame('This field is not allowed.', $response->string('error', 'details', $field));
        // Only the account of the admin exists.
        self::assertSame(1, $this->rowCount('users'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function protectedFields(): iterable
    {
        yield 'role' => ['role'];
        yield 'ID' => ['id'];
        yield 'password hash' => ['password_hash'];
    }

    public function testATakenEmailIsAConflict(): void
    {
        $this->register('alice@example.com');

        $response = $this->loggedInAs(Role::Admin)->request('POST', '/api/register', [
            'name' => 'Other',
            'email' => 'ALICE@example.com',
            'password' => self::PASSWORD,
        ]);

        self::assertSame(409, $response->status);
        self::assertSame('email_taken', $response->string('error', 'code'));
    }

    public function testLoginNeedsACsrfToken(): void
    {
        $this->register('alice@example.com');
        $client = $this->client();
        $path = '/api/login';

        // Without a session.
        $response = $client->request('POST', $path, []);
        self::assertSame(403, $response->status);
        self::assertSame('csrf_token_invalid', $response->string('error', 'code'));
        self::assertNull($response->header('Set-Cookie'));

        // With a session but without the token, and with a wrong token.
        $client->fetchCsrfToken();
        $client->csrfToken = null;
        $withoutToken = $client->request('POST', $path, []);
        $client->csrfToken = str_repeat('0', 64);
        $wrongToken = $client->request('POST', $path, []);

        self::assertSame([403, 403], [$withoutToken->status, $wrongToken->status]);
    }

    public function testLogoutNeedsACsrfToken(): void
    {
        $client = $this->loggedInClient();
        $client->csrfToken = null;

        self::assertSame(403, $client->request('POST', '/api/logout')->status);
    }

    public function testTheTokenOfAnotherSessionIsRejected(): void
    {
        $client = $this->loggedInClient();
        $client->csrfToken = $this->client()->fetchCsrfToken();

        self::assertSame(403, $client->request('POST', '/api/logout')->status);
    }

    public function testBodyErrorsHaveTheirOwnStatusCodes(): void
    {
        $client = $this->client();
        $client->fetchCsrfToken();

        $invalid = $client->request('POST', '/api/login', '{"email":');
        $wrongType = $client->request('POST', '/api/login', '{}', ['Content-Type' => 'text/plain']);

        self::assertSame([400, 'invalid_json'], [$invalid->status, $invalid->string('error', 'code')]);
        self::assertSame(415, $wrongType->status);
        self::assertSame(422, $client->request('POST', '/api/login', '{}')->status);
    }

    public function testLoginChangesTheSessionIdAndTheToken(): void
    {
        $this->register('alice@example.com');
        $client = $this->client();
        $guestToken = $client->fetchCsrfToken();
        $guestCookie = $client->sessionCookie;
        $guestId = $this->sessionIdOf($client);

        $response = $this->login($client, 'ALICE@example.com', self::PASSWORD);

        self::assertSame(200, $response->status, $response->body);
        self::assertNotSame($guestId, $this->sessionIdOf($client));
        self::assertNotSame($guestToken, $response->string('data', 'csrf_token'));

        // The new token is not used yet, so the old one is rejected.
        self::assertSame(403, $client->request('POST', '/api/logout')->status);

        $oldSession = $this->client();
        $oldSession->sessionCookie = $guestCookie;
        self::assertSame(401, $oldSession->request('POST', '/api/logout')->status);
    }

    public function testLogoutEndsTheSession(): void
    {
        $client = $this->loggedInClient();
        $cookie = $client->sessionCookie;

        self::assertSame(204, $client->request('POST', '/api/logout')->status);
        self::assertNull($client->sessionCookie);

        $client->sessionCookie = $cookie;
        self::assertSame(401, $client->request('POST', '/api/logout')->status);
    }

    public function testAuthenticationIsCheckedBeforeTheToken(): void
    {
        $response = $this->client()->request('POST', '/api/logout');

        self::assertSame(401, $response->status);
        self::assertSame('unauthenticated', $response->string('error', 'code'));
        self::assertNull($response->header('Set-Cookie'));
    }

    #[DataProvider('invalidCookies')]
    public function testAnInvalidCookieIsNotAServerError(string $cookie): void
    {
        $headers = ['Cookie' => $cookie];

        self::assertSame(401, $this->client()->request('POST', '/api/logout', headers: $headers)->status);

        $response = $this->client()->request('GET', '/api/csrf-token', headers: $headers);
        self::assertSame(200, $response->status, $response->body . $this->serverLog());
        self::assertNotNull($response->header('Set-Cookie'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCookies(): iterable
    {
        yield 'illegal characters' => ['roombook_session=../../etc/passwd!!!!!!!!!!!!!!'];
        yield 'too long' => ['roombook_session=' . str_repeat('a', 300)];
        yield 'array' => ['roombook_session[]=abc'];
        yield 'unknown ID' => ['roombook_session=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'];
    }

    public function testAnIdChosenByTheClientIsNotAccepted(): void
    {
        $chosen = str_repeat('b', 32);
        $client = $this->client();
        $client->sessionCookie = $chosen;
        $client->fetchCsrfToken();

        self::assertNotSame($chosen, $this->sessionIdOf($client));
    }

    public function testAnIdleSessionExpires(): void
    {
        $client = $this->loggedInClient();
        $file = self::$directory . '/sessions/' . $this->sessionIdOf($client);
        $data = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertArrayHasKey('last_seen_at', $data);
        $data['last_seen_at'] = time() - 1801;
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));

        self::assertSame(401, $client->request('POST', '/api/logout')->status);
    }

    public function testADeletedUserLosesAccess(): void
    {
        $client = $this->loggedInClient();
        $this->pdo->exec('DELETE FROM users');

        self::assertSame(401, $client->request('POST', '/api/logout')->status);
    }

    public function testAWrongPasswordAndAnUnknownEmailGiveTheSameResponse(): void
    {
        $this->register('alice@example.com');
        $client = $this->client();
        $client->fetchCsrfToken();

        $wrongPassword = $this->login($client, 'alice@example.com', 'wrong password');
        $unknownEmail = $this->login($client, 'nobody@example.com', self::PASSWORD);

        self::assertSame(401, $wrongPassword->status);
        self::assertSame(401, $unknownEmail->status);
        self::assertSame($wrongPassword->body, $unknownEmail->body);
    }

    public function testTooManyAttemptsAreBlockedEvenWithTheRightPassword(): void
    {
        $this->register('alice@example.com');
        $client = $this->client();
        $client->fetchCsrfToken();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            self::assertSame(401, $this->login($client, 'alice@example.com', 'wrong password')->status);
        }

        $response = $this->login($client, 'alice@example.com', self::PASSWORD);

        self::assertSame(429, $response->status);
        self::assertSame('too_many_login_attempts', $response->string('error', 'code'));
        $retryAfter = (int) $response->header('Retry-After');
        self::assertGreaterThan(0, $retryAfter);
        self::assertLessThanOrEqual(900, $retryAfter);
    }

    public function testAClientCannotPassTheLimitWithAForwardedAddress(): void
    {
        $client = $this->client();
        $client->fetchCsrfToken();
        $statuses = [];

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $statuses[] = $this->loginThroughHeader($client, '198.51.100.' . $attempt)->status;
        }

        self::assertSame([401, 401, 401, 401, 401, 429], $statuses);
    }

    public function testClientsBehindATrustedProxyHaveTheirOwnLimits(): void
    {
        $client = $this->client(self::PROXY_SERVER);
        $client->fetchCsrfToken();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            self::assertSame(401, $this->loginThroughHeader($client, '198.51.100.1')->status);
        }

        self::assertSame(429, $this->loginThroughHeader($client, '198.51.100.1')->status);
        self::assertSame(401, $this->loginThroughHeader($client, '198.51.100.2')->status);
    }

    public function testParallelAttemptsCannotPassTheLimit(): void
    {
        $multi = curl_multi_init();
        /** @var list<CurlHandle> $handles */
        $handles = [];

        for ($number = 0; $number < 12; $number++) {
            // Separate sessions, because requests of one session run one after another.
            $client = $this->client($number);
            $client->fetchCsrfToken();
            $headers = [];
            $handle = $client->handle(
                'POST',
                '/api/login',
                ['email' => 'alice@example.com', 'password' => 'wrong password'],
                [],
                $headers,
            );
            curl_multi_add_handle($multi, $handle);
            $handles[] = $handle;
            unset($headers);
        }

        do {
            $status = curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.1);
        } while ($status === CURLM_OK && $running > 0);

        $statuses = array_map(
            static fn (CurlHandle $handle): int => curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            $handles,
        );
        sort($statuses);

        self::assertSame([...array_fill(0, 5, 401), ...array_fill(0, 7, 429)], $statuses);
    }

    public function testSecretsAreNotLogged(): void
    {
        $client = $this->client();
        $token = $client->fetchCsrfToken();
        $this->pdo->exec('DROP TABLE login_throttles');

        $response = $this->login($client, 'alice@example.com', 'secret-password-value');

        self::assertSame(500, $response->status);
        self::assertStringNotContainsString('login_throttles', $response->body);
        $log = $this->serverLog();
        // Both the error and the access entry have the request ID.
        self::assertSame(2, substr_count($log, (string) $response->header('X-Request-ID')), $log);
        self::assertStringNotContainsString('secret-password-value', $log);
        self::assertStringNotContainsString($token, $log);
        self::assertStringNotContainsString((string) $client->sessionCookie, $log);
        self::assertStringNotContainsString($this->sessionIdOf($client), $log);
    }

    public function testAFailedQueryIsLoggedWithoutItsValues(): void
    {
        $admin = $this->loggedInAs(Role::Admin);
        // The insert of the user fails. PostgreSQL puts the whole new row into the error details.
        $this->pdo->exec("ALTER TABLE users ADD CONSTRAINT users_test_check CHECK (name <> 'Private Name')");

        $response = $admin->request('POST', '/api/register', [
            'name' => 'Private Name',
            'email' => 'private@example.com',
            'password' => self::PASSWORD,
        ]);

        self::assertSame(500, $response->status, $response->body);
        $log = $this->serverLog();
        self::assertStringContainsString('Unhandled exception', $log);
        // The insert itself failed.
        self::assertStringContainsString('users_test_check', $log);
        // The query and the error details had the email and the password hash.
        self::assertStringNotContainsString('private@example.com', $log);
        self::assertStringNotContainsString('Private Name', $log);
        self::assertStringNotContainsString('$2y$', $log);
    }

    private function register(string $email): void
    {
        $response = $this->loggedInAs(Role::Admin)->request('POST', '/api/register', [
            'name' => 'Alice',
            'email' => $email,
            'password' => self::PASSWORD,
        ]);

        self::assertSame(201, $response->status, $response->body . $this->serverLog());
    }

    private function login(ApiClient $client, string $email, string $password): ApiResponse
    {
        return $client->request('POST', '/api/login', ['email' => $email, 'password' => $password]);
    }

    private function loginThroughHeader(ApiClient $client, string $forwardedFor): ApiResponse
    {
        return $client->request(
            'POST',
            '/api/login',
            ['email' => 'alice@example.com', 'password' => 'wrong password'],
            ['X-Forwarded-For' => $forwardedFor],
        );
    }

    private function loggedInClient(): ApiClient
    {
        $this->register('alice@example.com');
        $client = $this->client();
        $client->fetchCsrfToken();
        $client->csrfToken = $this->login($client, 'alice@example.com', self::PASSWORD)->string('data', 'csrf_token');

        return $client;
    }
}
