<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE applications
            ADD recruiter_archived_at DATETIME(6) NULL,
            ADD INDEX app_recruiter_archive_idx (job_id, recruiter_archived_at, applied_at, id)');
    }

    public function down(): void
    {
        if (DB::table('applications')->whereNotNull('recruiter_archived_at')->exists()) {
            throw new RuntimeException('Cannot remove active recruiter archives.');
        }

        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex('app_recruiter_archive_idx');
            $table->dropColumn('recruiter_archived_at');
        });
    }
};
