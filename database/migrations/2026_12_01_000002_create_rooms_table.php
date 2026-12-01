<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Prices are in the smallest unit of one currency. 0 means free.
        DB::unprepared(<<<'SQL'
            CREATE TABLE rooms (
                id                   BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                name                 VARCHAR(100) NOT NULL UNIQUE,
                capacity             INTEGER      NOT NULL CHECK (capacity BETWEEN 1 AND 500),
                is_active            BOOLEAN      NOT NULL DEFAULT TRUE,
                price_per_hour_cents INTEGER      NOT NULL DEFAULT 0
                    CONSTRAINT rooms_price CHECK (price_per_hour_cents BETWEEN 0 AND 10000000),
                created_at           TIMESTAMPTZ  NOT NULL DEFAULT now(),
                updated_at           TIMESTAMPTZ  NOT NULL DEFAULT now()
            );
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE rooms');
    }
};
