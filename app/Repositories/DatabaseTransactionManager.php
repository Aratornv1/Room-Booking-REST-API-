<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Exception\TemporarilyUnavailableException;
use App\Services\TransactionManagerInterface;
use Closure;
use Illuminate\Database\ConnectionInterface;
use PDOException;

/**
 * Laravel can repeat a transaction too, but it recognizes a deadlock by the English text of
 * the error. PostgreSQL can send translated texts, so the SQLSTATE code is checked here.
 */
final readonly class DatabaseTransactionManager implements TransactionManagerInterface
{
    private const int MAX_ATTEMPTS = 3;

    /** Serialization failure and deadlock: the same transaction can succeed if it runs again. */
    private const array RETRYABLE = ['40001', '40P01'];

    private const string LOCK_NOT_AVAILABLE = '55P03';

    public function __construct(
        private ConnectionInterface $connection,
        private string $lockTimeout = '5s',
    ) {
    }

    public function runInTransaction(Closure $operation): mixed
    {
        for ($attempt = 1;; $attempt++) {
            try {
                return $this->runOnce($operation);
            } catch (PDOException $exception) {
                $sqlState = (string) $exception->getCode();
                $isRetryable = in_array($sqlState, self::RETRYABLE, true);

                if ($isRetryable && $attempt < self::MAX_ATTEMPTS) {
                    continue;
                }

                if ($isRetryable || $sqlState === self::LOCK_NOT_AVAILABLE) {
                    throw new TemporarilyUnavailableException('The transaction failed.', previous: $exception);
                }

                throw $exception;
            }
        }
    }

    /**
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return T
     */
    private function runOnce(Closure $operation): mixed
    {
        return $this->connection->transaction(function () use ($operation): mixed {
            // The booking limit depends on READ COMMITTED. See docs/design.md, section 5.3.
            $this->connection->unprepared('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $this->connection->select("SELECT set_config('lock_timeout', ?, true)", [$this->lockTimeout]);

            return $operation();
        });
    }
}
