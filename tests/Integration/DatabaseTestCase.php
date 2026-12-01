<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Config\Env;
use Roombook\Infrastructure\Database\ConnectionFactory;
use Roombook\Infrastructure\Database\Migrator;
use RuntimeException;

abstract class DatabaseTestCase extends TestCase
{
    protected const string ROOT = __DIR__ . '/../..';

    /** The SQL condition for an active booking. */
    protected const string ACTIVE = 'cancelled_at IS NULL AND completed_at IS NULL';

    protected PDO $pdo;

    protected function setUp(): void
    {
        $env = self::testEnv();

        if (!isset($env['DB_NAME'])) {
            self::markTestSkipped('The test database is not configured. See README.md.');
        }

        // These tests delete all data, so they must never run against another database.
        if (($env['APP_ENV'] ?? '') !== 'test' || !str_ends_with($env['DB_NAME'], '_test')) {
            throw new RuntimeException('Tests need APP_ENV=test and a database name ending with "_test".');
        }

        $this->pdo = ConnectionFactory::create(DatabaseConfig::fromEnv($env));
        // A forgotten lock must fail the test run instead of stopping it.
        $this->pdo->exec("SET lock_timeout = '10s'");
        $this->pdo->exec('DROP SCHEMA IF EXISTS public CASCADE');
        $this->pdo->exec('CREATE SCHEMA public');
        $this->migrator()->migrate();
    }

    /**
     * @return array<string, string>
     */
    protected static function testEnv(): array
    {
        return Env::load(self::ROOT . '/.env.test');
    }

    protected function migrator(): Migrator
    {
        return new Migrator($this->pdo, self::ROOT . '/database/migrations');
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
