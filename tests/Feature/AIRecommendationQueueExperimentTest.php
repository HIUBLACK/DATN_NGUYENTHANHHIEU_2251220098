<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\RecommendationRun;
use App\Models\ResumeSkill;
use App\Services\AIRecommendationService;
use App\Services\CandidateResumeService;
use App\Services\RecruiterJobService;
use App\Support\JobCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\AuthenticatedDemoTestCase;
use Tests\Support\JobFixtures;

/** Worker thật, bảng queue test thật, embedding thật; tái sử dụng JSON đã đo, không gọi lại Qwen. */
class AIRecommendationQueueExperimentTest extends AuthenticatedDemoTestCase
{
    use JobFixtures;

    public function test_real_worker_finishes_twenty_job_recommendation(): void
    {
        if (getenv('AI_QUEUE_EXPERIMENT') !== '1') {
            $this->markTestSkipped('Chạy riêng --ai-queue-experiment.');
        }
        $directory = base_path('docs/ai-experiments');
        $manifest = json_decode(file_get_contents($directory.'/dataset/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $realQueue = Queue::getFacadeRoot();
        Queue::fake();
        Storage::fake('local');
        config(['ai.embedding.enabled' => true, 'ai.embedding.cache_store' => 'array',
            'queue.connections.ai.connection' => DB::getDefaultConnection(),
            'queue.connections.ai.table' => 'queue_jobs',
            'cache.stores.database.connection' => DB::getDefaultConnection(),
            'cache.stores.database.lock_connection' => DB::getDefaultConnection()]);
        $candidate = auth()->user();
        $this->loginDemoUser(UserRole::Recruiter);
        $owner = auth()->user();
        $owner->forceFill(['ai_screening_enabled' => false, 'ai_evaluation_enabled' => false])->save();
        $this->companyFixture($owner->id);
        foreach ($manifest as $record) {
            $input = $this->completeInput();
            $input['title'] = $record['role'];
            $input['skills'] = $record['skill_ids'];
            $job = app(RecruiterJobService::class)->create($owner, $input);
            $version = $this->publishFixture($job);
            $analysis = json_decode(file_get_contents($directory.'/outputs/'.$record['job_id'].'-validated.json'), true, flags: JSON_THROW_ON_ERROR);
            $version->forceFill(['ai_analysis_status' => 'completed', 'ai_analyzed_at' => now(),
                'ai_model_version' => 'qwen3:1.7b/job-schema-1/coverage-1', 'ai_analysis_result' => $analysis])->save();
        }
        $this->actingAs($candidate);
        $pdf = file_get_contents($directory.'/dataset/cv/CV01.pdf');
        $resume = app(CandidateResumeService::class)->upload($candidate, UploadedFile::fake()->createWithContent('CV01.pdf', $pdf));
        $revision = $resume->currentRevision()->firstOrFail();
        $analysis = json_decode(file_get_contents($directory.'/outputs/CV01-validated.json'), true, flags: JSON_THROW_ON_ERROR);
        $revision->forceFill(['parsing_status' => 'completed', 'parsed_at' => now(), 'analysis_result' => $analysis,
            'parser_version' => 'ocr-v1/ollama/qwen3:1.7b/schema-1/coverage-1', 'extracted_text_path' => 'experiment/CV01.txt'])->save();
        foreach (JobCatalog::skillsInVerifiedClaims($analysis['technical_skills']) as $skill) {
            (new ResumeSkill)->forceFill(['resume_id' => $resume->id, 'resume_revision' => $revision->revision,
                'skill_id' => $skill->id, 'source' => 'model'])->save();
        }
        // Commit fixture trước khi bật queue thật; không worker nào được nối tới db_job.
        DB::commit();
        Queue::swap($realQueue);
        $this->assertSame(0, DB::table('queue_jobs')->count());
        $events = [];
        $starts = [];
        $start = hrtime(true);
        Queue::before(function ($event) use (&$starts, &$events, $start) {
            $id = $event->job->getJobId();
            $starts[$id] = hrtime(true);
            $events[$id] = ['queue_job_id' => $id, 'started_after_seconds' => ($starts[$id] - $start) / 1e9];
        });
        Queue::after(function ($event) use (&$starts, &$events) {
            $id = $event->job->getJobId();
            $events[$id]['processing_seconds'] = (hrtime(true) - $starts[$id]) / 1e9;
        });
        app(AIRecommendationService::class)->page($candidate);
        $enqueuedAt = hrtime(true);
        $this->assertSame(1, DB::table('queue_jobs')->where('queue', 'ai')->count());
        $exit = Artisan::call('queue:work', ['connection' => 'ai', '--queue' => 'ai', '--stop-when-empty' => true,
            '--tries' => 3, '--timeout' => 330, '--sleep' => 1, '--max-time' => 180]);
        $finish = hrtime(true);
        $run = RecommendationRun::latest('id')->firstOrFail();
        $result = ['sample' => 'CV01_vs_20_jobs', 'samples' => 1, 'database' => DB::connection()->getDatabaseName(),
            'worker' => 'Artisan queue:work ai in-process, real database queue', 'worker_exit_code' => $exit,
            'queue_dispatch_seconds' => ($enqueuedAt - $start) / 1e9, 'end_to_end_seconds' => ($finish - $start) / 1e9,
            'worker_seconds' => ($finish - $enqueuedAt) / 1e9, 'status' => $run->status->value,
            'items' => $run->items()->count(), 'remaining_queue_jobs' => DB::table('queue_jobs')->count(),
            'events' => array_values($events), 'screening' => false,
            'note' => 'No queue backlog; one trial, not a P95 benchmark. Qwen extraction excluded; reused frozen outputs.'];
        file_put_contents($directory.'/queue-end-to-end.json', json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        file_put_contents($directory.'/queue-worker-output.txt', Artisan::output());
        $this->assertSame(0, $exit);
        $this->assertSame('completed', $run->status->value);
        $this->assertSame(20, $run->items()->count());
    }
}
