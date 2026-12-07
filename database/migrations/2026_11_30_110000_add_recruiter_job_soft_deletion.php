<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ALTER tự commit trên MariaDB. Cột và các CHECK có thể áp dụng lại nếu lần trước bị gián đoạn.
        if (! Schema::hasColumn('jobs', 'deleted_at')) {
            DB::statement('ALTER TABLE jobs ADD deleted_at DATETIME(6) NULL,
                ADD INDEX job_company_deleted_idx (company_id, deleted_at, id)');
        }

        DB::statement("ALTER TABLE job_versions
            DROP CONSTRAINT jv_check_10, DROP CONSTRAINT jv_check_12,
            ADD CONSTRAINT jv_check_10 CHECK (review_status IN ('draft', 'pending', 'approved', 'rejected', 'cancelled')),
            ADD CONSTRAINT jv_check_12 CHECK (
                (review_status IN ('approved', 'rejected') AND reviewed_at IS NOT NULL)
                OR (review_status IN ('draft', 'pending', 'cancelled') AND reviewed_at IS NULL)
            )");

        DB::statement("ALTER TABLE activity_logs
            DROP CONSTRAINT audit_check_2,
            ADD CONSTRAINT audit_check_2 CHECK (
                (subject_type = 'user' AND action IN ('user.lock', 'user.unlock'))
                OR (subject_type = 'company' AND action IN ('company.lock', 'company.unlock'))
                OR (subject_type = 'job' AND action IN (
                    'job.create', 'job.open', 'job.pause', 'job.close', 'job.block', 'job.unblock',
                    'job.delete', 'job.restore'
                ))
            )");
    }

    public function down(): void
    {
        throw new RuntimeException('Job deletion history requires a reviewed forward migration.');
    }
};
