<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads development data from database/seeds/dev.sql. Safe to run more than once.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // The seed users have a public password, so they must never reach production.
        if (!app()->environment('local', 'testing')) {
            throw new RuntimeException('Seed data can be loaded only when APP_ENV is "local" or "testing".');
        }

        $sql = file_get_contents(database_path('seeds/dev.sql'));

        if ($sql === false) {
            throw new RuntimeException('Cannot read the seed file.');
        }

        // The file has many statements. PDO runs them as they are.
        DB::transaction(static fn () => DB::connection()->getPdo()->exec($sql));
    }
}
