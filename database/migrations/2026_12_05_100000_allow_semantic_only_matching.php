<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Item không có cột formula_version; phiên bản được lưu tại recommendation_runs.
        // CHECK bảo vệ đủ các bất biến của điểm ngữ nghĩa thuần ngay tại item.
        DB::statement('ALTER TABLE recommendation_items MODIFY skill_score DECIMAL(5,2) NULL,
            ADD CONSTRAINT ri_scoring_method_check CHECK (
                skill_score IS NOT NULL OR (
                    score = semantic_score AND JSON_LENGTH(matched_skills) = 0
                    AND JSON_LENGTH(missing_skills) = 0
                )
            )');
        DB::statement("ALTER TABLE application_ai_evaluations DROP CONSTRAINT ai_check_2,
            ADD CONSTRAINT ai_check_2 CHECK (
                evaluation_status <> 'completed' OR (
                    score IS NOT NULL AND semantic_score IS NOT NULL
                    AND matched_skills IS NOT NULL AND missing_skills IS NOT NULL
                    AND explanation IS NOT NULL AND evaluated_at IS NOT NULL
                    AND (
                        (formula_version <> 'v2-semantic-only' AND skill_score IS NOT NULL)
                        OR (formula_version = 'v2-semantic-only' AND skill_score IS NULL
                            AND score = semantic_score AND JSON_LENGTH(matched_skills) = 0
                            AND JSON_LENGTH(missing_skills) = 0)
                    )
                )
            )");
    }

    public function down(): void
    {
        // Không ép NULL thành 0 hoặc xóa kết quả để rollback được schema cũ.
        if (DB::table('recommendation_items')->whereNull('skill_score')->exists()
            || DB::table('application_ai_evaluations')->where('evaluation_status', 'completed')->whereNull('skill_score')->exists()) {
            throw new RuntimeException('Đã có kết quả ngữ nghĩa thuần; cần migration tiến thay vì rollback.');
        }
        DB::statement('ALTER TABLE recommendation_items DROP CONSTRAINT ri_scoring_method_check,
            MODIFY skill_score DECIMAL(5,2) NOT NULL');
        DB::statement("ALTER TABLE application_ai_evaluations DROP CONSTRAINT ai_check_2,
            ADD CONSTRAINT ai_check_2 CHECK (evaluation_status <> 'completed' OR (
                score IS NOT NULL AND semantic_score IS NOT NULL AND skill_score IS NOT NULL
                AND matched_skills IS NOT NULL AND missing_skills IS NOT NULL
                AND explanation IS NOT NULL AND evaluated_at IS NOT NULL))");
    }
};
