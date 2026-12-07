<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MariaDB commit từng ALTER. Kiểm tra cột để lần chạy lại tiếp tục từ phần còn lại.
        if (Schema::hasColumn('resume_skills', 'confidence_score')) {
            DB::statement('ALTER TABLE resume_skills
                DROP CONSTRAINT rs_check_1,
                DROP COLUMN confidence_score');
        }

        if (Schema::hasColumn('companies', 'slug')) {
            DB::statement('ALTER TABLE companies
                DROP INDEX co_uq_2,
                DROP COLUMN slug');
        }

        if (Schema::hasColumn('recommendation_runs', 'error_message')) {
            DB::statement('ALTER TABLE recommendation_runs DROP COLUMN error_message');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Removed column values cannot be restored by rolling back this migration.');
    }
};
