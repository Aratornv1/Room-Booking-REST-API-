<?php

declare(strict_types=1);

namespace Tests\Integration;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Tests\TestCase;

abstract class DatabaseTestCase extends TestCase
{
    protected const string ROOT = __DIR__ . '/../..';

    /** The SQL condition for an active booking. */
    protected const string ACTIVE = 'cancelled_at IS NULL AND completed_at IS NULL';

    /** A connection of its own, so a test sees the database as another client does. */
    protected PDO $pdo;

    protected function setUp(): void
    {
        if ((string) getenv('DB_DATABASE') === '') {
            self::markTestSkipped('The test database is not configured. See README.md.');
        }

        parent::setUp();

        $this->pdo = self::newPdo();
        $statement = $this->pdo->query('SELECT current_database()');
        self::assertNotFalse($statement);

        // These tests delete all data, so they must never run against another database.
        if (getenv('APP_ENV') !== 'testing' || !str_ends_with((string) $statement->fetchColumn(), '_test')) {
            throw new RuntimeException('Tests need APP_ENV=testing and a database name ending with "_test".');
        }

        // A forgotten lock must fail the test run instead of stopping it.
        $this->pdo->exec("SET lock_timeout = '10s'");
        $this->pdo->exec('DROP SCHEMA IF EXISTS public CASCADE');
        $this->pdo->exec('CREATE SCHEMA public');
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
    }

    protected function tearDown(): void
    {
        if ($this->app !== null) {
            // Every test builds a new application, so its connection must not stay open.
            DB::disconnect();
        }

        parent::tearDown();
    }

    /**
     * The variables for the servers and commands that a test starts.
     *
     * @return array<string, string>
     */
    protected static function testEnv(): array
    {
        return getenv();
    }

    /**
     * Opens a connection to the database of the application.
     */
    protected static function newPdo(): PDO
    {
        $config = app(Config::class);
        $setting = static fn (string $name): string => $config->string('database.connections.pgsql.' . $name);
        $pdo = new PDO(
            sprintf(
                'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
                $setting('host'),
                $setting('port'),
                $setting('database'),
                $setting('sslmode'),
            ),
            $setting('username'),
            $setting('password'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ],
        );
        $pdo->exec("SET TIME ZONE 'UTC'");

        return $pdo;
    }

    protected function rowCount(string $table): int
    {
        $statement = $this->pdo->query('SELECT COUNT(*) FROM ' . $table);
        self::assertNotFalse($statement);
        $count = $statement->fetchColumn();
        self::assertIsInt($count);

        return $count;
    }
}
