<?php

declare(strict_types=1);

namespace Roombook\Infrastructure\Database;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Applies versioned SQL files. A file must not contain BEGIN or COMMIT.
 */
final readonly class Migrator
{
    /** Any constant number that all migration processes share. */
    private const int LOCK_KEY = 727_001;

    public function __construct(
        private PDO $pdo,
        private string $directory,
    ) {
    }

    /**
     * Applies all missing migrations in order.
     *
     * @return list<string> The versions applied by this call
     */
    public function migrate(): array
    {
        $files = $this->files();

        // Two processes must not apply the same migration at the same time.
        $this->pdo->exec('SELECT pg_advisory_lock(' . self::LOCK_KEY . ')');

        try {
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations (
                    version    VARCHAR(255) PRIMARY KEY,
                    applied_at TIMESTAMPTZ  NOT NULL DEFAULT now()
                )',
            );

            $statement = $this->pdo->prepare('SELECT 1 FROM schema_migrations WHERE version = :version');
            $applied = [];

            foreach ($files as $version => $path) {
                $statement->execute(['version' => $version]);

                if ($statement->fetchColumn() !== false) {
                    continue;
                }

                $this->apply($version, $path);
                $applied[] = $version;
            }

            return $applied;
        } finally {
            $this->pdo->exec('SELECT pg_advisory_unlock(' . self::LOCK_KEY . ')');
        }
    }

    /**
     * @return array<string, string> Paths indexed by version, in the order of application
     */
    public function files(): array
    {
        $paths = glob($this->directory . '/*.sql');

        if ($paths === false || $paths === []) {
            throw new RuntimeException('No migrations found in ' . $this->directory);
        }

        sort($paths, SORT_STRING);

        $files = [];
        $numbers = [];

        foreach ($paths as $path) {
            $version = basename($path, '.sql');

            if (preg_match('/^(\d{4})_[a-z0-9_]+$/', $version, $matches) !== 1) {
                throw new RuntimeException('Invalid migration file name: ' . basename($path));
            }

            if (isset($numbers[$matches[1]])) {
                throw new RuntimeException('Duplicate migration number: ' . $matches[1]);
            }

            $numbers[$matches[1]] = true;
            $files[$version] = $path;
        }

        return $files;
    }

    private function apply(string $version, string $path): void
    {
        $sql = file_get_contents($path);

        if ($sql === false) {
            throw new RuntimeException('Cannot read the migration: ' . $version);
        }

        $this->pdo->beginTransaction();

        try {
            $this->pdo->exec($sql);
            $this->pdo
                ->prepare('INSERT INTO schema_migrations (version) VALUES (:version)')
                ->execute(['version' => $version]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();

            throw new RuntimeException(
                'Migration ' . $version . ' failed: ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }
}
