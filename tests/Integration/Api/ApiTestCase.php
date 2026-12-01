<?php

declare(strict_types=1);

namespace Tests\Integration\Api;

use App\Domain\User\Role;
use FilesystemIterator;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Tests\Integration\DatabaseTestCase;

/**
 * Runs the application on real PHP servers that use the test database.
 *
 * Each server is a separate process that handles one request at a time. Simultaneous requests
 * must go to different servers. PHP_CLI_SERVER_WORKERS is not enough, because one worker can
 * accept two connections and then handle them one after another.
 */
abstract class ApiTestCase extends DatabaseTestCase
{
    protected const int SERVER_COUNT = 4;

    /** Only this server trusts the local address as a proxy. */
    protected const int PROXY_SERVER = 3;

    /** @var list<resource> */
    private static array $servers = [];

    /** @var list<string> */
    private static array $baseUrls = [];

    /** The address of a server that takes the place of Sentry. */
    private static string $sentryDsn = '';

    protected static string $directory = '';

    public static function tearDownAfterClass(): void
    {
        if (self::$servers === []) {
            return;
        }

        foreach (self::$servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }

        self::$servers = [];
        self::$baseUrls = [];
        self::removeTemporaryDirectory();
    }

    protected function setUp(): void
    {
        // Skips the test if there is no test database, so no server starts without one.
        parent::setUp();

        if (self::$servers === []) {
            self::startServers();
        }
    }

    protected function client(int $server = 0): ApiClient
    {
        return new ApiClient(self::$baseUrls[$server % self::SERVER_COUNT]);
    }

    /**
     * Returns the same session, with its requests sent to another server.
     */
    protected function onServer(ApiClient $client, int $server): ApiClient
    {
        $moved = $this->client($server);
        $moved->sessionCookie = $client->sessionCookie;
        $moved->csrfToken = $client->csrfToken;

        return $moved;
    }

    /**
     * Returns the session ID that the encrypted cookie of the client holds.
     */
    protected function sessionIdOf(ApiClient $client): string
    {
        self::assertNotNull($client->sessionCookie);
        $value = $this->app->make(Encrypter::class)->decrypt(rawurldecode($client->sessionCookie), false);
        self::assertIsString($value);

        // The value starts with a hash of the cookie name and a "|".
        return CookieValuePrefix::remove($value);
    }

    /**
     * Creates a user in the database and logs in through the API.
     */
    protected function loggedInAs(Role $role): ApiClient
    {
        return $this->loginClient($this->createUser($role));
    }

    /**
     * @return string The email of the new user
     */
    protected function createUser(Role $role): string
    {
        $email = $role->value . '-' . bin2hex(random_bytes(4)) . '@example.com';
        $this->pdo
            ->prepare(
                'INSERT INTO users (name, email, password_hash, role)
                 VALUES (:name, :email, :password_hash, :role)',
            )
            ->execute([
                'name' => 'Test',
                'email' => $email,
                'password_hash' => password_hash('test password', PASSWORD_BCRYPT, ['cost' => 4]),
                'role' => $role->value,
            ]);

        return $email;
    }

    /**
     * Starts a new session for a user made by createUser().
     */
    protected function loginClient(string $email): ApiClient
    {
        $client = $this->client();
        $client->fetchCsrfToken();
        $response = $client->request('POST', '/api/login', ['email' => $email, 'password' => 'test password']);
        $client->csrfToken = $response->string('data', 'csrf_token');

        return $client;
    }

    /**
     * Returns the output of the servers and the application log.
     */
    protected function serverLog(): string
    {
        $log = (string) file_get_contents(self::$directory . '/server.log');
        $applicationLog = self::$directory . '/log/app.log';

        return $log . (is_file($applicationLog) ? (string) file_get_contents($applicationLog) : '');
    }

    protected function clearSentryEvents(): void
    {
        @unlink(self::$directory . '/sentry.log');
    }

    /**
     * Returns everything that reached the stand-in for Sentry, exactly as it was sent.
     */
    protected function sentryTraffic(): string
    {
        $path = self::$directory . '/sentry.log';

        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    /**
     * @return list<array<mixed>> The events that were sent
     */
    protected function sentryEvents(): array
    {
        $events = [];

        foreach (explode("\n", $this->sentryTraffic()) as $line) {
            $item = json_decode($line, true);

            // An envelope also has headers. Only an event has a platform and a time.
            if (is_array($item) && isset($item['platform'], $item['timestamp'])) {
                $events[] = $item;
            }
        }

        return $events;
    }

    protected function clearPaymentRecords(): void
    {
        @unlink(self::$directory . '/payments.jsonl');
    }

    protected function rawPaymentRecords(): string
    {
        $path = self::$directory . '/payments.jsonl';

        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    /**
     * Returns what the simulated payment provider did.
     *
     * @return list<array{mixed, mixed, mixed}> The operation, result and amount of each record
     */
    protected function payments(): array
    {
        $payments = [];

        foreach (array_filter(explode("\n", $this->rawPaymentRecords())) as $line) {
            $record = json_decode($line, true, 4, JSON_THROW_ON_ERROR);
            self::assertIsArray($record);
            $payments[] = [$record['operation'], $record['result'], $record['amount_cents'] ?? null];
        }

        return $payments;
    }

    /**
     * The files of the application that the servers and the commands of a test share.
     *
     * @return array<string, string>
     */
    protected static function applicationPaths(): array
    {
        return [
            'SESSION_FILES' => self::$directory . '/sessions',
            'CACHE_PATH' => self::$directory . '/cache',
            'LOG_PATH' => self::$directory . '/log/app.log',
            'ERROR_LOG_PATH' => self::$directory . '/log/error.log',
            'PAYMENT_LEDGER_PATH' => self::$directory . '/payments.jsonl',
            'SENTRY_LARAVEL_DSN' => self::$sentryDsn,
        ];
    }

    /**
     * Removes only the directory that startServers() created in the temporary directory.
     */
    private static function removeTemporaryDirectory(): void
    {
        if (!str_starts_with(self::$directory, sys_get_temp_dir() . '/roombook-test-')) {
            return;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::$directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo) {
                $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
        }

        @rmdir(self::$directory);
    }

    private static function startServers(): void
    {
        self::$directory = sys_get_temp_dir() . '/roombook-test-' . bin2hex(random_bytes(6));
        mkdir(self::$directory, 0700);
        mkdir(self::$directory . '/sessions', 0700);

        $collector = self::startPhpServer(
            [(string) realpath(__DIR__ . '/sentry-collector.php')],
            ['SENTRY_COLLECTOR_FILE' => self::$directory . '/sentry.log'] + self::testEnv(),
        );
        self::$sentryDsn = 'http://public@' . substr($collector, strlen('http://')) . '/1';

        for ($number = 0; $number < self::SERVER_COUNT; $number++) {
            self::$baseUrls[] = self::startServer($number === self::PROXY_SERVER ? '127.0.0.1' : '');
        }
    }

    private static function startServer(string $trustedProxies): string
    {
        $root = (string) realpath(self::ROOT);
        // Real variables take precedence over .env, so the server uses the test database.
        $environment = array_merge(
            self::testEnv(),
            self::applicationPaths(),
            ['TRUSTED_PROXIES' => $trustedProxies],
        );

        return self::startPhpServer(['-t', $root . '/public', $root . '/public/index.php'], $environment);
    }

    /**
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     *
     * @return string The base URL of the server
     */
    private static function startPhpServer(array $arguments, array $environment): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            throw new RuntimeException('Cannot find a free port.');
        }

        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $log = ['file', self::$directory . '/server.log', 'a'];
        unset($environment['PHP_CLI_SERVER_WORKERS']);

        $server = proc_open(
            [PHP_BINARY, '-S', $address, ...$arguments],
            [1 => $log, 2 => $log],
            $pipes,
            (string) realpath(self::ROOT),
            $environment,
        );

        if ($server === false) {
            throw new RuntimeException('Cannot start the test server.');
        }

        self::$servers[] = $server;

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @stream_socket_client('tcp://' . $address);

            if ($connection !== false) {
                fclose($connection);

                return 'http://' . $address;
            }

            usleep(50_000);
        }

        throw new RuntimeException('The test server did not start.');
    }
}
