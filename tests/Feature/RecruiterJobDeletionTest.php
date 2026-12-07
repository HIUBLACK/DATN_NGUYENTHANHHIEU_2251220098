<?php

namespace Tests\Feature;

use App\Enums\JobReviewStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\ApplicationAiEvaluation;
use App\Models\Job;
use App\Models\User;
use App\Services\AIJobAnalysisService;
use App\Services\AIOllamaService;
use App\Services\CandidateApplicationService;
use App\Services\CandidateResumeService;
use App\Services\MessageService;
use App\Services\PublicJobService;
use App\Services\RecruiterApplicationService;
use App\Services\RecruiterJobService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\AuthenticatedDemoTestCase;
use Tests\Support\JobFixtures;
use Tests\Support\PdfFixtures;

class RecruiterJobDeletionTest extends AuthenticatedDemoTestCase
{
    use JobFixtures, PdfFixtures;

    protected UserRole $demoRole = UserRole::Recruiter;

    private function jobToken(Job $job): array
    {
        return ['job_updated_at' => $job->getRawOriginal('updated_at')];
    }

    private function switchUser(User $user): void
    {
        $this->flushSession();
        $this->actingAs($user->fresh());
    }

    public function test_recovery_window_is_exact_and_only_a_new_deletion_restarts_it(): void
    {
        $owner = auth()->user();
        $this->companyFixture($owner->id);
        $job = app(RecruiterJobService::class)->create($owner, ['title' => 'Tin có thời hạn khôi phục']);
        $delete = route('recruiter.job-delete', $job->id);
        $restore = route('recruiter.job-restore', $job->id);
        $list = route('recruiter.jobs', ['visibility' => 'deleted']);
        $start = now('UTC')->toImmutable()->setMicrosecond(123456);

        try {
            $this->travelTo($start);
            $token = $this->jobToken($job);
            $this->get(route('recruiter.jobs'))->assertOk()->assertSee('trong 30 ngày kể từ lúc xóa');
            $this->delete($delete, $token)->assertSessionHasNoErrors();
            $this->get($list)->assertOk()->assertSee('Còn 30 ngày để khôi phục');
            $firstDeletion = $job->fresh()->getRawOriginal('deleted_at');

            $this->travelTo($start->addDays(30)->subMicrosecond());
            $this->delete($delete, $token)->assertSessionHasNoErrors();
            $this->assertSame($firstDeletion, $job->fresh()->getRawOriginal('deleted_at'));
            $this->get($list)->assertOk()->assertSee('Sắp hết hạn · Còn 1 ngày');
            $this->post($restore, $this->jobToken($job->fresh()))->assertSessionHasNoErrors();
            $this->assertNull($job->fresh()->deleted_at);

            $secondDeletion = $start->addDays(30)->addSecond();
            $this->travelTo($secondDeletion);
            $this->delete($delete, $this->jobToken($job->fresh()))->assertSessionHasNoErrors();
            $this->assertSame($secondDeletion->format('Y-m-d H:i:s.u'), $job->fresh()->getRawOriginal('deleted_at'));
            $this->get($list)->assertOk()->assertSee('Còn 30 ngày để khôi phục');

            $expiry = $secondDeletion->addDays(30);
            foreach ([$expiry, $expiry->addMicrosecond()] as $time) {
                $this->travelTo($time);
                $this->get($list)->assertOk()->assertViewHas('jobs', fn ($page) => $page->total() === 0);
                $this->postJson($restore, $this->jobToken($job->fresh()))->assertForbidden();
            }
            $this->get(route('recruiter.job-detail', $job->id))->assertOk()->assertSee('Tin có thời hạn khôi phục')
                ->assertDontSee($restore);
            $this->assertSame(1, $job->versions()->count());

            $this->flushSession();
            $this->loginDemoUser(UserRole::Admin);
            $this->get(route('admin.jobs.show', ['id' => $job->id]))->assertOk()->assertSee('Tin có thời hạn khôi phục');
        } finally {
            $this->travelBack();
        }
    }

    public function test_pending_delete_archives_submission_and_restore_can_send_a_new_version(): void
    {
        $owner = auth()->user();
        $this->companyFixture($owner->id);
        $jobs = app(RecruiterJobService::class);
        $input = $this->completeInput();
        $job = $jobs->saveForReview($owner, $input)->fresh();
        $version = $jobs->latest($job);
        $token = $this->jobToken($job);
        $decision = $token + ['updated_at' => $version->getRawOriginal('updated_at')];

        $this->get(route('recruiter.jobs'))->assertOk()->assertSee('Xác nhận xóa');
        $this->delete(route('recruiter.job-delete', $job->id), $token)->assertRedirect(route('recruiter.jobs'));
        $this->delete(route('recruiter.job-delete', $job->id), $token)->assertRedirect();
        $this->assertSame(1, $job->activityLogs()->where('action', 'job.delete')->count());
        $this->assertSame($owner->id, $job->activityLogs()->where('action', 'job.delete')->firstOrFail()->actor_id);
        $this->assertSame(JobReviewStatus::Cancelled, $version->fresh()->review_status);
        $this->assertSame($version->getRawOriginal('submitted_at'), $version->fresh()->getRawOriginal('submitted_at'));
        $this->assertNull($version->fresh()->pending_slot);
        $this->assertNull($version->fresh()->reviewed_at);
        $this->get(route('recruiter.jobs'))->assertOk()->assertDontSee($version->title);
        $this->get(route('recruiter.jobs', ['visibility' => 'deleted', 'q' => 'Published']))
            ->assertOk()->assertSee($version->title)->assertSee('Khôi phục')->assertDontSee('Xác nhận xóa');
        $this->get(route('recruiter.job-edit', $job->id))->assertForbidden();

        $this->flushSession();
        $this->loginDemoUser(UserRole::Admin);
        $this->get(route('admin.jobs.queue'))->assertOk()->assertDontSee($version->title);
        $this->postJson(route('admin.moderation.decide', [$version->id, 'approve']), $decision)
            ->assertUnprocessable()->assertJsonValidationErrors('moderation');
        $this->assertNull($version->moderationLog()->first());

        $this->switchUser($owner);
        $this->post(route('recruiter.job-restore', $job->id), $this->jobToken($job->fresh()))->assertRedirect();
        $restored = $job->fresh();
        $this->assertSame(JobStatus::Draft, $restored->status);
        $this->assertNull($restored->deleted_at);
        $this->assertNull($restored->published_version_id);
        $this->assertNull($jobs->reviewBaseline($restored)['savedValues']);
        $this->deleteJson(route('recruiter.job-delete', $job->id), $token)->assertUnprocessable();
        $jobs->saveForReview($owner, $input + [
            'version_id' => $version->id,
            'updated_at' => $version->fresh()->getRawOriginal('updated_at'),
        ], $job->id);
        $this->assertSame(JobReviewStatus::Cancelled, $version->fresh()->review_status);
        $this->assertSame(JobReviewStatus::Pending, $jobs->latest($job)->review_status);
        $this->assertSame(2, $job->versions()->count());
    }

    public function test_owner_lock_company_lock_and_original_deleting_actor_are_enforced(): void
    {
        $owner = auth()->user();
        $company = $this->companyFixture($owner->id);
        $job = app(RecruiterJobService::class)->create($owner, ['title' => 'Owner job']);
        $token = $this->jobToken($job);
        $url = route('recruiter.job-delete', $job->id);
        $restore = route('recruiter.job-restore', $job->id);

        $this->loginDemoUser(UserRole::Recruiter);
        $other = auth()->user();
        $this->deleteJson($url, $token)->assertNotFound();
        $this->switchUser($owner);
        $job->forceFill(['status' => JobStatus::Blocked, 'status_before_block' => JobStatus::Draft])->save();
        $this->deleteJson($url, $this->jobToken($job))->assertForbidden();
        $job->forceFill(['status' => JobStatus::Draft, 'status_before_block' => null])->save();
        $owner->forceFill(['status' => 'locked'])->save();
        $this->deleteJson($url, $this->jobToken($job))->assertForbidden();
        $owner->forceFill(['status' => 'active'])->save();
        $this->switchUser($owner);

        $this->delete($url, $this->jobToken($job))->assertRedirect();
        $token = $this->jobToken($job->fresh());
        $company->forceFill(['status' => 'locked'])->save();
        $this->postJson($restore, $token)->assertForbidden();
        $company->forceFill(['status' => 'active', 'recruiter_id' => $other->id])->save();
        $this->switchUser($other);
        $this->postJson($restore, $token)->assertForbidden();
        $this->assertNotNull($job->fresh()->deleted_at);
    }

    public function test_public_access_closes_but_existing_application_snapshot_evaluation_and_chat_survive(): void
    {
        Storage::fake('local');
        Queue::fake();
        $owner = auth()->user();
        $owner->forceFill(['ai_evaluation_enabled' => false])->save();
        $this->companyFixture($owner->id);
        $job = app(RecruiterJobService::class)->create($owner, $this->completeInput());
        $version = $this->publishFixture($job);
        $expiresAt = $job->getRawOriginal('expires_at');
        $this->loginDemoUser(UserRole::Candidate);
        $candidate = auth()->user();
        $resume = app(CandidateResumeService::class)->upload($candidate, $this->pdf('PHP developer'));
        $input = ['resume' => $resume->public_id, 'job_version_id' => $version->id, 'attempt_no' => 1, 'confirmation' => '1'];
        $application = app(CandidateApplicationService::class)->apply($candidate, $job->id, $input);
        $historyIds = $application->statusHistories()->pluck('id')->all();
        app(RecruiterApplicationService::class)->saveNote($owner, $application->public_id, ['content' => 'Ghi chú nội bộ']);
        $evaluation = new ApplicationAiEvaluation;
        $evaluation->forceFill([
            'application_id' => $application->id,
            'job_id' => $job->id,
            'job_version_id' => $version->id,
            'resume_snapshot_hash' => $application->resume_snapshot_hash,
            'model_version' => 'fixture',
            'formula_version' => 'v1',
        ])->save();
        $messages = app(MessageService::class);
        $conversation = $messages->start($candidate, $application->public_id);
        $message = $messages->send($candidate, $conversation, (string) Str::uuid(), 'Tin nhắn đã lưu');
        $this->post(route('candidate.save', $job->id), ['saved' => 1])->assertSessionHasNoErrors();
        $this->get(route('jobs.show', $job->id))->assertOk();

        $this->switchUser($owner);
        $this->delete(route('recruiter.job-delete', $job->id), $this->jobToken($job))->assertRedirect();
        $this->get(route('recruiter.job-detail', [$job->id, 'tab' => 'applications']))->assertOk();
        $this->get(route('recruiter.application-detail', ['id' => $application->public_id]))->assertOk();

        $this->switchUser($candidate);
        $this->get(route('jobs.show', $job->id))->assertNotFound();
        $this->assertFalse(app(PublicJobService::class)->query()->whereKey($job->id)->exists());
        $this->get(route('candidate.saved'))->assertOk()->assertSee('Công việc không khả dụng')
            ->assertViewHas('savedJobs', fn ($savedJobs) => $savedJobs->first()['card'] === null);
        $this->postJson(route('candidate.apply', $job->id), $input)->assertUnprocessable()
            ->assertJsonValidationErrors('application');
        $this->assertSame(1, $job->applications()->count());
        $this->get(route('candidate.application-detail', $application->public_id))->assertOk()->assertSee($version->title);
        $this->get(route('candidate.snapshot', $application->public_id))->assertOk();
        Storage::disk('local')->assertExists($application->resume_snapshot_path);
        $this->assertSame('Ghi chú nội bộ', $application->notes()->firstOrFail()->content);
        $this->assertSame($historyIds, $application->statusHistories()->pluck('id')->all());
        $this->assertSame($application->resume_snapshot_hash, $evaluation->fresh()->resume_snapshot_hash);
        $this->getJson(route('candidate.messages.updates', [$conversation->id, 'after_id' => 0]))
            ->assertOk()->assertJsonPath('messages.0.content', $message->content);

        $this->switchUser($owner);
        $this->post(route('recruiter.job-restore', $job->id), $this->jobToken($job->fresh()))->assertRedirect();
        $restored = $job->fresh();
        $this->assertSame(JobStatus::Paused, $restored->status);
        $this->assertSame($version->id, $restored->published_version_id);
        $this->assertSame($expiresAt, $restored->getRawOriginal('expires_at'));
        $this->assertSame(JobReviewStatus::Approved, $version->fresh()->review_status);
        $this->assertFalse(app(PublicJobService::class)->query()->whereKey($job->id)->exists());
    }

    public function test_delete_invalidates_inflight_analysis_and_prevents_stale_worker_writes(): void
    {
        Queue::fake();
        $owner = auth()->user();
        $this->companyFixture($owner->id);
        $jobs = app(RecruiterJobService::class);
        $job = $jobs->create($owner, $this->completeInput());
        $version = $this->publishFixture($job);
        $analysis = app(AIJobAnalysisService::class);
        $analysis->enqueue($version->id);
        $token = $version->fresh()->ai_processing_token;
        $this->assertNotNull($token);

        config(['ai.base_url' => 'http://127.0.0.1:11434']);
        Http::preventStrayRequests();
        Http::fake(function () use ($jobs, $owner, $job, $version) {
            $this->assertSame('processing', $version->fresh()->ai_analysis_status);
            $jobs->delete($owner, $job->id, $job->getRawOriginal('updated_at'));
            $result = array_fill_keys(array_keys(AIOllamaService::JOB_SECTIONS), []);
            $skill = $version->skills->firstOrFail()->name;
            $result['preferred_skills'] = [['text' => $skill, 'evidence' => $skill]];

            return Http::response(['done' => true, 'message' => ['content' => json_encode($result)]]);
        });

        $this->assertSame('superseded', $analysis->process($version->id, $token));
        $this->assertSame('ineligible', $analysis->process($version->id, $token));
        Http::assertSentCount(1);
        $analysis->queueFailed($version->id, $token);
        $analysis->enqueue($version->id);
        $this->assertNull($version->fresh()->ai_processing_token);
        $this->assertSame('job_deleted', $version->fresh()->ai_error_code);
        $this->assertNull($version->fresh()->ai_analysis_result);
        $this->assertSame($version->id, $job->fresh()->published_version_id);
    }
}
