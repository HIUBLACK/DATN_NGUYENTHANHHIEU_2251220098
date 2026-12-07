<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\AIEvaluateApplicationJob;
use App\Models\Application;
use App\Models\ApplicationAiEvaluation;
use App\Models\User;
use App\Services\AIApplicationEvaluationService;
use App\Services\AICvOcrService;
use App\Services\AIMatchingService;
use App\Services\AIOllamaService;
use App\Services\AIResumeAnalysisService;
use App\Services\CandidateApplicationService;
use App\Services\CandidateResumeService;
use App\Services\RecruiterJobService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\AuthenticatedDemoTestCase;
use Tests\Support\JobFixtures;
use Tests\Support\PdfFixtures;

class AIApplicationEvaluationTest extends AuthenticatedDemoTestCase
{
    use JobFixtures, PdfFixtures;

    private User $owner;

    private User $candidate;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection();
        $manager = new DatabaseTransactionsManager([$connection->getName()]);
        $this->app->instance('db.transactions', $manager);
        $connection->setTransactionManager($manager);
        $manager->begin($connection->getName(), 1);
        Queue::fake();
        Storage::fake('local');
        config(['ai.embedding.enabled' => true, 'ai.embedding.cache_store' => 'array']);
        $this->fakeOllama();
        $this->candidate = auth()->user();
        $this->loginDemoUser(UserRole::Recruiter);
        $this->owner = auth()->user();
        $this->owner->forceFill(['ai_evaluation_enabled' => false])->save();
        $this->companyFixture($this->owner->id);
        $job = app(RecruiterJobService::class)->create($this->owner, $this->completeInput());
        $version = $this->publishFixture($job);
        $this->legacySkillsFixture($version);
        $version->forceFill([
            'ai_analysis_status' => 'completed', 'ai_analyzed_at' => now(), 'ai_model_version' => 'test/job',
            'ai_analysis_result' => array_fill_keys(array_keys(AIOllamaService::JOB_SECTIONS), []),
        ])->save();
        $resume = app(CandidateResumeService::class)->upload(
            $this->candidate, $this->pdf('PHP Laravel Git developer building backend applications')
        );
        $resume->currentRevision()->firstOrFail()->forceFill([
            'analysis_result' => $this->claims(), 'parsing_status' => 'completed', 'parsed_at' => now(),
            'extracted_text_path' => 'test.txt', 'parser_version' => 'test/cv',
        ])->save();
        $this->application = app(CandidateApplicationService::class)->apply($this->candidate, $job->id, [
            'resume' => $resume->public_id, 'job_version_id' => $job->published_version_id, 'attempt_no' => 1,
        ]);
        $this->owner->forceFill(['ai_evaluation_enabled' => true])->save();
        Queue::fake();
        $this->flushSession();
        $this->actingAs($this->owner);
    }

    private function claims(): array
    {
        $claims = array_fill_keys(array_keys(AIOllamaService::SECTIONS), []);
        $claims['technical_skills'] = [['text' => 'PHP', 'evidence' => 'PHP']];

        return $claims;
    }

    public function test_unverified_required_skills_never_become_zero_or_trigger_screening(): void
    {
        $this->owner->forceFill(['ai_screening_enabled' => true, 'ai_screening_threshold' => 100])->save();
        $this->application->forceFill(['ai_screening_enrolled' => true])->save();
        $version = $this->application->jobVersionQuery()->firstOrFail();
        $analysis = $version->ai_analysis_result;
        $analysis['skill_resolution'] = ['version' => 'required-1', 'state' => 'insufficient'];
        $version->forceFill(['ai_analysis_result' => $analysis])->save();
        $evaluation = $this->requestEvaluation();
        $this->assertSame('failed', $this->process($evaluation, automatic: true));
        $this->assertSame('job_required_skills_unverified', $evaluation->fresh()->error_code);
        $this->assertNull($evaluation->fresh()->score);
        $this->assertSame('applied', $this->application->fresh()->status->value);
    }

    public function test_semantic_only_evaluation_is_saved_polled_and_reused_without_duplicate(): void
    {
        $version = $this->application->jobVersionQuery()->firstOrFail();
        $version->skillRequirements()->delete();
        $analysis = $version->ai_analysis_result;
        $analysis['skill_resolution'] = ['version' => 'required-1', 'state' => 'none'];
        $analysis['responsibilities'] = [['text' => 'Support customers', 'evidence' => 'Support customers']];
        $version->forceFill(['ai_analysis_result' => $analysis])->save();
        $this->post(route('recruiter.application-evaluate', $this->application->public_id))->assertRedirect();
        $evaluation = $this->application->aiEvaluations()->firstOrFail();
        $this->assertSame('completed', $this->process($evaluation));
        $evaluation->refresh();
        $this->assertSame('v2-semantic-only', $evaluation->formula_version);
        $this->assertSame('80.00', $evaluation->score);
        $this->assertNull($evaluation->skill_score);
        $this->get(route('recruiter.application-detail', ['id' => $this->application->public_id]))
            ->assertOk()->assertSee('Không áp dụng')->assertSee('100% điểm ngữ nghĩa');
        $this->getJson(route('recruiter.evaluation-status', $this->application->public_id))->assertOk();
        $this->post(route('recruiter.application-evaluate', $this->application->public_id))->assertRedirect();
        $this->assertSame(1, $this->application->aiEvaluations()->count());
        $this->expectException(QueryException::class);
        DB::table('application_ai_evaluations')->where('id', $evaluation->id)->update(['formula_version' => 'v1']);
    }

    public function test_job_applicants_tab_limits_scope_and_sorts_scores_in_both_directions(): void
    {
        $jobId = $this->application->job_id;
        $versionId = $this->application->job_version_id;
        $high = $this->requestEvaluation();
        $this->assertSame('completed', $this->process($high));
        $this->owner->forceFill(['ai_evaluation_enabled' => false])->save();
        $otherJobApplication = $this->applyToAnotherJob();
        $applications = [];
        foreach (['Điểm thấp', 'Chưa có điểm'] as $name) {
            $this->loginDemoUser(UserRole::Candidate);
            $candidate = auth()->user();
            $candidate->forceFill(['name' => $name])->save();
            $resume = app(CandidateResumeService::class)->upload(
                $candidate, $this->pdf('PHP developer building web applications')
            );
            $applications[] = app(CandidateApplicationService::class)->apply($candidate, $jobId, [
                'resume' => $resume->public_id, 'job_version_id' => $versionId, 'attempt_no' => 1,
            ]);
        }
        $this->owner->forceFill(['ai_evaluation_enabled' => true])->save();
        $low = app(AIApplicationEvaluationService::class)->request($this->owner, $applications[0]->public_id);
        $this->assertSame('completed', $this->process($low));
        $low->forceFill(['score' => 25])->save();
        $this->flushSession();
        $this->actingAs($this->owner);

        foreach (['score' => [$this->application->id, $applications[0]->id],
            'score_low' => [$applications[0]->id, $this->application->id]] as $sort => $order) {
            $this->get(route('recruiter.job-detail', [$jobId, 'tab' => 'applications', 'sort' => $sort]))
                ->assertOk()->assertSee('Hồ sơ ứng tuyển của tin này')->assertDontSee($otherJobApplication->public_id)
                ->assertViewHas('applicantsTab', true)
                ->assertViewHas('applications', fn ($page) => $page->pluck('id')->all() === [...$order, $applications[1]->id]);
        }
    }

    private function fakeOllama(bool $fail = false): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([
            '127.0.0.1:11434/api/tags' => Http::response(['models' => [[
                'name' => 'embeddinggemma:300m', 'digest' => str_repeat('a', 64),
            ]]]),
            '127.0.0.1:11434/api/embed' => $fail ? Http::response([], 503) : Http::response([
                'model' => 'embeddinggemma:300m', 'embeddings' => [[1, 0], [0.8, 0.6]],
            ]),
            '127.0.0.1:11434/api/chat' => Http::response([
                'done' => true, 'message' => ['content' => json_encode($this->claims())],
            ]),
        ]);
    }

    private function requestEvaluation(): ApplicationAiEvaluation
    {
        return app(AIApplicationEvaluationService::class)->request($this->owner, $this->application->public_id);
    }

    private function process(ApplicationAiEvaluation $evaluation, bool $automatic = false): string
    {
        return app(AIApplicationEvaluationService::class)->process(
            $evaluation->id, $evaluation->processing_token, $this->owner->id, $automatic
        );
    }

    private function applyToAnotherJob(): Application
    {
        $job = app(RecruiterJobService::class)->create($this->owner, $this->completeInput());
        $version = $this->publishFixture($job);
        $this->legacySkillsFixture($version);
        $version->forceFill([
            'ai_analysis_status' => 'completed', 'ai_analyzed_at' => now(), 'ai_model_version' => 'test/job',
            'ai_analysis_result' => array_fill_keys(array_keys(AIOllamaService::JOB_SECTIONS), []),
        ])->save();

        return app(CandidateApplicationService::class)->apply($this->candidate, $job->id, [
            'resume' => $this->application->resume->public_id, 'job_version_id' => $version->id, 'attempt_no' => 1,
        ]);
    }

    public function test_screening_settings_validate_and_are_saved_only_for_signed_in_recruiter(): void
    {
        $url = route('recruiter.screening-update');
        $this->assertFalse($this->owner->fresh()->ai_screening_enabled);
        $this->assertSame(50, $this->owner->fresh()->ai_screening_threshold);
        $this->get(route('recruiter.account'))->assertOk()->assertSee('Cài đặt tài khoản')
            ->assertSee('Cài đặt hỗ trợ')->assertDontSee('Lưu cấu hình sàng lọc');
        $this->get(route('recruiter.settings-support'))->assertOk()->assertSee('Lưu cấu hình sàng lọc');
        $this->patchJson($url, ['ai_evaluation_enabled' => 1, 'ai_screening_enabled' => 1, 'ai_screening_threshold' => 101])
            ->assertUnprocessable()->assertJsonValidationErrors('ai_screening_threshold');
        $this->patchJson($url, ['ai_evaluation_enabled' => 1, 'ai_screening_enabled' => 1, 'ai_screening_threshold' => 22.5])
            ->assertUnprocessable()->assertJsonValidationErrors('ai_screening_threshold');
        foreach ([[1, 100], [0, 0]] as [$enabled, $threshold]) {
            $this->patch($url, [
                'ai_evaluation_enabled' => 1, 'ai_screening_enabled' => $enabled,
                'ai_screening_threshold' => $threshold, 'user_id' => $this->candidate->id,
            ])->assertRedirect(route('recruiter.settings-support'));
            $this->assertSame((bool) $enabled, $this->owner->fresh()->ai_screening_enabled);
            $this->assertSame($threshold, $this->owner->fresh()->ai_screening_threshold);
        }
        $this->flushSession();
        $this->actingAs($this->candidate)->patchJson($url, ['ai_evaluation_enabled' => 0, 'ai_screening_enabled' => 1, 'ai_screening_threshold' => 100])
            ->assertForbidden();
        $this->assertFalse($this->candidate->fresh()->ai_screening_enabled);
        $this->assertTrue($this->candidate->fresh()->ai_evaluation_enabled);
        $this->assertSame(50, $this->candidate->fresh()->ai_screening_threshold);
    }

    public function test_evaluation_toggle_stops_queue_and_manual_requests_but_keeps_completed_scores(): void
    {
        // Chấm điểm tự động vẫn chạy khi sàng lọc theo ngưỡng đang tắt.
        $finished = $this->applyToAnotherJob();
        $completed = $finished->aiEvaluations()->sole();
        $this->assertFalse($finished->fresh()->ai_screening_enrolled);
        $this->assertSame('completed', $this->process($completed, automatic: true));
        $this->assertSame('applied', $finished->fresh()->status->value);
        $waiting = $this->applyToAnotherJob();
        $pending = $waiting->aiEvaluations()->sole();
        $this->patch(route('recruiter.screening-update'), [
            'ai_evaluation_enabled' => 0, 'ai_screening_enabled' => 1, 'ai_screening_threshold' => 76,
        ])->assertRedirect(route('recruiter.settings-support'));
        $this->actingAs($this->owner->refresh());
        $this->assertFalse($this->owner->ai_evaluation_enabled);
        $this->assertFalse($this->owner->ai_screening_enabled);
        $this->assertSame(76, $this->owner->ai_screening_threshold);
        $this->assertSame('evaluation_disabled', $pending->fresh()->error_code);
        $this->assertNull($pending->fresh()->processing_token);
        Http::swap(new Factory);
        Http::fake();
        Queue::fake();
        $this->assertSame('obsolete', $this->process($pending, automatic: true));
        $this->postJson(route('recruiter.application-evaluate', $waiting->public_id))
            ->assertUnprocessable()->assertJsonValidationErrors('ai');
        $this->getJson(route('recruiter.evaluation-status', $waiting->public_id))->assertJsonPath(
            'fragments.evaluation-'.$waiting->public_id, fn ($html) => str_contains($html, 'data-ai-state="disabled"')
                && str_contains($html, 'disabled>')
        );
        $this->get(route('recruiter.application-detail', ['id' => $finished->public_id]))->assertOk()->assertSeeText('88,00/100');
        $disabled = $this->applyToAnotherJob();
        $this->assertSame('applied', $disabled->fresh()->status->value);
        $this->assertSame(0, $disabled->aiEvaluations()->count());
        Http::assertNothingSent();
        Queue::assertNotPushed(AIEvaluateApplicationJob::class);

        $this->fakeOllama();
        $this->patch(route('recruiter.screening-update'), [
            'ai_evaluation_enabled' => 1, 'ai_screening_enabled' => 0, 'ai_screening_threshold' => 76,
        ])->assertRedirect(route('recruiter.settings-support'));
        Queue::assertNotPushed(AIEvaluateApplicationJob::class);
        $this->assertSame('88.00', $completed->fresh()->score);
        $this->assertSame('evaluation_disabled', $pending->fresh()->error_code);
        $this->assertSame(0, $disabled->aiEvaluations()->count());
        $fresh = $this->applyToAnotherJob();
        $this->assertSame(1, $fresh->aiEvaluations()->count());
        Queue::assertPushed(AIEvaluateApplicationJob::class, 1);
    }

    public function test_disable_then_enable_during_inference_invalidates_processing_token(): void
    {
        $this->owner->forceFill(['ai_screening_enabled' => true, 'ai_screening_threshold' => 100])->save();
        $application = $this->applyToAnotherJob();
        $evaluation = $application->aiEvaluations()->sole();
        Http::swap(new Factory);
        Http::fake([
            '*/api/tags' => Http::response(['models' => [['name' => 'embeddinggemma:300m', 'digest' => str_repeat('a', 64)]]]),
            '*/api/embed' => function () use ($evaluation) {
                $this->assertSame('processing', $evaluation->fresh()->evaluation_status->value);
                $service = app(AIApplicationEvaluationService::class);
                $service->updateSettings($this->owner, false, true, 100);
                $service->updateSettings($this->owner, true, false, 100);

                return Http::response(['model' => 'embeddinggemma:300m', 'embeddings' => [[1, 0], [0.8, 0.6]]]);
            },
        ]);
        $this->assertSame('obsolete', $this->process($evaluation, automatic: true));
        $this->assertSame('evaluation_disabled', $evaluation->fresh()->error_code);
        $this->assertNull($evaluation->fresh()->score);
        $this->assertSame('applied', $application->fresh()->status->value);
        $this->assertSame(1, $application->statusHistories()->count());
    }

    public function test_screening_dispatch_is_after_commit_and_never_backfills_existing_applications(): void
    {
        $this->owner->forceFill(['ai_evaluation_enabled' => false])->save();
        $disabled = $this->applyToAnotherJob();
        $this->assertFalse($disabled->fresh()->ai_screening_enrolled);
        Queue::assertNotPushed(AIEvaluateApplicationJob::class);
        $this->owner->forceFill(['ai_evaluation_enabled' => true, 'ai_screening_enabled' => true])->save();
        DB::beginTransaction();
        $application = $this->applyToAnotherJob();
        $this->assertTrue($application->ai_screening_enrolled);
        Queue::assertNotPushed(AIEvaluateApplicationJob::class);
        DB::commit();
        $evaluation = $application->aiEvaluations()->firstOrFail();
        Queue::assertPushed(AIEvaluateApplicationJob::class, fn ($job) => $job->evaluationId === $evaluation->id && $job->automatic);
        app(AIApplicationEvaluationService::class)->request($this->owner, $application->public_id, automatic: true);
        Queue::assertPushed(AIEvaluateApplicationJob::class, 1);
        $this->assertSame(1, $application->aiEvaluations()->count());
        $this->assertSame(0, $disabled->aiEvaluations()->count());
        $this->assertSame(0, $this->application->aiEvaluations()->count());

        // Đọc lại công tắc khi callback chạy, kể cả nếu đơn đã được ghi nhận trước lúc tắt.
        DB::beginTransaction();
        $turnedOff = $this->applyToAnotherJob();
        $this->owner->forceFill(['ai_evaluation_enabled' => false, 'ai_screening_enabled' => false])->save();
        DB::commit();
        $this->assertTrue($turnedOff->fresh()->ai_screening_enrolled);
        $this->assertSame(0, $turnedOff->aiEvaluations()->count());
        Queue::assertPushed(AIEvaluateApplicationJob::class, 1);
    }

    public function test_screening_rejects_automatically_at_or_below_current_threshold_and_updates_polling(): void
    {
        $this->owner->forceFill(['ai_screening_enabled' => true])->save();
        foreach ([87 => 'applied', 88 => 'rejected', 89 => 'rejected'] as $threshold => $status) {
            $application = $this->applyToAnotherJob();
            $evaluation = $application->aiEvaluations()->firstOrFail();
            $this->owner->forceFill(['ai_screening_threshold' => $threshold])->save();
            $this->assertSame('completed', $this->process($evaluation, automatic: true));
            $this->assertSame('88.00', $evaluation->fresh()->score);
            $this->assertSame($status, $application->fresh()->status->value);
            $this->assertSame('obsolete', $this->process($evaluation, automatic: true));
            if ($status === 'applied') {
                $this->assertSame(1, $application->statusHistories()->count());

                continue;
            }
            $event = $application->statusHistories()->where('new_status', 'rejected')->sole();
            $this->assertSame($this->owner->id, $event->actor_id);
            $this->assertStringContainsString("ngưỡng $threshold/100", $event->note);
            $publicId = $application->public_id;
            $this->assertSame(1, $this->candidate->notifications()
                ->where('data->application_id', $publicId)->where('data->status', 'rejected')->count());
            $this->getJson(route('recruiter.evaluation-status', $publicId))
                ->assertJsonPath('fragments.application-history-'.$publicId,
                    fn ($html) => str_contains($html, 'AI tự động từ chối'))
                ->assertJsonPath('fragments.application-status-'.$publicId,
                    fn ($html) => ! str_contains($html, 'data-application-confirm'));
            $this->getJson(route('recruiter.evaluations-status', ['ids' => [$publicId]]))
                ->assertJsonPath('fragments.application-status-'.$publicId, fn ($html) => str_contains($html, 'Từ chối'));
        }
    }

    public function test_screening_preserves_historical_disabled_stale_and_manually_reviewed_applications(): void
    {
        $this->owner->forceFill(['ai_screening_enabled' => true, 'ai_screening_threshold' => 100])->save();
        $manual = $this->requestEvaluation();
        $this->assertSame('completed', $this->process($manual));
        $this->assertSame('applied', $this->application->fresh()->status->value);
        $application = $this->applyToAnotherJob();
        $url = route('recruiter.evaluation-status', $application->public_id);
        $key = 'fragments.evaluation-'.$application->public_id;
        $evaluation = $application->aiEvaluations()->firstOrFail();
        $this->fakeOllama(fail: true);
        try {
            $this->process($evaluation, automatic: true);
            $this->fail('Embedding error should be retried.');
        } catch (\RuntimeException) {
            $this->assertSame('pending', $evaluation->fresh()->evaluation_status->value);
        }
        $this->assertSame('applied', $application->fresh()->status->value);
        $this->fakeOllama();
        $this->owner->forceFill(['ai_screening_enabled' => false])->save();
        $this->assertSame('completed', $this->process($evaluation, automatic: true));
        $this->assertSame('applied', $application->fresh()->status->value);
        $this->owner->forceFill(['ai_screening_enabled' => true])->save();
        $reviewed = $this->applyToAnotherJob();
        $reviewed->forceFill(['status' => 'reviewing'])->save();
        $this->assertSame('completed', $this->process($reviewed->aiEvaluations()->firstOrFail(), automatic: true));
        $this->assertSame('reviewing', $reviewed->fresh()->status->value);
        $outdated = $this->applyToAnotherJob();
        config(['ai.embedding.preprocessing_version' => 'changed']);
        $this->assertSame('failed', $this->process($outdated->aiEvaluations()->firstOrFail(), automatic: true));
        $this->assertSame('applied', $outdated->fresh()->status->value);
        $this->getJson($url)->assertJsonPath($key, fn ($html) => str_contains($html, 'data-ai-state="stale"')
            && ! str_contains($html, '88,00/100'));
    }

    public function test_screening_ai_or_ocr_failure_preserves_application_and_never_labels_it(): void
    {
        $this->owner->forceFill(['ai_screening_enabled' => true, 'ai_screening_threshold' => 100])->save();
        Http::swap(new Factory);
        Http::fake(['*' => Http::response([], 503)]);
        $unavailable = $this->applyToAnotherJob();
        $this->assertSame('applied', $unavailable->fresh()->status->value);
        Storage::disk('local')->assertExists($unavailable->resume_snapshot_path);
        Queue::assertNotPushed(AIEvaluateApplicationJob::class);
        $this->assertSame(0, $unavailable->aiEvaluations()->count());

        $this->fakeOllama();
        $application = $this->applyToAnotherJob();
        $evaluation = $application->aiEvaluations()->firstOrFail();
        $this->mock(AIResumeAnalysisService::class)->shouldReceive('extractPrivatePdf')->once()
            ->andThrow(new \RuntimeException('ocr_no_text'));
        $this->assertSame('failed', $this->process($evaluation, automatic: true));
        $this->assertSame('ocr_no_text', $evaluation->fresh()->error_code);
        $this->assertNull($evaluation->fresh()->score);
        $this->assertSame('applied', $application->fresh()->status->value);
        $this->getJson(route('recruiter.evaluation-status', $application->public_id))->assertJsonPath(
            'fragments.evaluation-'.$application->public_id,
            fn ($html) => str_contains($html, 'data-ai-state="failed"')
        );
    }

    public function test_poll_reads_evaluation_fragments_and_checks_job_version_and_ownership(): void
    {
        $id = $this->application->public_id;
        $detail = route('recruiter.evaluation-status', $id);
        $group = route('recruiter.evaluations-status', ['ids' => [$id]]);
        $key = 'fragments.evaluation-'.$id;
        $this->postJson(route('recruiter.application-evaluate', $id))->assertOk()->assertJsonPath($key,
            fn ($html) => str_contains($html, 'data-ai-state="pending"'));
        $evaluation = $this->application->aiEvaluations()->firstOrFail();
        $this->assertSame('completed', $this->process($evaluation));
        Http::swap(new Factory);
        Http::fake();
        Queue::fake();
        $this->getJson($group)->assertJsonPath($key, fn ($html) => str_contains($html, '88,00/100'));
        $this->getJson($detail)->assertJsonPath($key, fn ($html) => str_contains($html, 'PHP'));
        $version = $this->application->jobVersion;
        $jobUrl = route('recruiter.job-ai-status', [$version->job_id, $version->id]);
        $jobKey = 'fragments.job-ai-'.$version->id;
        $this->getJson($jobUrl)->assertJsonPath($jobKey, fn ($html) => str_contains($html, 'data-ai-state="completed"'));
        $newVersion = $version->replicate();
        $newVersion->forceFill(['version_number' => 2])->save();
        $this->getJson($jobUrl)->assertJsonPath($jobKey, fn ($html) => str_contains($html, 'data-ai-state="stale"'));
        config(['ai.embedding.preprocessing_version' => 'changed']);
        $this->getJson($detail)->assertJsonPath($key,
            fn ($html) => str_contains($html, 'data-ai-state="stale"') && ! str_contains($html, '88,00/100'));
        $this->flushSession();
        $this->loginDemoUser(UserRole::Recruiter);
        $this->getJson($detail)->assertNotFound();
        $this->getJson($group)->assertNotFound();
        $this->getJson($jobUrl)->assertForbidden();
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_candidate_and_recruiter_send_identical_embedding_text_for_same_sources(): void
    {
        $revision = $this->application->resumeRevisionQuery()->firstOrFail();
        $analysis = $this->claims();
        $analysis['technical_skills'] = [['text' => 'PHP Laravel Git', 'evidence' => 'PHP Laravel Git']];
        $revision->forceFill(['analysis_result' => $analysis])->save();
        foreach ([101, 100, 2] as $skillId) {
            DB::table('resume_skills')->insert([
                'resume_id' => $revision->resume_id, 'resume_revision' => $revision->revision,
                'skill_id' => $skillId, 'source' => 'model', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $candidate = app(AIMatchingService::class)
            ->forCandidate($this->candidate, $this->application->job_id);
        $evaluation = $this->requestEvaluation();
        $this->assertSame('completed', $this->process($evaluation));
        $requests = Http::recorded(fn ($request) => str_ends_with($request->url(), '/api/embed'))->values();
        $this->assertCount(2, $requests);
        $this->assertSame($requests[0][0]['input'], $requests[1][0]['input']);
        $this->assertSame($candidate['score'], (float) $evaluation->fresh()->score);
        $this->assertSame(round($candidate['semantic_score'], 2), (float) $evaluation->fresh()->semantic_score);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/api/chat'));
    }

    public function test_matching_is_saved_and_displayed_without_changing_application(): void
    {
        $this->post(route('recruiter.application-evaluate', $this->application->public_id))->assertRedirect();
        $evaluation = $this->application->aiEvaluations()->firstOrFail();
        Queue::assertPushed(AIEvaluateApplicationJob::class, 1);
        $this->assertSame('completed', $this->process($evaluation));
        $evaluation->refresh();
        $this->assertSame('88.00', $evaluation->score);
        $this->assertSame('80.00', $evaluation->semantic_score);
        $this->assertSame('100.00', $evaluation->skill_score);
        $this->assertSame(100, $evaluation->matched_skills[0]['skill_id']);
        $this->assertSame($this->application->job_version_id, $evaluation->job_version_id);
        $this->assertNotEmpty($evaluation->explanation);
        $this->assertSame('applied', $this->application->fresh()->status->value);
        $detail = $this->get(route('recruiter.application-detail', ['id' => $this->application->public_id]));
        $detail->assertOk()
            ->assertSeeText('88,00/100')
            ->assertSeeText('80,00/100')
            ->assertSeeText('100,00/100')
            ->assertSee('aria-valuenow="88"', false)
            ->assertSee('style="width: 88%"', false)
            ->assertSeeText('không phải xác suất trúng tuyển')
            ->assertDontSee('Tìm thấy 1/1 kỹ năng bắt buộc')
            ->assertDontSee('Kỹ năng chưa tìm thấy nghĩa là')
            ->assertDontSee('60% ngữ nghĩa + 40% kỹ năng')
            ->assertDontSee('CV snapshot revision');
        $id = $this->application->public_id;
        $fragment = $this->getJson(route('recruiter.evaluation-status', $id))
            ->assertOk()->json('fragments.evaluation-'.$id);
        $this->assertSame(3, substr_count($fragment, 'role="progressbar"'));
        $this->assertStringNotContainsString('CV snapshot revision', $fragment);
        $this->get(route('recruiter.applications'))->assertOk()->assertSee('88,00/100');
        $this->get(route('recruiter.applications', ['sort' => 'score', 'ai_status' => 'completed']))
            ->assertOk()->assertSee('88,00/100');
        $this->get(route('recruiter.applications', ['ai_status' => 'not_evaluated']))
            ->assertOk()->assertDontSee('88,00/100');
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/api/chat'));
    }

    public function test_snapshot_fallback_preserves_historical_revision_and_job_version(): void
    {
        config(['ai.ocr.enabled' => true]);
        $scan = $this->pdf([null])->getContent();
        Storage::disk('local')->put($this->application->resume_snapshot_path, $scan);
        $this->application->forceFill([
            'resume_snapshot_hash' => hash('sha256', $scan),
            'resume_snapshot_size' => strlen($scan),
        ])->save();
        $this->mock(AICvOcrService::class)->shouldReceive('readPages')->once()
            ->with($scan, [1], 1)->andReturn([1 => 'Kỹ năng PHP và Laravel. Backend Developer.']);
        $revision = $this->application->resumeRevisionQuery()->firstOrFail();
        $revision->forceFill(['analysis_result' => null, 'parsing_status' => 'pending'])->save();
        $original = $revision->getAttributes();
        $resume = $this->application->resume;
        app(CandidateResumeService::class)->upload($this->candidate, $this->pdf('Java unrelated new CV'), $resume->public_id);
        $newVersion = $this->application->jobVersion->replicate();
        $newVersion->forceFill(['version_number' => 2])->save();
        $job = $this->application->job;
        // Tin hiện đã đóng vẫn phải đánh giá được phiên bản lúc ứng tuyển.
        $job->forceFill(['status' => 'closed', 'published_version_id' => $newVersion->id])->save();
        $evaluation = $this->requestEvaluation();
        $this->assertSame('completed', $this->process($evaluation));
        $this->assertSame('100.00', $evaluation->fresh()->skill_score);
        $this->assertNotSame($newVersion->id, $evaluation->fresh()->job_version_id);
        $this->assertSame($original, $revision->fresh()->getAttributes());
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/chat'));
        $this->assertSame($this->application->resume_snapshot_hash,
            hash_file('sha256', Storage::disk('local')->path($this->application->resume_snapshot_path)));
    }

    public function test_duplicate_requests_retry_and_stale_tokens_are_safe(): void
    {
        $evaluation = $this->requestEvaluation();
        $this->travel(2)->minutes();
        $this->assertSame($evaluation->id, $this->requestEvaluation()->id);
        Queue::assertPushed(AIEvaluateApplicationJob::class, 1);
        $this->assertSame('obsolete', app(AIApplicationEvaluationService::class)
            ->process($evaluation->id, 'old-token', $this->owner->id));
        $this->fakeOllama(true);
        try {
            $this->process($evaluation);
            $this->fail('Expected retryable embedding failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Application AI evaluation temporarily unavailable.', $exception->getMessage());
        }
        $this->assertSame('pending', $evaluation->fresh()->evaluation_status->value);
        $this->fakeOllama();
        $this->assertSame('completed', $this->process($evaluation));
        $this->assertSame(2, $evaluation->fresh()->attempt_count);
        config(['ai.embedding.preprocessing_version' => 'changed-for-test']);
        $this->assertSame('stale', app(AIApplicationEvaluationService::class)
            ->summaries($this->owner, [$this->application])[$this->application->id]['state']);
        $new = $this->requestEvaluation();
        $this->assertNotSame($evaluation->id, $new->id);
        config(['ai.embedding.preprocessing_version' => 'changed-again']);
        $this->assertSame('failed', $this->process($new));
        $this->assertSame('stale_inputs', $new->fresh()->error_code);
    }

    public function test_only_owner_can_request_or_read_private_evaluation(): void
    {
        $url = route('recruiter.application-evaluate', $this->application->public_id);
        $this->loginDemoUser(UserRole::Recruiter);
        $this->flushSession();
        $this->post($url)->assertNotFound();
        foreach ([UserRole::Candidate, UserRole::Admin] as $role) {
            $this->flushSession();
            $this->loginDemoUser($role);
            $this->post($url)->assertForbidden();
        }
        $this->assertSame(0, ApplicationAiEvaluation::count());
        $this->flushSession();
        $this->actingAs($this->owner);
        $evaluation = $this->requestEvaluation();
        $this->owner->forceFill(['status' => 'locked'])->save();
        $this->assertSame('failed', $this->process($evaluation));
        $this->assertNull($evaluation->fresh()->score);
    }

    public function test_bad_snapshot_or_missing_analysis_never_creates_fake_scores(): void
    {
        $evaluation = $this->requestEvaluation();
        Storage::disk('local')->put($this->application->resume_snapshot_path, 'not a PDF');
        $this->assertSame('failed', $this->process($evaluation));
        $this->assertSame('invalid_application_snapshot', $evaluation->fresh()->error_code);
        $this->assertNull($evaluation->fresh()->score);
        $this->assertSame('applied', $this->application->fresh()->status->value);
        $this->get(route('recruiter.application-detail', ['id' => $this->application->public_id]))
            ->assertOk()->assertSee('Đánh giá thất bại')->assertDontSee('0,00/100');
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/api/embed'));
        $this->application->jobVersion->forceFill(['ai_analysis_result' => null, 'ai_analysis_status' => 'pending'])->save();
        $missing = $this->requestEvaluation();
        $this->assertSame('failed', $this->process($missing));
        $this->assertSame('historical_job_analysis_missing', $missing->fresh()->error_code);
        $this->assertNull($missing->fresh()->score);
    }
}
