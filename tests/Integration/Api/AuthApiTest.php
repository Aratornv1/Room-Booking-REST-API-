<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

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
        self::assertSame('no-store', $response->header('Cache-Control'));
    }

    public function testTheTokenStaysTheSameWithinASession(): void
    {
        $client = $this->client();

        self::assertSame($client->fetchCsrfToken(), $client->fetchCsrfToken());
    }

    public function testRegistrationCreatesAUserWithoutLoggingIn(): void
    {
        $client = $this->client();
        $client->fetchCsrfToken();

        $response = $client->request('POST', '/api/register', [
            'name' => ' Alice ',
            'email' => 'Alice@Example.com',
            'password' => self::PASSWORD,
        ]);

        self::assertSame(201, $response->status, $response->body);
        self::assertSame('Alice', $response->string('data', 'name'));
        self::assertSame('alice@example.com', $response->string('data', 'email'));
        self::assertSame('user', $response->string('data', 'role'));
        self::assertStringNotContainsString('password', $response->body);
        self::assertSame(401, $client->request('POST', '/api/logout')->status);

        $statement = $this->pdo->query('SELECT password_hash FROM users');
        self::assertNotFalse($statement);
        self::assertTrue(password_verify(self::PASSWORD, (string) $statement->fetchColumn()));
    }

    #[DataProvider('protectedFields')]
    public function testAClientCannotSetProtectedFields(string $field): void
    {
        $client = $this->client();
        $client->fetchCsrfToken();

        $response = $client->request('POST', '/api/register', [
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => self::PASSWORD,
            $field => 'admin',
        ]);

        self::assertSame(422, $response->status);
        self::assertSame('This field is not allowed.', $response->string('error', 'details', $field));
        self::assertSame(0, $this->rowCount('users'));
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
        $client = $this->client();
        $client->fetchCsrfToken();

        $response = $client->request('POST', '/api/register', [
            'name' => 'Other',
            'email' => 'ALICE@example.com',
            'password' => self::PASSWORD,
        ]);

        self::assertSame(409, $response->status);
        self::assertSame('email_taken', $response->string('error', 'code'));
    }

    #[DataProvider('changingRoutes')]
    public function testChangingRoutesNeedACsrfToken(string $path): void
    {
        $this->register('alice@example.com');
        $client = $this->client();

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

    /**
     * @return iterable<string, array{string}>
     */
    public static function changingRoutes(): iterable
    {
        yield 'register' => ['/api/register'];
        yield 'login' => ['/api/login'];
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
        $guestId = $client->sessionId;

        $response = $this->login($client, 'ALICE@example.com', self::PASSWORD);

        self::assertSame(200, $response->status, $response->body);
        self::assertNotSame($guestId, $client->sessionId);
        self::assertNotSame($guestToken, $response->string('data', 'csrf_token'));

        // The new token is not used yet, so the old one is rejected.
        self::assertSame(403, $client->request('POST', '/api/logout')->status);

        $oldSession = $this->client();
        $oldSession->sessionId = $guestId;
        self::assertSame(401, $oldSession->request('POST', '/api/logout')->status);
    }

    public function testLogoutEndsTheSession(): void
    {
        $client = $this->loggedInClient();
        $sessionId = $client->sessionId;

        self::assertSame(204, $client->request('POST', '/api/logout')->status);
        self::assertNull($client->sessionId);

        $client->sessionId = $sessionId;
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
        $client->sessionId = $chosen;
        $client->fetchCsrfToken();

        self::assertNotSame($chosen, $client->sessionId);
    }

    public function testAnIdleSessionExpires(): void
    {
        $client = $this->loggedInClient();
        $file = self::$directory . '/sessions/sess_' . $client->sessionId;
        $data = (string) file_get_contents($file);
        $old = (string) (time() - 1801);
        file_put_contents($file, preg_replace('/(last_seen_at\|i:)\d+/', '${1}' . $old, $data));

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
        self::assertStringNotContainsString((string) $client->sessionId, $log);
    }

    private function register(string $email): void
    {
        $client = $this->client();
        $client->fetchCsrfToken();
        $response = $client->request('POST', '/api/register', [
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

    private function loggedInClient(): ApiClient
    {
        $this->register('alice@example.com');
        $client = $this->client();
        $client->fetchCsrfToken();
        $client->csrfToken = $this->login($client, 'alice@example.com', self::PASSWORD)->string('data', 'csrf_token');

        return $client;
    }
}
