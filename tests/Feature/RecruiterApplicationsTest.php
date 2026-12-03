<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Application;
use App\Models\ApplicationAiEvaluation;
use App\Models\User;
use App\Services\CandidateApplicationService;
use App\Services\CandidateResumeService;
use App\Services\MessageService;
use App\Services\RecruiterApplicationService;
use App\Services\RecruiterDashboardService;
use App\Services\RecruiterJobService;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\AuthenticatedDemoTestCase;
use Tests\Support\JobFixtures;
use Tests\Support\PdfFixtures;

class RecruiterApplicationsTest extends AuthenticatedDemoTestCase
{
    use JobFixtures;
    use PdfFixtures;

    private User $owner;

    private User $candidate;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();
        // Run afterCommit at the service boundary, keeping the outer test transaction isolated.
        $connection = DB::connection();
        $manager = new DatabaseTransactionsManager([$connection->getName()]);
        $this->app->instance('db.transactions', $manager);
        $connection->setTransactionManager($manager);
        $manager->begin($connection->getName(), 1);
        Storage::fake('local');
        Queue::fake();
        $this->candidate = auth()->user();
        $this->owner = new User;
        $this->owner->forceFill([
            'name' => 'Recruiter owner', 'email' => Str::uuid().'@test.invalid',
            'password' => 'Password123', 'role' => 'recruiter', 'status' => 'active',
            'ai_evaluation_enabled' => false,
        ])->save();
        $this->companyFixture($this->owner->id);
        $job = app(RecruiterJobService::class)->create($this->owner, $this->completeInput());
        $this->publishFixture($job);
        $resume = app(CandidateResumeService::class)->upload($this->candidate, $this->pdf('Original snapshot'));
        $this->application = app(CandidateApplicationService::class)->apply($this->candidate, $job->id, [
            'resume' => $resume->public_id, 'job_version_id' => $job->published_version_id, 'attempt_no' => 1,
        ]);
        $this->candidate->notifications()->delete();
        Queue::fake();
        $this->flushSession();
        $this->actingAs($this->owner);
    }

    private function statusInput(string $status): array
    {
        $this->application->refresh();

        return [
            'status' => $status, 'expected_status' => $this->application->status->value,
            'updated_at' => $this->application->updated_at->format('Y-m-d H:i:s.u'),
        ];
    }

    private function change(string $status)
    {
        return $this->post(route('recruiter.application-status', $this->application->public_id), $this->statusInput($status));
    }

    private function archiveInput(): array
    {
        return ['updated_at' => $this->application->fresh()->getRawOriginal('updated_at')];
    }

    public function test_archive_expires_at_thirty_days_and_restore_then_archive_restarts_the_window(): void
    {
        $this->application->forceFill(['status' => 'hired'])->save();
        $id = $this->application->public_id;
        $archive = route('recruiter.application-archive', $id);
        $restore = route('recruiter.application-restore', $id);
        $list = route('recruiter.applications', ['visibility' => 'archived']);
        $start = now('UTC')->toImmutable()->setMicrosecond(654321);

        try {
            $this->travelTo($start);
            $this->get(route('recruiter.applications'))->assertOk()->assertSee('trong 30 ngày kể từ lúc lưu trữ');
            $token = $this->archiveInput();
            $this->post($archive, $token)->assertSessionHasNoErrors();
            $firstArchive = $this->application->fresh()->getRawOriginal('recruiter_archived_at');

            $this->travelTo($start->addDays(30)->subMicrosecond());
            $this->post($archive, $token)->assertSessionHasNoErrors();
            $this->assertSame($firstArchive, $this->application->fresh()->getRawOriginal('recruiter_archived_at'));
            $this->get($list)->assertOk()->assertSee('Sắp hết hạn · Còn 1 ngày');
            $this->post($restore, $this->archiveInput())->assertSessionHasNoErrors();
            $this->assertNull($this->application->fresh()->recruiter_archived_at);

            $secondArchive = $start->addDays(30)->addSecond();
            $this->travelTo($secondArchive);
            $this->post($archive, $this->archiveInput())->assertSessionHasNoErrors();
            $this->assertSame($secondArchive->format('Y-m-d H:i:s.u'), $this->application->fresh()->getRawOriginal('recruiter_archived_at'));
            $this->get($list)->assertOk()->assertSee('Còn 30 ngày để khôi phục');

            $expiry = $secondArchive->addDays(30);
            foreach ([$expiry, $expiry->addMicrosecond()] as $time) {
                $this->travelTo($time);
                $this->get($list)->assertOk()->assertViewHas('applications', fn ($page) => $page->total() === 0);
                $this->postJson($restore, $this->archiveInput())->assertForbidden();
            }
            $this->get(route('recruiter.job-detail', [
                'job' => $this->application->job_id, 'tab' => 'applications', 'visibility' => 'archived',
            ]))->assertOk()->assertViewHas('applications', fn ($page) => $page->total() === 0);
            $this->get(route('recruiter.application-detail', ['id' => $id]))->assertOk();

            $this->flushSession();
            $this->actingAs($this->candidate);
            $this->get(route('candidate.application-detail', $id))->assertOk();
            $this->get(route('candidate.snapshot', $id))->assertOk();

            $this->flushSession();
            $this->loginDemoUser(UserRole::Admin);
            $this->get(route('admin.applications.show', ['id' => $id]))->assertOk();
            $this->assertSame('hired', $this->application->fresh()->status->value);
        } finally {
            $this->travelBack();
        }
    }

    public function test_archive_and_restore_allow_only_final_statuses_and_are_idempotent(): void
    {
        Mail::fake();
        $id = $this->application->public_id;
        $archive = route('recruiter.application-archive', $id);
        $restore = route('recruiter.application-restore', $id);
        foreach (['applied', 'reviewing', 'interview'] as $status) {
            $this->application->forceFill(['status' => $status])->save();
            $this->postJson($archive, $this->archiveInput())->assertForbidden();
            $this->postJson($restore, $this->archiveInput())->assertForbidden();
        }
        foreach (['hired', 'rejected', 'withdrawn'] as $status) {
            $this->application->forceFill(['status' => $status, 'withdrawn_at' => $status === 'withdrawn' ? now() : null])->save();
            $archiveInput = $this->archiveInput();
            $this->post($archive, $archiveInput + ['status' => 'applied', 'recruiter_id' => $this->candidate->id])->assertSessionHasNoErrors();
            $archived = $this->application->fresh()->getRawOriginal('recruiter_archived_at');
            $this->assertNotNull($archived);
            $this->post($archive, $archiveInput)->assertSessionHasNoErrors();
            $this->assertSame($archived, $this->application->fresh()->getRawOriginal('recruiter_archived_at'));
            $restoreInput = $this->archiveInput();
            $this->post($restore, $restoreInput)->assertSessionHasNoErrors();
            $this->post($restore, $restoreInput)->assertSessionHasNoErrors();
            $this->assertNull($this->application->fresh()->recruiter_archived_at);
            $this->assertSame($status, $this->application->fresh()->status->value);
            $this->postJson($archive, $archiveInput)->assertUnprocessable()->assertJsonValidationErrors('archive');
        }
        $this->assertSame(1, $this->application->statusHistories()->count());
        $this->assertSame(0, $this->candidate->notifications()->count());
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_archive_endpoints_require_active_owner_and_active_company(): void
    {
        $this->application->forceFill(['status' => 'hired'])->save();
        $archive = route('recruiter.application-archive', $this->application->public_id);
        $restore = route('recruiter.application-restore', $this->application->public_id);
        $this->post($archive, $this->archiveInput())->assertSessionHasNoErrors();
        foreach ([UserRole::Candidate, UserRole::Admin, UserRole::Recruiter] as $role) {
            $this->flushSession();
            $this->loginDemoUser($role);
            $expected = $role === UserRole::Recruiter ? 404 : 403;
            $this->postJson($restore, $this->archiveInput())->assertStatus($expected);
        }
        $this->flushSession();
        $this->actingAs($this->owner);
        $company = $this->application->job->company;
        $company->forceFill(['status' => 'locked'])->save();
        $this->postJson($restore, $this->archiveInput())->assertNotFound();
        $company->forceFill(['status' => 'active'])->save();
        $this->owner->forceFill(['status' => 'locked'])->save();
        $this->postJson($restore, $this->archiveInput())->assertForbidden();
        $this->assertNotNull($this->application->fresh()->recruiter_archived_at);
    }

    public function test_archived_application_preserves_history_on_deleted_job_and_stays_out_of_default_lists(): void
    {
        Mail::fake();
        $service = app(RecruiterApplicationService::class);
        $job = $this->application->job;
        $id = $this->application->public_id;
        $messages = app(MessageService::class);
        $conversation = $messages->start($this->candidate, $id);
        $messages->send($this->candidate, $conversation, (string) Str::uuid(), 'Lịch sử trao đổi');
        $service->saveNote($this->owner, $id, ['content' => 'Ghi chú trước khi lưu trữ']);
        $this->change('rejected')->assertSessionHasNoErrors();
        $this->owner->forceFill(['ai_evaluation_enabled' => true, 'ai_screening_enabled' => true])->save();
        $evaluation = new ApplicationAiEvaluation;
        $evaluation->forceFill([
            'application_id' => $this->application->id,
            'job_id' => $job->id,
            'job_version_id' => $this->application->job_version_id,
            'resume_snapshot_hash' => $this->application->resume_snapshot_hash,
            'model_version' => 'archive-test',
            'formula_version' => 'v1',
            'evaluation_status' => 'completed',
            'score' => '74.00',
            'semantic_score' => '70.00',
            'skill_score' => '80.00',
            'matched_skills' => ['PHP'],
            'missing_skills' => [],
            'explanation' => 'Kết quả đã lưu',
            'evaluated_at' => now(),
        ])->save();
        app(RecruiterJobService::class)->delete($this->owner, $job->id, $job->fresh()->getRawOriginal('updated_at'));
        $dashboard = app(RecruiterDashboardService::class);
        $counts = $dashboard->data($this->owner)['dashboardCounts'];
        $historyIds = $this->application->statusHistories()->pluck('id')->all();
        $notifications = $this->candidate->notifications()->count();

        $this->post(route('recruiter.application-archive', $id), $this->archiveInput())->assertSessionHasNoErrors();
        $this->assertTrue($service->completeScreening($this->owner, $id, 0, fn (Application $record) => $record->id === $this->application->id));
        $this->assertSame($counts, $dashboard->data($this->owner)['dashboardCounts']);
        $this->assertSame($notifications, $this->candidate->notifications()->count());
        $this->assertSame($historyIds, $this->application->statusHistories()->pluck('id')->all());
        $this->assertSame('Ghi chú trước khi lưu trữ', $this->application->notes()->sole()->content);
        $this->assertSame($this->application->resume_snapshot_hash, $evaluation->fresh()->resume_snapshot_hash);
        $this->assertSame('74.00', $evaluation->fresh()->score);
        $this->get(route('recruiter.application-pdf', $id))->assertOk();
        $this->get(route('recruiter.application-detail', ['id' => $id, 'tab' => 'notes']))
            ->assertOk()->assertSee('Ghi chú trước khi lưu trữ');
        $list = route('recruiter.applications');
        $filters = ['visibility' => 'archived', 'status' => 'rejected', 'jobId' => $job->id, 'sort' => 'score'];
        $this->get($list)->assertOk()->assertViewHas('applications', fn ($page) => $page->total() === 0);
        $archived = $this->get(route('recruiter.applications', $filters))
            ->assertOk()->assertSee('Khôi phục')->assertViewHas('applications', fn ($page) => $page->total() === 1);
        $page = $archived->viewData('applications');
        $this->assertStringContainsString('visibility=archived', $page->url(2));
        $this->assertStringContainsString('status=rejected', $page->url(2));
        $this->get($page->url(2))->assertOk()->assertViewHas('applications', fn ($next) => $next->currentPage() === 2 && $next->isEmpty());
        $plan = DB::selectOne('EXPLAIN SELECT id FROM applications
            WHERE job_id = ? AND recruiter_archived_at IS NOT NULL ORDER BY applied_at DESC, id DESC LIMIT 15', [$job->id]);
        $this->assertContains('app_recruiter_archive_idx', explode(',', $plan->possible_keys));

        $jobTab = ['job' => $job->id, 'tab' => 'applications'];
        $this->get(route('recruiter.job-detail', $jobTab))
            ->assertOk()->assertViewHas('applications', fn ($page) => $page->total() === 0);
        $this->get(route('recruiter.job-detail', $jobTab + ['visibility' => 'archived']))
            ->assertOk()->assertViewHas('applications', fn ($page) => $page->total() === 1);
        $this->getJson(route('recruiter.evaluations-status', ['ids' => [$id]]))
            ->assertOk()->assertJsonStructure(['fragments' => ['evaluation-'.$id, 'application-status-'.$id]]);
        $this->get($list)->assertOk()->assertViewHas('applications', fn ($page) => $page->total() === 0);

        $this->flushSession();
        $this->actingAs($this->candidate);
        $this->get(route('candidate.application-detail', $id))->assertOk();
        $this->get(route('candidate.snapshot', $id))->assertOk();
        $this->getJson(route('candidate.messages.updates', [$conversation->id, 'after_id' => 0]))
            ->assertOk()->assertJsonPath('can_send', false)->assertJsonPath('messages.0.content', 'Lịch sử trao đổi');
        $this->flushSession();
        $this->loginDemoUser(UserRole::Admin);
        $this->get(route('admin.applications.show', ['id' => $id]))->assertOk();
    }

    public function test_owner_scope_filters_and_permissions(): void
    {
        $this->get(route('recruiter.applications', ['q' => $this->candidate->name, 'status' => 'applied', 'jobId' => $this->application->job_id]))
            ->assertOk()->assertSee($this->candidate->name)->assertSee('table-card-custom')->assertDontSee('hồ sơ minh họa');
        $this->get(route('recruiter.applications', ['status' => 'withdrawn']))->assertOk()->assertSee('Không có hồ sơ phù hợp.');
        $this->get(route('recruiter.application-detail', ['id' => $this->application->public_id]))->assertOk()->assertSee('recruiter-pdf');
        $this->flushSession();
        $this->loginDemoUser(UserRole::Recruiter);
        $this->get(route('recruiter.applications'))->assertOk()->assertViewHas('applications', fn ($applications) => $applications->total() === 0);
        $this->get(route('recruiter.application-detail', ['id' => $this->application->public_id]))->assertNotFound();
        $this->change('reviewing')->assertNotFound();
        $this->post(route('recruiter.application-note', $this->application->public_id), ['content' => 'Private'])->assertNotFound();
        $this->flushSession();
        $this->actingAs($this->candidate)->get(route('recruiter.applications'))->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->owner);
        DB::table('companies')->where('recruiter_id', $this->owner->id)->update(['status' => 'locked']);
        $this->change('reviewing')->assertNotFound();
        DB::table('companies')->where('recruiter_id', $this->owner->id)->update(['status' => 'active']);
        DB::table('users')->where('id', $this->owner->id)->update(['status' => 'locked']);
        $this->flushSession();
        $this->actingAs($this->owner->fresh());
        $this->postJson(route('recruiter.application-status', $this->application->public_id), $this->statusInput('reviewing'))->assertForbidden();
    }

    public function test_snapshot_is_private_and_unchanged_after_cv_replacement(): void
    {
        $snapshot = Storage::disk('local')->get($this->application->resume_snapshot_path);
        $resume = $this->application->resume;
        app(CandidateResumeService::class)->upload($this->candidate, $this->pdf('New current CV'), $resume->public_id);
        $url = route('recruiter.application-pdf', $this->application->public_id);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertStreamedContent($snapshot);
        $this->get($url.'?download=1')->assertOk()->assertDownload($this->application->resume_snapshot_filename)->assertStreamedContent($snapshot);
        $this->flushSession();
        $this->loginDemoUser(UserRole::Recruiter);
        $this->get($url)->assertNotFound();
        $this->flushSession();
        $this->actingAs($this->candidate)->get($url)->assertForbidden();
    }

    public function test_valid_transitions_record_recruiter_and_preserve_application_identity(): void
    {
        $version = $this->application->job_version_id;
        foreach (['reviewing', 'interview', 'hired'] as $status) {
            $this->change($status)->assertSessionHasNoErrors();
            $this->assertSame($status, $this->application->fresh()->status->value);
            $history = $this->application->statusHistories()->latest('id')->first();
            $this->assertSame($this->owner->id, $history->actor_id);
            $this->assertNotNull($history->created_at);
        }
        $this->assertSame(4, $this->application->statusHistories()->count());
        $this->assertSame($version, $this->application->fresh()->job_version_id);
        $this->assertSame(1, Application::count());
    }

    public function test_invalid_duplicate_stale_withdrawn_and_terminal_requests_are_blocked(): void
    {
        $this->change('hired')->assertSessionHasErrors('status');
        $stale = $this->statusInput('reviewing');
        $this->change('reviewing')->assertSessionHasNoErrors();
        $this->post(route('recruiter.application-status', $this->application->public_id), $stale)->assertSessionHasErrors('status');
        $this->post(route('recruiter.application-status', $this->application->public_id), array_replace($this->statusInput('interview'), ['updated_at' => 'old']))->assertSessionHasErrors('status');
        app(CandidateApplicationService::class)->withdraw($this->candidate, $this->application->public_id);
        $this->post(route('recruiter.application-status', $this->application->public_id), $stale)->assertForbidden();
        $this->get(route('recruiter.applications', ['status' => 'withdrawn']))->assertOk()->assertSee($this->candidate->name);
        foreach (['hired', 'rejected'] as $status) {
            DB::table('applications')->where('id', $this->application->id)->update(['status' => $status, 'withdrawn_at' => null]);
            $this->post(route('recruiter.application-status', $this->application->public_id), $stale)->assertForbidden();
        }
        $this->assertSame(3, $this->application->statusHistories()->count());
    }

    public function test_notes_validate_escape_edit_and_remain_hidden_from_candidate(): void
    {
        $url = route('recruiter.application-note', $this->application->public_id);
        $this->post($url, ['content' => str_repeat('x', 2001)])->assertSessionHasErrors('content');
        $this->post($url, ['content' => '<script>internalSecret()</script>'])->assertSessionHasNoErrors();
        $note = $this->application->notes()->firstOrFail();
        $this->get(route('recruiter.application-detail', ['id' => $this->application->public_id]))
            ->assertOk()->assertSee('&lt;script&gt;internalSecret()', false)->assertDontSee('<script>internalSecret()', false);
        $input = ['content' => 'Internal revised note', 'note_id' => $note->id, 'note_updated_at' => $note->updated_at->format('Y-m-d H:i:s.u')];
        $this->post($url, $input)->assertSessionHasNoErrors();
        $this->post($url, $input)->assertSessionHasErrors('content');
        $this->assertSame(1, $this->application->notes()->count());
        $this->assertSame(1, $this->application->statusHistories()->count());
        $this->flushSession();
        $this->actingAs($this->candidate)->get(route('candidate.application-detail', $this->application->public_id))
            ->assertOk()->assertDontSee('Internal revised note')->assertDontSee('internalSecret');
    }

    public function test_notifications_follow_commits_do_not_duplicate_and_mail_failure_keeps_status(): void
    {
        DB::beginTransaction();
        app(RecruiterApplicationService::class)->changeStatus($this->owner, $this->application->public_id, $this->statusInput('reviewing'));
        $this->assertSame(0, $this->candidate->notifications()->count());
        DB::rollBack();
        $this->assertSame('applied', $this->application->fresh()->status->value);
        $this->assertSame(1, $this->application->statusHistories()->count());
        Queue::assertNothingPushed();

        $this->change('reviewing')->assertSessionHasNoErrors();
        $this->assertSame(1, $this->candidate->notifications()->count());
        Queue::assertNothingPushed();
        $input = $this->statusInput('interview');
        // SMTP hiện gửi trực tiếp sau commit, không còn đẩy SendApplicationReceipt vào Queue.
        Mail::shouldReceive('mailer')->andReturnSelf();
        Mail::shouldReceive('send')->once()->andReturnNull();
        app(\Illuminate\Notifications\ChannelManager::class)->forgetDrivers();
        $this->post(route('recruiter.application-status', $this->application->public_id), $input)->assertSessionHasNoErrors();
        Queue::assertNothingPushed();
        $this->post(route('recruiter.application-status', $this->application->public_id), $input)->assertSessionHasErrors('status');
        $this->assertSame(2, $this->candidate->notifications()->count());
        Queue::assertNothingPushed();
        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException('SMTP unavailable'));
        $this->change('rejected')->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->application->fresh()->status->value);
        $this->assertSame(3, $this->candidate->notifications()->count());
        $this->flushSession();
        $this->actingAs($this->candidate)->get(route('candidate.notifications'))->assertOk()->assertSee('Từ chối');
    }
}
