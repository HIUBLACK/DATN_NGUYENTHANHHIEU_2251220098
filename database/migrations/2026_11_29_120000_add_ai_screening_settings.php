<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users
            ADD ai_screening_enabled BOOLEAN NOT NULL DEFAULT FALSE,
            ADD ai_screening_threshold TINYINT UNSIGNED NOT NULL DEFAULT 50,
            ADD CONSTRAINT users_screening_threshold_check CHECK (ai_screening_threshold BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE applications ADD ai_screening_enrolled BOOLEAN NOT NULL DEFAULT FALSE');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE applications DROP COLUMN ai_screening_enrolled');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_screening_threshold_check,
            DROP COLUMN ai_screening_threshold, DROP COLUMN ai_screening_enabled');
    }
};
