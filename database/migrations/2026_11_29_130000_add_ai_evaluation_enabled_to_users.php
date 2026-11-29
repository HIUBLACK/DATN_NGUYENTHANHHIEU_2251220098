<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users
            ADD ai_evaluation_enabled BOOLEAN NOT NULL DEFAULT TRUE,
            ADD CONSTRAINT users_evaluation_screening_check CHECK (
                ai_evaluation_enabled IN (0, 1) AND (ai_evaluation_enabled = 1 OR ai_screening_enabled = 0)
            )');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_evaluation_screening_check,
            DROP COLUMN ai_evaluation_enabled');
    }
};
