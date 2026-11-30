<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Infrastructure;

use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Roombook\Services\Exception\TemporarilyUnavailableException;
use Roombook\Infrastructure\Database\Connection;
use Roombook\Infrastructure\Database\PdoTransactionManager;

final class PdoTransactionManagerTest extends TestCase
{
    public function testRunsTheWholeOperationAgainAfterADeadlock(): void
    {
        $runs = 0;

        $result = $this->manager()->runInTransaction(static function () use (&$runs): string {
            if (++$runs < 3) {
                throw self::error('40P01');
            }

            return 'done';
        });

        self::assertSame(['done', 3], [$result, $runs]);
    }

    public function testStopsAfterThreeAttempts(): void
    {
        $runs = 0;

        try {
            $this->manager()->runInTransaction(static function () use (&$runs): never {
                $runs++;

                throw self::error('40001');
            });
        } catch (TemporarilyUnavailableException) {
        }

        self::assertSame(3, $runs);
    }

    #[DataProvider('errorsWithoutRetry')]
    public function testDoesNotRetryOtherErrors(string $state, string $expected): void
    {
        $runs = 0;

        try {
            $this->manager()->runInTransaction(static function () use (&$runs, $state): never {
                $runs++;

                throw self::error($state);
            });
        } catch (PDOException | TemporarilyUnavailableException $exception) {
            self::assertSame($expected, $exception::class);
        }

        self::assertSame(1, $runs);
    }

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function errorsWithoutRetry(): iterable
    {
        yield 'lock timeout' => ['55P03', TemporarilyUnavailableException::class];
        yield 'other database error' => ['23505', PDOException::class];
    }

    private function manager(): PdoTransactionManager
    {
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn(self::createStub(PDOStatement::class));
        $pdo->method('inTransaction')->willReturn(true);

        return new PdoTransactionManager(new Connection(static fn (): PDO => $pdo));
    }

    /**
     * Builds an error with an SQLSTATE code, as PDO reports it.
     */
    private static function error(string $state): PDOException
    {
        $exception = new PDOException('Error');
        (new ReflectionProperty($exception, 'code'))->setValue($exception, $state);

        return $exception;
    }
}
