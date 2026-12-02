<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE users (
                id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                name          VARCHAR(100) NOT NULL,
                email         VARCHAR(254) NOT NULL UNIQUE CHECK (email = lower(email)),
                password_hash VARCHAR(255) NOT NULL,
                role          VARCHAR(10)  NOT NULL DEFAULT 'user' CHECK (role IN ('user', 'admin')),
                created_at    TIMESTAMPTZ  NOT NULL DEFAULT now()
            );
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE users');
    }
};
