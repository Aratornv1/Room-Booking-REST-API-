<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE login_throttles (
                key_hash          CHAR(64)    PRIMARY KEY,
                attempts          INTEGER     NOT NULL CHECK (attempts > 0),
                window_started_at TIMESTAMPTZ NOT NULL
            );
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE login_throttles');
    }
};
