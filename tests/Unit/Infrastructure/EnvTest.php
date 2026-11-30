<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Infrastructure;

use PHPUnit\Framework\TestCase;
use Roombook\Infrastructure\Config\DatabaseConfig;
use Roombook\Infrastructure\Config\Env;
use RuntimeException;

final class EnvTest extends TestCase
{
    public function testParsesValuesCommentsAndQuotes(): void
    {
        $values = Env::parse("# comment\r\n\r\nA=1\r\nB = \"two words\"\r\nC='x'\r\nD=pa#ss=word\r\nE=\r\n");

        self::assertSame(['A' => '1', 'B' => 'two words', 'C' => 'x', 'D' => 'pa#ss=word', 'E' => ''], $values);
    }

    public function testAnInvalidLineIsReportedWithoutItsContent(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid environment file line 2.');

        Env::parse("A=1\nsecret value");
    }

    public function testCreatesTheDatabaseConfig(): void
    {
        $config = DatabaseConfig::fromEnv(self::databaseEnv());

        self::assertSame(5432, $config->port);
        self::assertSame('roombook', $config->name);
    }

    public function testAMissingDatabaseVariableIsNamed(): void
    {
        $this->expectExceptionMessage('DB_PASSWORD is not set');

        DatabaseConfig::fromEnv(['DB_PASSWORD' => ''] + self::databaseEnv());
    }

    public function testRejectsExtraConnectionStringParameters(): void
    {
        $this->expectExceptionMessage('DB_NAME is invalid');

        DatabaseConfig::fromEnv(['DB_NAME' => 'roombook;host=other'] + self::databaseEnv());
    }

    public function testRejectsAnInvalidPort(): void
    {
        $this->expectExceptionMessage('DB_PORT is invalid');

        DatabaseConfig::fromEnv(['DB_PORT' => '70000'] + self::databaseEnv());
    }

    /**
     * @return array<string, string>
     */
    private static function databaseEnv(): array
    {
        return [
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '5432',
            'DB_NAME' => 'roombook',
            'DB_USER' => 'roombook',
            'DB_PASSWORD' => 'password',
        ];
    }
}
