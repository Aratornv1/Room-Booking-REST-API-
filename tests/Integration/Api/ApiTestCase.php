<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

use Roombook\Domain\User\Role;
use Roombook\Tests\Integration\DatabaseTestCase;
use RuntimeException;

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

        foreach (glob(self::$directory . '/sessions/*') ?: [] as $file) {
            unlink($file);
        }

        @rmdir(self::$directory . '/sessions');
        @unlink(self::$directory . '/server.log');
        @unlink(self::$directory . '/payments.jsonl');
        @unlink(self::$directory . '/log/app.log');
        @rmdir(self::$directory . '/log');
        @rmdir(self::$directory);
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
        $moved->sessionId = $client->sessionId;
        $moved->csrfToken = $client->csrfToken;

        return $moved;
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

    private static function startServers(): void
    {
        self::$directory = sys_get_temp_dir() . '/roombook-test-' . bin2hex(random_bytes(6));
        mkdir(self::$directory, 0700);

        for ($number = 0; $number < self::SERVER_COUNT; $number++) {
            self::startServer($number === self::PROXY_SERVER ? '127.0.0.1' : '');
        }
    }

    private static function startServer(string $trustedProxies): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            throw new RuntimeException('Cannot find a free port.');
        }

        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $root = (string) realpath(self::ROOT);
        $log = ['file', self::$directory . '/server.log', 'a'];
        // Real variables take precedence over .env, so the server uses the test database.
        $environment = array_merge(self::testEnv(), [
            'SESSION_PATH' => self::$directory . '/sessions',
            'LOG_PATH' => self::$directory . '/log/app.log',
            'TRUSTED_PROXIES' => $trustedProxies,
            'PAYMENT_LEDGER_PATH' => self::$directory . '/payments.jsonl',
        ]);
        unset($environment['PHP_CLI_SERVER_WORKERS']);

        $server = proc_open(
            [PHP_BINARY, '-S', $address, $root . '/public/index.php'],
            [1 => $log, 2 => $log],
            $pipes,
            $root,
            $environment,
        );

        if ($server === false) {
            throw new RuntimeException('Cannot start the test server.');
        }

        self::$servers[] = $server;
        self::$baseUrls[] = 'http://' . $address;

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @stream_socket_client('tcp://' . $address);

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(50_000);
        }

        throw new RuntimeException('The test server did not start.');
    }
}
