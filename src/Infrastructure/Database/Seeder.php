<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Loads development data. The seed file must be safe to run more than once.
 */
final readonly class Seeder
{
    public function __construct(
        private PDO $pdo,
        private string $file,
    ) {
    }

    public function seed(): void
    {
        $sql = file_get_contents($this->file);

        if ($sql === false) {
            throw new RuntimeException('Cannot read the seed file: ' . $this->file);
        }

        $this->pdo->beginTransaction();

        try {
            $this->pdo->exec($sql);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();

            throw $exception;
        }
    }
}
