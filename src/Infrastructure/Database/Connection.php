<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use Closure;
use PDO;

/**
 * Connects on first use, so requests that need no data do not depend on the database.
 */
final class Connection
{
    private ?PDO $pdo = null;

    /**
     * @param Closure(): PDO $connect
     */
    public function __construct(private readonly Closure $connect)
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= ($this->connect)();
    }
}
