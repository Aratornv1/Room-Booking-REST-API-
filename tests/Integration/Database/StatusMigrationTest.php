<?php

declare(strict_types=1);

namespace Roombook\Tests\Integration\Database;

use Roombook\Infrastructure\Database\Migrator;
use Roombook\Tests\Integration\DatabaseTestCase;

/**
 * Checks that migration 0006 keeps the state of the bookings that already exist.
 */
final class StatusMigrationTest extends DatabaseTestCase
{
    public function testExistingBookingsKeepTheirStatus(): void
    {
        $this->migrateUpToTheStatusColumn();
        $this->pdo->exec("INSERT INTO users (name, email, password_hash) VALUES ('A', 'a@example.com', 'x')");
        $this->pdo->exec("INSERT INTO rooms (name, capacity) VALUES ('Room', 4)");
        $this->pdo->exec(
            "INSERT INTO bookings
                 (room_id, user_id, title, starts_at, ends_at, status, created_at, cancelled_at, cancelled_by)
             VALUES
                 (1, 1, 'active', '2098-01-01T10:00:00Z', '2098-01-01T11:00:00Z', 'active',
                  '2030-01-01T00:00:00Z', NULL, NULL),
                 (1, 1, 'completed', '2000-01-01T10:00:00Z', '2000-01-01T11:00:00Z', 'completed',
                  '2030-01-02T00:00:00Z', NULL, NULL),
                 (1, 1, 'cancelled', '2098-01-01T10:00:00Z', '2098-01-01T11:00:00Z', 'cancelled',
                  '2030-01-03T00:00:00Z', '2030-01-04T00:00:00Z', 1)",
        );

        $this->migrator()->migrate();

        self::assertSame(1, $this->rowCount(
            "bookings WHERE title = 'active' AND " . self::ACTIVE
            . " AND activated_at = '2030-01-01T00:00:00Z'",
        ));
        self::assertSame(1, $this->rowCount(
            "bookings WHERE title = 'completed' AND completed_at = ends_at AND cancelled_at IS NULL"
            . " AND activated_at = '2030-01-02T00:00:00Z'",
        ));
        self::assertSame(1, $this->rowCount(
            "bookings WHERE title = 'cancelled' AND cancelled_at = '2030-01-04T00:00:00Z'"
            . " AND cancelled_by = 1 AND completed_at IS NULL AND activated_at = '2030-01-03T00:00:00Z'",
        ));
        self::assertSame(0, $this->rowCount(
            "information_schema.columns WHERE table_name = 'bookings' AND column_name = 'status'",
        ));
    }

    /**
     * Rebuilds the schema with the migrations before 0006.
     */
    private function migrateUpToTheStatusColumn(): void
    {
        $this->pdo->exec('DROP SCHEMA public CASCADE');
        $this->pdo->exec('CREATE SCHEMA public');

        $directory = sys_get_temp_dir() . '/roombook-migrations-' . bin2hex(random_bytes(6));
        mkdir($directory, 0700);

        try {
            foreach ($this->migrator()->files() as $version => $path) {
                if (strcmp($version, '0006') < 0) {
                    copy($path, $directory . '/' . $version . '.sql');
                }
            }

            (new Migrator($this->pdo, $directory))->migrate();
        } finally {
            foreach (glob($directory . '/*.sql') ?: [] as $file) {
                unlink($file);
            }

            rmdir($directory);
        }
    }
}
