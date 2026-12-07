<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\RecommendationRun;
use App\Services\AIMatchingService;
use App\Services\AIOllamaService;
use App\Services\AIRecommendationService;
use App\Services\CandidateApplicationService;
use App\Services\CandidateResumeService;
use App\Services\JobModerationService;
use App\Services\RecruiterJobService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Tests\AuthenticatedDemoTestCase;
use Tests\Support\JobFixtures;
use Throwable;

/** Thực nghiệm thật, chỉ bật chủ động; không dùng bản ghi hoặc kết quả production. */
class AIExperimentV2Test extends AuthenticatedDemoTestCase
{
    use JobFixtures;

    private string $output;

    private string $sample = '';

    private array $timings = [];

    private array $checks = [];

    private int $responseNumber = 0;

    private function saveJson(string $file, mixed $data): void
    {
        file_put_contents($this->output.'/'.$file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    private function csv(string $file, array $rows): void
    {
        if (! $rows) {
            return;
        }
        $handle = fopen($this->output.'/'.$file, 'w');
        fputcsv($handle, array_keys($rows[0]));
        foreach ($rows as $row) {
            fputcsv($handle, array_values($row));
        }
        fclose($handle);
    }

    private function check(string $name, bool $passed, string $details, string $kind = 'integration'): void
    {
        $this->checks[] = ['sample' => $this->sample, 'check' => $name, 'type' => $kind,
            'status' => $passed ? 'PASS' : 'FAIL', 'details' => $details];
        $this->csv('e2e-test-results.csv', $this->checks);
    }

    /** Lỗi thật được giữ lại; không biến lỗi thành điểm 0 hoặc dừng toàn bộ tập đo. */
    private function measure(string $stage, callable $work): mixed
    {
        $start = hrtime(true);
        $error = '';
        try {
            return $work();
        } catch (Throwable $exception) {
            $error = get_class($exception).': '.mb_substr($exception->getMessage(), 0, 180);

            return null;
        } finally {
            $this->timings[] = ['sample' => $this->sample, 'stage' => $stage,
                'seconds' => (hrtime(true) - $start) / 1e9, 'status' => $error ? 'failed' : 'returned',
                'error' => $error];
            $this->csv('performance-results.csv', $this->timings);
        }
    }

    /** Một worker đồng bộ với queue database thật; giữ nguyên thời gian backoff production. */
    private function drain(): void
    {
        $this->measure('queue_drain', function () {
            $deadline = time() + 600;
            do {
                Artisan::call('queue:work', ['connection' => 'ai', '--queue' => 'ai',
                    '--stop-when-empty' => true, '--tries' => 3, '--timeout' => 330,
                    '--sleep' => 1, '--max-time' => 600]);
                file_put_contents($this->output.'/logs/worker.txt', $this->sample."\n".Artisan::output(), FILE_APPEND);
                $remaining = DB::table('queue_jobs')->where('queue', 'ai')->exists();
                if ($remaining) {
                    sleep(3);
                }
            } while ($remaining && time() < $deadline);
        });
    }

    private function tokens(string $text): array
    {
        return array_values(array_unique(preg_split('/[^\p{L}\p{N}+#.]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY)));
    }

    public function test_current_dataset_with_real_ai_and_database_queue(): void
    {
        if (getenv('AI_EXPERIMENT_V2') !== '1') {
            $this->markTestSkipped('Chạy chủ động qua --ai-v2.');
        }
        $database = DB::connection()->getDatabaseName();
        $this->assertMatchesRegularExpression('/^viejob_models_test_[a-f0-9]{12}$/', $database);
        DB::connection()->beforeExecuting(function ($sql, $bindings, $connection) use ($database) {
            if ($connection->getDatabaseName() !== $database) {
                throw new \RuntimeException('Refusing query outside experiment database.');
            }
        });
        DB::listen(function ($query) use ($database) {
            if ($query->connection->getDatabaseName() !== $database) {
                throw new \RuntimeException('Experiment connection escaped test database.');
            }
        });
        $this->output = base_path('docs/ai-experiments-v2');
        $recheck = getenv('AI_V2_JOB_RECHECK') === '1';
        if ($recheck || getenv('AI_V2_FULL_RERUN') === '1') {
            $this->output .= ($recheck ? '/recheck-' : '/full-rerun-').gmdate('Ymd-His');
            foreach (['', '/outputs', '/logs', '/review'] as $folder) {
                mkdir($this->output.$folder, 0777, true);
            }
            fwrite(STDOUT, 'EXPERIMENT_OUTPUT='.$this->output."\n");
        }
        $private = storage_path('framework/testing/'.$database);
        foreach ([$private, $private.'/cache', $private.'/app/private', $private.'/logs'] as $path) {
            if (! is_dir($path)) {
                mkdir($path, 0777, true);
            }
        }
        config(['filesystems.disks.local.root' => $private.'/app/private',
            'queue.connections.ai.connection' => DB::getDefaultConnection(),
            'queue.failed.database' => DB::getDefaultConnection(),
            'cache.default' => 'array', 'cache.stores.file.path' => $private.'/cache',
            'cache.stores.file.lock_path' => $private.'/cache',
            'cache.stores.database.connection' => DB::getDefaultConnection(),
            'cache.stores.database.lock_connection' => DB::getDefaultConnection(),
            'ai.embedding.cache_store' => 'file', 'session.driver' => 'array',
            'logging.default' => 'single', 'logging.channels.single.path' => $this->output.'/logs/laravel.log',
            'mail.default' => 'array']);
        Storage::forgetDisk('local');
        $this->app->useStoragePath($private);
        DB::commit();
        Http::globalResponseMiddleware(function ($response) {
            $body = json_decode((string) $response->getBody(), true);
            if (isset($body['message']['content'])) {
                $this->saveJson('outputs/'.$this->sample.'-raw-'.(++$this->responseNumber).'.json', $body);
            }

            return $response;
        });
        $ollama = app(AIOllamaService::class);
        $this->saveJson('environment-runtime.json', ['utc' => gmdate(DATE_ATOM), 'php' => PHP_VERSION,
            'laravel' => app()->version(), 'mariadb' => DB::selectOne('SELECT VERSION() AS v')->v,
            'database' => $database, 'ai' => config('ai'), 'mail' => config('mail.default'),
            'storage' => $private, 'ollama_version' => Http::get($ollama->endpoint().'/api/version')->json(),
            'models' => Http::get($ollama->endpoint().'/api/tags')->json()]);
        foreach (['cv' => AIOllamaService::SECTIONS, 'job' => AIOllamaService::JOB_SECTIONS] as $kind => $sections) {
            foreach (['prompt', 'schema'] as $method) {
                $this->saveJson('outputs/'.$kind.'-'.$method.'.json', (new \ReflectionMethod($ollama, $method))->invoke($ollama, $sections));
            }
        }
        $firstCandidate = auth()->user();
        $this->loginDemoUser(UserRole::Candidate);
        $secondCandidate = auth()->user();
        $this->loginDemoUser(UserRole::Recruiter);
        $recruiter = auth()->user();
        $recruiter->forceFill(['ai_screening_enabled' => false, 'ai_evaluation_enabled' => true])->save();
        $this->companyFixture($recruiter->id);
        $this->loginDemoUser(UserRole::Admin);
        $admin = auth()->user();
        $this->saveJson('outputs/test-actors.json', ['candidate_ids' => [$firstCandidate->id, $secondCandidate->id],
            'recruiter_id' => $recruiter->id, 'admin_id' => $admin->id,
            'note' => 'Temporary isolated database, no production accounts.']);

        $jobs = [];
        $jobResults = [];
        $manifest = [];
        $mapping = [[2, 2], [2, 2], [100, 100], [102, 101], [103, 102], [120, 103], [110, 109],
            [109, 110], [107, 105], [108, 112], [117, 118], [100, 100], [101, 2]];
        foreach (glob(base_path('docs/ai-test-dataset/job/*.txt')) as $index => $path) {
            $this->sample = basename($path, '.txt');
            if ($recheck && ! in_array($this->sample, ['JOB07', 'JOB09', 'JOB11'], true)) {
                continue;
            }
            $source = file_get_contents($path);
            copy($path, $this->output.'/review/'.$this->sample.'.txt');
            $fields = [];
            foreach (preg_split('/\R\s*\R/u', trim($source)) as $paragraph) {
                $parts = explode(':', $paragraph, 2);
                if (count($parts) === 2) {
                    $fields[trim($parts[0])] = trim($parts[1]);
                }
            }
            $input = $this->completeInput();
            unset($input['skills'], $input['experience_summary'], $input['job_category_id']);
            $input['title'] = $fields['Tiêu đề'];
            $input['description'] = $fields['Mô tả công việc'];
            $input['requirements'] = $fields['Yêu cầu ứng viên'];
            $input['benefits'] = $fields['Quyền lợi'];
            $input['salary_min'] = $fields['Lương tối thiểu VND/tháng'] ?? '10000000';
            $input['salary_max'] = $fields['Lương tối đa VND/tháng'] ?? '20000000';
            [$input['job_position_id'], $input['job_specialization_id']] = $mapping[$index];
            $input['job_level_id'] = ['Junior' => 3, 'Senior' => 4, 'Middle' => 6, 'Mới tốt nghiệp' => 2][$fields['Cấp bậc']];
            $input['work_mode'] = 'onsite';
            $input['location'] = '01 Đường thực nghiệm';
            $input['quantity'] = 1;
            $input['application_deadline'] = now()->addDays(60)->toDateString();
            $manifest[] = ['id' => $this->sample, 'file' => basename($path), 'sha256' => hash_file('sha256', $path),
                'position_id' => $input['job_position_id'], 'specialization_id' => $input['job_specialization_id'],
                'level_id' => $input['job_level_id'], 'administrative_input' => $input];
            $job = $this->measure('create_submit', fn () => app(RecruiterJobService::class)->saveForReview($recruiter, $input));
            if (! $job) {
                $this->check('create_submit', false, 'See performance error');

                continue;
            }
            $version = $job->versions()->latest('id')->firstOrFail();
            $this->check('create_submit', $version->review_status->value === 'pending', 'RecruiterJobService');
            $this->measure('approve', fn () => app(JobModerationService::class)->decide($admin, $version->id, 'approve', [
                'updated_at' => $version->getRawOriginal('updated_at'), 'job_updated_at' => $job->fresh()->getRawOriginal('updated_at')]));
            $this->drain();
            $version->refresh();
            $jobs[$this->sample] = $job->fresh();
            $jobResults[$this->sample] = ['job_id' => $job->id, 'version_id' => $version->id,
                'status' => $version->ai_analysis_status, 'error' => $version->ai_error_code,
                'attempts' => $version->ai_attempt_count, 'analysis' => $version->ai_analysis_result,
                'pivot' => $version->skillRequirements->toArray()];
            $this->check('job_analysis', $version->ai_analysis_status === 'completed', $version->ai_error_code ?? 'completed');
            $this->saveJson('job-extraction-results.json', $jobResults);
            fwrite(STDOUT, $this->sample.' '.$version->ai_analysis_status."\n");
        }
        if ($recheck) {
            // Chờ đúng backoff production; không sửa available_at để ép retry sớm.
            $deadline = time() + 480;
            while (DB::table('queue_jobs')->where('queue', 'ai')->exists() && time() < $deadline) {
                sleep(3);
                $this->drain();
            }
            foreach ($jobs as $sample => $job) {
                $version = $job->publishedVersion()->firstOrFail();
                $jobResults[$sample] = ['job_id' => $job->id, 'version_id' => $version->id,
                    'status' => $version->ai_analysis_status, 'error' => $version->ai_error_code,
                    'attempts' => $version->ai_attempt_count, 'analysis' => $version->ai_analysis_result,
                    'pivot' => $version->skillRequirements->toArray()];
            }
            $this->saveJson('job-extraction-results.json', $jobResults);
            $this->saveJson('dataset-manifest.json', $manifest);
            $this->assertCount(3, $jobResults);
            fwrite(STDOUT, 'RECHECK_OUTPUT='.$this->output."\n");

            return;
        }
        $cvs = [];
        $cvResults = [];
        foreach (glob(base_path('docs/ai-test-dataset/cv/*.pdf')) as $index => $path) {
            $this->sample = substr(basename($path), 0, 4);
            $candidate = $index < 10 ? $firstCandidate : $secondCandidate;
            $pdf = file_get_contents($path);
            $manifest[] = ['id' => $this->sample, 'file' => basename($path), 'sha256' => hash('sha256', $pdf)];
            copy($path, $this->output.'/review/'.basename($path));
            $parsed = $this->measure('pdf_parser_standalone', fn () => (new Parser)->parseContent($pdf)->getText());
            file_put_contents($this->output.'/outputs/'.$this->sample.'-parser.txt', $parsed ?? '');
            $resume = $this->measure('upload', fn () => app(CandidateResumeService::class)->upload($candidate,
                UploadedFile::fake()->createWithContent(basename($path), $pdf)));
            if (! $resume) {
                $this->check('upload', false, 'See performance error');

                continue;
            }
            $this->drain();
            $revision = $resume->currentRevision()->firstOrFail();
            $cvs[$this->sample] = [$candidate, $resume];
            $text = $revision->extracted_text_path ? Storage::disk('local')->get($revision->extracted_text_path) : '';
            file_put_contents($this->output.'/outputs/'.$this->sample.'-extracted.txt', $text ?? '');
            file_put_contents($this->output.'/review/'.$this->sample.'-source-text.txt', $text ?? '');
            $cvResults[$this->sample] = ['resume_id' => $resume->id, 'revision_id' => $revision->id,
                'revision' => $revision->revision, 'hash' => $revision->file_hash, 'status' => $revision->parsing_status->value,
                'error' => $revision->error_code, 'parser' => $revision->parser_version,
                'analysis' => $revision->analysis_result,
                'skills' => DB::table('resume_skills')->where('resume_id', $resume->id)->get()->toArray()];
            $this->saveJson('cv-extraction-results.json', $cvResults);
            $this->check('cv_analysis', $revision->parsing_status->value === 'completed', $revision->error_code ?? 'completed');
            fwrite(STDOUT, $this->sample.' '.$revision->parsing_status->value."\n");
        }
        $this->saveJson('dataset-manifest.json', $manifest);
        $pairs = [];
        foreach ($cvs as $cvId => [$candidate, $resume]) {
            app(CandidateResumeService::class)->change($candidate, $resume->public_id, 'main', []);
            foreach ($jobs as $jobId => $job) {
                $this->sample = $cvId.'-'.$jobId;
                $result = $this->measure('matching', fn () => app(AIMatchingService::class)->forCandidate($candidate, $job->id));
                $this->saveJson('outputs/'.$this->sample.'-matching.json', $result);
                $source = $job->publishedVersion->title.' '.$job->publishedVersion->description.' '.$job->publishedVersion->requirements;
                $query = $this->tokens($source);
                $document = $this->tokens(file_get_contents($this->output.'/review/'.$cvId.'-source-text.txt'));
                $keyword = $query ? 100 * count(array_intersect($query, $document)) / count($query) : null;
                $semantic = $result['semantic_score'] ?? null;
                $skill = $result['skill_score'] ?? null;
                $both = $semantic !== null && $skill !== null;
                $pairs[] = ['cv_id' => $cvId, 'job_id' => $jobId, 'resume_revision_id' => $cvResults[$cvId]['revision_id'],
                    'job_version_id' => $jobResults[$jobId]['version_id'],
                    'skill_state' => $jobResults[$jobId]['analysis']['skill_resolution']['state'] ?? '',
                    'status' => $result['status'] ?? 'exception', 'semantic' => $semantic, 'skill' => $skill, 'score' => $result['score'] ?? null,
                    'formula' => $result['formula_version'] ?? '', 'keyword' => $keyword,
                    'matching_50_50' => $both ? round(.5 * $semantic + .5 * $skill, 2) : null,
                    'matching_60_40' => $both ? round(.6 * $semantic + .4 * $skill, 2) : null,
                    'matching_40_60' => $both ? round(.4 * $semantic + .6 * $skill, 2) : null,
                    'matched_skills' => json_encode($result['matched_skills'] ?? [], JSON_UNESCAPED_UNICODE),
                    'missing_skills' => json_encode($result['missing_skills'] ?? [], JSON_UNESCAPED_UNICODE),
                    'errors' => json_encode($result['missing_data'] ?? [], JSON_UNESCAPED_UNICODE),
                    'reason' => json_encode($result['reasons'] ?? [], JSON_UNESCAPED_UNICODE)];
                $this->csv('matching-results.csv', $pairs);
            }
            $this->sample = $cvId;
            $this->measure('recommendation_end_to_end', function () use ($candidate) {
                app(AIRecommendationService::class)->page($candidate);
                $this->drain();
            });
            $run = RecommendationRun::where('candidate_id', $candidate->id)->latest('id')->first();
            $this->saveJson('outputs/'.$cvId.'-recommendation.json', $run?->load('items')->toArray());
            $this->check('recommendation', $run?->status->value === 'completed', $run ? ($run->error_code ?? $run->status->value) : 'no run');
            // Một số CV tiêu biểu, gồm scan và mixed; snapshot đi qua nghiệp vụ ứng tuyển thật.
            if (in_array($cvId, ['CV01', 'CV06', 'CV10', 'CV11'], true) && isset($jobs['JOB01'])) {
                $target = ['CV01' => 'JOB01', 'CV06' => 'JOB06', 'CV10' => 'JOB10', 'CV11' => 'JOB01'][$cvId];
                $job = $jobs[$target];
                $application = $this->measure('apply', fn () => app(CandidateApplicationService::class)->apply($candidate, $job->id, [
                    'job_version_id' => $job->published_version_id, 'resume' => $resume->public_id, 'attempt_no' => 1]));
                if ($application) {
                    $this->measure('evaluation_end_to_end', fn () => $this->drain());
                    $this->saveJson('outputs/'.$cvId.'-evaluation.json', DB::table('application_ai_evaluations')->where('application_id', $application->id)->get()->toArray());
                    $hash = hash('sha256', Storage::disk('local')->get($application->resume_snapshot_path));
                    $this->check('snapshot', $hash === $application->resume_snapshot_hash, 'SHA-256 snapshot equals submitted revision');
                    app(CandidateApplicationService::class)->withdraw($candidate, $application->public_id);
                }
            }
            fwrite(STDOUT, $cvId." matching + recommendation finished\n");
        }
        $this->check('pair_count', count($pairs) === 156, count($pairs).' / 156');
        $this->assertCount(156, $pairs);
    }
}
