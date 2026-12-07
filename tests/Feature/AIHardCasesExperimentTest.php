<?php

namespace Tests\Feature;

use App\Services\AIMatchingService;
use App\Services\AIOllamaService;
use App\Services\AISemanticSimilarityService;
use App\Support\JobCatalog;
use Illuminate\Support\Facades\Queue;
use Tests\AuthenticatedDemoTestCase;

/** Corpus khó độc lập: không sửa mẫu gốc, không dùng nhãn suy đoán để báo độ chính xác. */
class AIHardCasesExperimentTest extends AuthenticatedDemoTestCase
{
    public function test_separate_hard_corpus(): void
    {
        if (getenv('AI_HARD_EXPERIMENT') !== '1') {
            $this->markTestSkipped('Chạy riêng --ai-hard-experiment.');
        }
        Queue::fake();
        config(['ai.embedding.enabled' => true, 'ai.embedding.cache_store' => 'array']);
        $path = base_path('docs/ai-experiments/hard-cases');
        if (! is_dir($path)) {
            mkdir($path, 0777, true);
        }
        $cvs = [
            'HC01' => 'Business analyst. SQL Python Excel. Investigated why shoppers stopped buying and explained changes in sales to store managers. Built weekly reports on repeat purchases.',
            'HC02' => 'Student. SQL Python Excel. Completed a classroom exercise making three simple charts. No employment history, no team management and no production analytics experience.',
            'HC03' => 'Technical writer. SQL Python Excel. Wrote an introductory glossary containing the terms customer segmentation, retention, revenue forecasting, dashboard and predictive modeling. Did not build these systems or perform commercial analysis.',
            'HC04' => 'Chuyên viên phân tích dữ liệu. SQL Python Excel. Phân tích doanh thu và hành vi mua hàng. Xây dựng dashboard và giải thích tỷ lệ khách hàng quay lại cho phòng kinh doanh.',
            'HC05' => 'Senior analyst. SQL Python Excel. Led a team of analysts, reviewed experiments and maintained sales forecasts. Also implemented customer dashboards and trained junior analysts.',
        ];
        $jobs = [
            'HJ01' => 'Customer retention analyst. Required SQL Python Excel. Quantify churn and customer lifetime value. Recommend actions to improve repeat purchase rates.',
            'HJ02' => 'Head of Analytics. Required SQL Python Excel. Lead six analysts, define analytics strategy and approve production forecasting methods. Five years of leadership required.',
            'HJ03' => 'Data Analyst. Required SQL Python Excel. Build business dashboards, analyze sales revenue and communicate customer purchasing trends.',
            'HJ04' => 'Chuyên viên báo cáo kinh doanh. Yêu cầu SQL Python Excel. Phân tích doanh thu, lập báo cáo khách hàng và đánh giá hiệu quả bán hàng.',
            'HJ05' => 'Weather analyst. Required SQL Python Excel. Analyze rainfall, air quality and temperature records. Produce environmental forecasts and validate sensor readings.',
        ];
        file_put_contents($path.'/dataset.json', json_encode(['cvs' => $cvs, 'jobs' => $jobs, 'purpose' => [
            'HC01/HJ01' => 'Different wording, related business meaning',
            'HC02/HJ02' => 'Same skills, different seniority and experience',
            'HC03/HJ03' => 'Keyword-rich but describes writing a glossary, not doing analysis',
            'HC04/HJ03' => 'Cross-language CV and Job',
            'HC05/HJ01,HJ02,HJ03,HJ04' => 'One CV plausibly relates to several jobs; requires human review',
        ]], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $ollama = app(AIOllamaService::class);
        $matching = app(AIMatchingService::class);
        $semantic = app(AISemanticSimilarityService::class);
        $analysis = [];
        foreach ($cvs + $jobs as $id => $source) {
            $start = hrtime(true);
            try {
                $analysis[$id] = str_starts_with($id, 'HC') ? $ollama->analyze($source) : $ollama->analyzeJob($source);
                $result = ['status' => 'validated_not_quality_verified', 'analysis' => $analysis[$id]];
            } catch (\Throwable $exception) {
                $analysis[$id] = null;
                $result = ['status' => 'failed', 'error' => $exception->getMessage()];
            }
            $result['seconds'] = (hrtime(true) - $start) / 1e9;
            file_put_contents($path.'/'.$id.'-result.json', json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
        $scores = fopen($path.'/matching-results.csv', 'w');
        fputcsv($scores, ['cv_id', 'job_id', 'keyword', 'skill', 'semantic', 'matching_50_50', 'matching_60_40', 'matching_40_60', 'status']);
        $blind = [];
        $tokens = fn ($text) => array_unique(preg_split('/[^\p{L}\p{N}+#.]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY));
        foreach ($cvs as $cvId => $cvText) {
            foreach ($jobs as $jobId => $jobText) {
                $query = $tokens($jobText);
                $keyword = 100 * count(array_intersect($query, $tokens($cvText))) / count($query);
                $skill = $score = null;
                try {
                    if (! $analysis[$cvId] || ! $analysis[$jobId]) {
                        throw new \RuntimeException('analysis_missing');
                    }
                    $ids = JobCatalog::skillsInVerifiedClaims($analysis[$cvId]['technical_skills'])->pluck('id')->all();
                    $texts = $matching->embeddingTexts($analysis[$cvId], $analysis[$jobId], $ids, [114, 118, 143]);
                    $score = $semantic->compare($texts['resume'], $texts['job'], ['hard-cases', $cvId, $jobId])['semantic_score'];
                    $skill = $matching->matchSkills($ids, [114, 118, 143])['skill_score'];
                    $status = 'scored';
                } catch (\Throwable $exception) {
                    $status = $exception->getMessage();
                }
                fputcsv($scores, [$cvId, $jobId, $keyword, $skill, $score,
                    $score !== null && $skill !== null ? round(0.5 * $score + 0.5 * $skill, 2) : '',
                    $matching->totalScore($score, $skill),
                    $score !== null && $skill !== null ? round(0.4 * $score + 0.6 * $skill, 2) : '', $status]);
                $blind[] = [$cvId, $jobId, $cvText, $jobText, '', '', '', '', 'unreviewed'];
            }
        }
        fclose($scores);
        if (! is_file($path.'/blind-labels.csv')) {
            $file = fopen($path.'/blind-labels.csv', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['cv_id', 'job_id', 'cv_text', 'job_text', 'relevance_0_3', 'comments', 'reviewer_id', 'reviewed_at', 'status']);
            foreach ($blind as $row) {
                fputcsv($file, $row);
            }
            fclose($file);
        }
        Queue::assertNothingPushed();
        $this->assertCount(25, $blind);
    }
}
