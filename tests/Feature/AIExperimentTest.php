<?php

namespace Tests\Feature;

use App\Services\AICvOcrService;
use App\Services\AIMatchingService;
use App\Services\AIOllamaService;
use App\Services\AIResumeAnalysisService;
use App\Services\AISemanticSimilarityService;
use App\Support\JobCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Tests\AuthenticatedDemoTestCase;
use Tests\Support\AIExperimentDataset;
use Throwable;

/** Phép đo thực nghiệm có chủ đích, không tự chạy trong regression thông thường. */
class AIExperimentTest extends AuthenticatedDemoTestCase
{
    private string $directory;

    private array $times = [];

    private string $currentDocument = '';

    private function saveJson(string $name, mixed $value): void
    {
        file_put_contents($this->directory.'/'.$name, json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function csv(string $name, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $file = fopen($this->directory.'/'.$name, 'w');
        fputcsv($file, array_keys($rows[0]));
        foreach ($rows as $row) {
            fputcsv($file, array_values($row));
        }
        fclose($file);
    }

    /** Ghi cả lỗi và thời gian thật; lỗi một tài liệu không được biến thành điểm 0. */
    private function measure(string $stage, string $id, callable $work, string $cache = 'not_applicable'): mixed
    {
        $start = hrtime(true);
        $status = 'success';
        $error = '';
        try {
            return $work();
        } catch (Throwable $exception) {
            $status = 'failed';
            $error = get_class($exception).': '.mb_substr($exception->getMessage(), 0, 140);

            return null;
        } finally {
            $this->times[] = ['stage' => $stage, 'sample' => $id, 'seconds' => round((hrtime(true) - $start) / 1e9, 6),
                'status' => $status, 'error' => $error, 'cache' => $cache, 'queue_wait_seconds' => '',
                'php_peak_memory_bytes' => memory_get_peak_usage(true)];
            $this->csv('performance-results.csv', $this->times);
        }
    }

    public function test_live_ai_experiment(): void
    {
        if (getenv('AI_EXPERIMENT_LIVE') !== '1') {
            $this->markTestSkipped('Chỉ chạy qua --ai-experiment trên MariaDB test riêng.');
        }
        $this->assertMatchesRegularExpression('/^viejob_models_test_[a-f0-9]{12}$/', DB::connection()->getDatabaseName());
        $this->directory = base_path('docs/ai-experiments');
        foreach (['dataset/cv', 'dataset/jobs', 'outputs'] as $folder) {
            if (! is_dir($this->directory.'/'.$folder)) {
                mkdir($this->directory.'/'.$folder, 0777, true);
            }
        }
        Queue::fake();
        Storage::fake('local');
        config(['ai.embedding.enabled' => true, 'ai.embedding.cache_store' => 'array']);
        DB::table('users')->update(['ai_screening_enabled' => false]);
        // Lưu phản hồi Qwen thật của bộ giả lập; không ghi access token hoặc tài liệu production.
        Http::globalResponseMiddleware(function ($response) {
            $body = json_decode((string) $response->getBody(), true);
            if (isset($body['message']['content'])) {
                $this->saveJson('outputs/'.$this->currentDocument.'-ollama-response.json', $body);
            }

            return $response;
        });
        $ollama = app(AIOllamaService::class);
        $semantic = app(AISemanticSimilarityService::class);
        $matching = app(AIMatchingService::class);
        $resumeService = app(AIResumeAnalysisService::class);
        $records = AIExperimentDataset::records();
        $this->saveJson('dataset/manifest.json', $records);
        $this->saveJson('environment-runtime.json', [
            'measured_at_utc' => gmdate(DATE_ATOM), 'php' => PHP_VERSION, 'laravel' => app()->version(),
            'mariadb' => DB::selectOne('SELECT VERSION() AS version')->version,
            'database' => DB::connection()->getDatabaseName(), 'screening' => false,
            'qwen' => config('ai.model'), 'embedding' => config('ai.embedding'),
            'formula' => config('ai.matching'), 'ocr_enabled' => config('ai.ocr.enabled'),
            'context' => config('ai.context'), 'output_tokens' => config('ai.output_tokens'),
            'ollama_tags' => Http::get($ollama->endpoint().'/api/tags')->json(),
        ]);
        // Reflection chỉ đọc prompt/schema nội bộ để lập minh chứng, không đổi production API.
        foreach (['cv' => AIOllamaService::SECTIONS, 'job' => AIOllamaService::JOB_SECTIONS] as $kind => $sections) {
            foreach (['prompt', 'schema'] as $method) {
                $reflection = new \ReflectionMethod($ollama, $method);
                $this->saveJson('outputs/'.$kind.'-'.$method.'.json', $reflection->invoke($ollama, $sections));
            }
        }
        $labels = [];
        $facts = [];
        foreach ($records as $cv) {
            foreach ($records as $job) {
                $suggestion = $cv['role'] === $job['role'] ? 3 : ($cv['family'] === $job['family'] ? 2
                    : (array_intersect($cv['skill_ids'], $job['skill_ids']) ? 1 : 0));
                $labels[] = ['cv_id' => $cv['cv_id'], 'job_id' => $job['job_id'], 'suggested_label' => $suggestion,
                    'reviewer_label' => '', 'reviewer_id' => '', 'reviewed_at' => '', 'status' => 'unreviewed',
                    'proposal_basis' => 'Authored role/family/skills, not AI scores'];
            }
            foreach (['cv' => AIOllamaService::SECTIONS, 'job' => AIOllamaService::JOB_SECTIONS] as $kind => $sections) {
                foreach ($sections as $section => $label) {
                    $values = match ($section) {
                        'technical_skills', 'required_skills' => $cv['skill_names'],
                        'professional_roles' => [$cv['role']],
                        'work_experience' => [$cv['experience'], $cv['cv_duties']],
                        'responsibilities' => [$cv['job_duties']],
                        default => [],
                    };
                    $facts[] = ['document_id' => $cv[$kind.'_id'], 'section' => $section,
                        'proposed_facts_json' => json_encode($values, JSON_UNESCAPED_UNICODE),
                        'confirmed_facts_json' => '', 'reviewer_id' => '', 'status' => 'unreviewed'];
                }
            }
        }
        // Không ghi đè công việc người gán nhãn khi chạy lại.
        if (! is_file($this->directory.'/dataset/relevance-labels.csv')) {
            $this->csv('dataset/relevance-labels.csv', $labels);
            $this->csv('dataset/extraction-labels.csv', $facts);
        }
        $analyses = [];
        $skillIds = [];
        $extraction = [];
        foreach ($records as $record) {
            $cvId = $record['cv_id'];
            $jobId = $record['job_id'];
            $pdf = AIExperimentDataset::pdf($record['cv_text'], $record['format'] === 'scan');
            file_put_contents($this->directory.'/dataset/cv/'.$cvId.'.pdf', $pdf);
            file_put_contents($this->directory.'/dataset/cv/'.$cvId.'.txt', $record['cv_text']);
            file_put_contents($this->directory.'/dataset/jobs/'.$jobId.'.txt', $record['job_text']);
            $parserText = $this->measure('pdf_parser', $cvId, fn () => (new Parser)->parseContent($pdf)->getText());
            if ($record['format'] === 'scan') {
                $this->measure('ocr_standalone', $cvId, fn () => app(AICvOcrService::class)->readPages($pdf, [1], 1));
            }
            $path = 'resumes/999/'.hash('sha256', $cvId).'.pdf';
            Storage::disk('local')->put($path, $pdf);
            $pipelineStart = hrtime(true);
            $text = $this->measure('pdf_pipeline', $cvId, fn () => $resumeService->extractPrivatePdf($path, hash('sha256', $pdf)));
            if (is_string($text)) {
                file_put_contents($this->directory.'/outputs/'.$cvId.'-extracted.txt', $text);
                $this->currentDocument = $cvId;
                $analyses[$cvId] = $this->measure('qwen_cv', $cvId, fn () => $ollama->analyze($text));
            } else {
                $analyses[$cvId] = null;
            }
            $this->times[] = ['stage' => 'cv_total_processing', 'sample' => $cvId,
                'seconds' => round((hrtime(true) - $pipelineStart) / 1e9, 6), 'status' => $analyses[$cvId] ? 'success' : 'failed',
                'error' => '', 'cache' => 'not_applicable', 'queue_wait_seconds' => '', 'php_peak_memory_bytes' => memory_get_peak_usage(true)];
            $this->currentDocument = $jobId;
            $analyses[$jobId] = $this->measure('qwen_job', $jobId, fn () => $ollama->analyzeJob($record['job_text']));
            if ($analyses[$jobId]) {
                $analyses[$jobId]['structured_requirements'] = ['position' => $record['role'],
                    'specialization' => $record['role'], 'level' => 'Junior'];
            }
            $skillIds[$cvId] = $analyses[$cvId]
                ? JobCatalog::skillsInVerifiedClaims($analyses[$cvId]['technical_skills'])->pluck('id')->all() : [];
            foreach ([$cvId => AIOllamaService::SECTIONS, $jobId => AIOllamaService::JOB_SECTIONS] as $id => $sections) {
                $this->saveJson('outputs/'.$id.'-validated.json', $analyses[$id]);
                foreach ($sections as $section => $label) {
                    $extraction[] = ['document_id' => $id, 'section' => $section,
                        'status' => $analyses[$id] ? 'validated_not_quality_verified' : 'failed',
                        'claims_json' => json_encode($analyses[$id][$section] ?? [], JSON_UNESCAPED_UNICODE),
                        'rejected_claim_count' => $analyses[$id]['rejected_claim_count'] ?? '',
                        'tp' => '', 'fp' => '', 'fn' => '', 'precision' => '', 'recall' => '', 'f1' => '',
                        'ground_truth_status' => 'unreviewed'];
                }
            }
            $this->csv('extraction-results.csv', $extraction);
            fwrite(STDOUT, $cvId.' / '.$jobId." extracted\n");
        }
        $pairs = [];
        foreach ($records as $cv) {
            $batchStart = hrtime(true);
            foreach ($records as $job) {
                $id = $cv['cv_id'].'-'.$job['job_id'];
                $result = null;
                if ($analyses[$cv['cv_id']] && $analyses[$job['job_id']]) {
                    $result = $this->measure('embedding_matching', $id, function () use ($matching, $semantic, $analyses, $skillIds, $cv, $job, $id) {
                        $texts = $matching->embeddingTexts($analyses[$cv['cv_id']], $analyses[$job['job_id']], $skillIds[$cv['cv_id']], $job['skill_ids']);
                        $scores = $semantic->compare($texts['resume'], $texts['job'], ['experiment-3.9', $id]);
                        $skills = $matching->matchSkills($skillIds[$cv['cv_id']], $job['skill_ids']);

                        return ['semantic' => $scores['semantic_score'], 'skill' => $skills['skill_score'],
                            'total' => $matching->totalScore($scores['semantic_score'], $skills['skill_score']),
                            'cache_hit' => $scores['cache_hit']];
                    }, 'miss_expected');
                    if ($id === 'CV01-JOB01') {
                        $this->measure('embedding_cache_repeat', $id, function () use ($matching, $semantic, $analyses, $skillIds, $cv, $job, $id) {
                            $texts = $matching->embeddingTexts($analyses[$cv['cv_id']], $analyses[$job['job_id']], $skillIds[$cv['cv_id']], $job['skill_ids']);
                            $repeat = $semantic->compare($texts['resume'], $texts['job'], ['experiment-3.9', $id]);
                            $this->saveJson('outputs/cache-repeat.json', $repeat);

                            return $repeat;
                        }, 'hit_expected');
                    }
                }
                // Baseline độc lập: tỷ lệ token truy vấn nghề nghiệp của Job xuất hiện nguyên token trong CV nguồn.
                $query = $this->tokens($job['role'].' '.implode(' ', $job['skill_names']).' '.$job['job_duties']);
                $document = $this->tokens($cv['cv_text']);
                $keyword = $query ? 100 * count(array_intersect($query, $document)) / count($query) : 0;
                $pairs[] = ['cv_id' => $cv['cv_id'], 'job_id' => $job['job_id'],
                    'status' => $result ? 'scored' : 'unavailable', 'keyword' => round($keyword, 6),
                    'skill' => $result['skill'] ?? '', 'semantic' => $result['semantic'] ?? '',
                    'matching_50_50' => $result ? round(0.5 * $result['semantic'] + 0.5 * $result['skill'], 2) : '',
                    'matching_60_40' => $result['total'] ?? '',
                    'matching_40_60' => $result ? round(0.4 * $result['semantic'] + 0.6 * $result['skill'], 2) : '',
                    'cache_hit' => isset($result['cache_hit']) ? (int) $result['cache_hit'] : '',
                    'ground_truth_status' => 'unreviewed'];
                $this->csv('matching-results.csv', $pairs);
            }
            $this->times[] = ['stage' => 'twenty_pair_batch', 'sample' => $cv['cv_id'],
                'seconds' => round((hrtime(true) - $batchStart) / 1e9, 6), 'status' => 'finished',
                'error' => '', 'cache' => 'mixed_first_batch_has_repeat', 'queue_wait_seconds' => '', 'php_peak_memory_bytes' => memory_get_peak_usage(true)];
            fwrite(STDOUT, $cv['cv_id']." / 20 jobs scored\n");
        }
        $this->csv('performance-results.csv', $this->times);
        $ranks = [];
        foreach ($records as $cv) {
            $available = array_values(array_filter($pairs, fn ($pair) => $pair['cv_id'] === $cv['cv_id'] && $pair['status'] === 'scored'));
            foreach (['keyword', 'skill', 'semantic', 'matching_50_50', 'matching_60_40', 'matching_40_60'] as $method) {
                $sorted = $available;
                usort($sorted, fn ($left, $right) => ($right[$method] <=> $left[$method]) ?: strcmp($left['job_id'], $right['job_id']));
                foreach ($sorted as $index => $pair) {
                    $ranks[] = ['cv_id' => $cv['cv_id'], 'method' => $method, 'rank' => $index + 1,
                        'job_id' => $pair['job_id'], 'score' => $pair[$method], 'precision_at_5' => '',
                        'recall_at_5' => '', 'ndcg_at_5' => '', 'evaluation_status' => 'awaiting_independent_labels'];
                }
            }
        }
        $this->csv('ranking-comparison.csv', $ranks);
        Queue::assertNothingPushed();
        $this->assertCount(400, $pairs);
    }

    private function tokens(string $text): array
    {
        return array_values(array_unique(preg_split('/[^\p{L}\p{N}+#.]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY)));
    }
}
