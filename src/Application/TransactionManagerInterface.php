<?php

declare(strict_types=1);

namespace Roombook\Application;

use Closure;
use Roombook\Application\Exception\TemporarilyUnavailableException;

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
     * @return T
     *
     * @throws TemporarilyUnavailableException
     */
    public function run(Closure $operation): mixed;
}
