<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Repositories\DatabaseTransactionManager;
use App\Services\Exception\TemporarilyUnavailableException;
use Closure;
use Illuminate\Database\ConnectionInterface;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class DatabaseTransactionManagerTest extends TestCase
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

    private function manager(): DatabaseTransactionManager
    {
        $connection = self::createStub(ConnectionInterface::class);
        $connection->method('transaction')->willReturnCallback(static fn (Closure $operation): mixed => $operation());

        return new DatabaseTransactionManager($connection);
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
