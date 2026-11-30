<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Api;

use Roombook\Domain\User\Role;
use Roombook\Tests\Integration\DatabaseTestCase;
use RuntimeException;

/**
 * Runs the application on a real PHP server that uses the test database.
 */
abstract class ApiTestCase extends DatabaseTestCase
{
    /** @var resource|null */
    private static $server = null;

    private static string $baseUrl = '';

    protected static string $directory = '';

    public static function tearDownAfterClass(): void
    {
        if (self::$server === null) {
            return;
        }

        $pid = proc_get_status(self::$server)['pid'];
        // The workers do not stop with the main process.
        $children = (string) @file_get_contents("/proc/$pid/task/$pid/children");

        foreach (preg_split('/\s+/', $children, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $child) {
            posix_kill((int) $child, 15);
        }

        proc_terminate(self::$server);
        proc_close(self::$server);
        self::$server = null;

        foreach (glob(self::$directory . '/sessions/*') ?: [] as $file) {
            unlink($file);
        }

        @rmdir(self::$directory . '/sessions');
        @unlink(self::$directory . '/server.log');
        @rmdir(self::$directory);
    }

    protected function setUp(): void
    {
        // Skips the test if there is no test database, so the server never starts without one.
        parent::setUp();

        if (self::$server === null) {
            self::startServer();
        }
    }

    protected function client(): ApiClient
    {
        return new ApiClient(self::$baseUrl);
    }

    /**
     * Creates a user in the database and logs in through the API.
     */
    protected function loggedInAs(Role $role): ApiClient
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

        $client = $this->client();
        $client->fetchCsrfToken();
        $response = $client->request('POST', '/api/login', ['email' => $email, 'password' => 'test password']);
        $client->csrfToken = $response->string('data', 'csrf_token');

        return $client;
    }

    protected function serverLog(): string
    {
        return (string) file_get_contents(self::$directory . '/server.log');
    }

    private static function startServer(): void
    {
        self::$directory = sys_get_temp_dir() . '/roombook-test-' . bin2hex(random_bytes(6));
        mkdir(self::$directory, 0700);

        $socket = stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            throw new RuntimeException('Cannot find a free port.');
        }

        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $root = (string) realpath(self::ROOT);
        $log = ['file', self::$directory . '/server.log', 'a'];
        $server = proc_open(
            [PHP_BINARY, '-S', $address, $root . '/public/index.php'],
            [1 => $log, 2 => $log],
            $pipes,
            $root,
            // Real variables take precedence over .env, so the server uses the test database.
            array_merge(self::testEnv(), [
                'SESSION_PATH' => self::$directory . '/sessions',
                'PHP_CLI_SERVER_WORKERS' => '4',
            ]),
        );

        if ($server === false) {
            throw new RuntimeException('Cannot start the test server.');
        }

        self::$server = $server;
        self::$baseUrl = 'http://' . $address;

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
