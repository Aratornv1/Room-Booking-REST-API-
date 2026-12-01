<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use App\Services\Exception\TemporarilyUnavailableException;

interface TransactionManagerInterface
{
    /**
     * Runs the operation in one READ COMMITTED transaction and rolls back on any error.
     * After a deadlock or a serialization failure the whole operation runs again,
     * so it must have no effects outside the database.
     *
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @param-immediately-invoked-callable $operation
     *
     * @return T
     *
     * @throws TemporarilyUnavailableException
     */
    public function runInTransaction(Closure $operation): mixed;
}
