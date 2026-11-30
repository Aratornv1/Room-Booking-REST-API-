<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use Closure;
use PDOException;
use Roombook\Services\Exception\TemporarilyUnavailableException;
use Roombook\Services\TransactionManagerInterface;
use Throwable;

final readonly class PdoTransactionManager implements TransactionManagerInterface
{
    private const int MAX_ATTEMPTS = 3;

    /** Serialization failure and deadlock: the same transaction can succeed if it runs again. */
    private const array RETRYABLE = ['40001', '40P01'];

    private const string LOCK_NOT_AVAILABLE = '55P03';

    public function __construct(
        private Connection $connection,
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
        $pdo = $this->connection->pdo();
        $pdo->beginTransaction();

        try {
            // The booking limit depends on READ COMMITTED. See docs/design.md, section 5.3.
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $pdo->prepare("SELECT set_config('lock_timeout', :timeout, true)")
                ->execute(['timeout' => $this->lockTimeout]);

            $result = $operation();
            $pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }
}
