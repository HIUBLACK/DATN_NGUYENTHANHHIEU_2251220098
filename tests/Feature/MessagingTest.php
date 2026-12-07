<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Application;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\CandidateApplicationService;
use App\Services\CandidateResumeService;
use App\Services\MessageService;
use App\Services\RecruiterJobService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\AuthenticatedDemoTestCase;
use Tests\Support\JobFixtures;
use Tests\Support\PdfFixtures;

class MessagingTest extends AuthenticatedDemoTestCase
{
    use JobFixtures, PdfFixtures;

    private User $candidate;

    private User $recruiter;

    private Application $application;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
        $this->candidate = auth()->user();
        $this->loginDemoUser(UserRole::Recruiter);
        $this->recruiter = auth()->user();
        $this->recruiter->forceFill(['ai_evaluation_enabled' => false])->save();
        $this->companyFixture($this->recruiter->id);
        $this->application = $this->applicationFixture();
        $this->asUser($this->candidate);
    }

    private function applicationFixture(): Application
    {
        $job = app(RecruiterJobService::class)->create($this->recruiter, $this->completeInput());
        $version = $this->publishFixture($job);
        $resume = app(CandidateResumeService::class)->upload($this->candidate, $this->pdf('PHP developer'));

        return app(CandidateApplicationService::class)->apply($this->candidate, $job->id, [
            'resume' => $resume->public_id, 'job_version_id' => $version->id, 'attempt_no' => 1,
        ]);
    }

    private function asUser(User $user): void
    {
        $this->flushSession();
        $this->actingAs($user->fresh());
    }

    private function conversation(): Conversation
    {
        return app(MessageService::class)->start($this->candidate, $this->application->public_id);
    }

    private function payload(string $content): array
    {
        return ['client_message_id' => (string) Str::uuid(), 'content' => $content];
    }

    public function test_both_participants_open_the_same_conversation_and_see_inbox_links(): void
    {
        $this->get(route('candidate.application-detail', $this->application->public_id))->assertOk()->assertSee('Nhắn tin');
        $this->post(route('candidate.messages.start', $this->application->public_id))->assertStatus(303);
        $conversation = Conversation::sole();
        $this->assertSame($this->application->id, $conversation->application_id);
        $this->assertSame($this->recruiter->id, $conversation->recruiter_id);
        $this->get(route('candidate.messages', ['conversation' => $conversation->id]))
            ->assertOk()
            ->assertSee('candidate-messaging-page')
            ->assertSee('css/messaging.css')
            ->assertSee('data-messaging-thread')
            ->assertSee($this->recruiter->name)
            ->assertSee($this->application->jobVersion->title);
        $this->asUser($this->recruiter);
        $this->post(route('recruiter.messages.start', $this->application->public_id))
            ->assertRedirect(route('recruiter.messages', ['conversation' => $conversation->id]));
        $this->assertSame(1, Conversation::count());
        $this->get(route('recruiter.messages', ['conversation' => $conversation->id]))
            ->assertOk()->assertSee('Gửi tin nhắn')->assertSee($this->application->jobVersion->title);
    }

    public function test_history_is_paginated_in_order_and_active_conversations_sort_first(): void
    {
        $conversation = $this->conversation();
        $other = app(MessageService::class)->start($this->candidate, $this->applicationFixture()->public_id);
        $service = app(MessageService::class);
        for ($index = 1; $index <= 32; $index++) {
            $service->send($this->candidate, $conversation, (string) Str::uuid(), "Tin nhắn $index");
        }
        $this->asUser($this->recruiter);
        $response = $this->getJson(route('recruiter.messages.updates', [$conversation->id, 'after_id' => 0]))
            ->assertOk()->assertJsonCount(30, 'messages')->assertJsonPath('has_more', true)
            ->assertJsonPath('messages.0.content', 'Tin nhắn 1');
        $this->getJson(route('recruiter.messages.updates', [$conversation->id, 'after_id' => $response->json('messages.29.id')]))
            ->assertOk()->assertJsonCount(2, 'messages')->assertJsonPath('messages.1.content', 'Tin nhắn 32');
        $page = $this->get(route('recruiter.messages', ['conversation' => $conversation->id]))->assertOk();
        $page->assertViewHas('conversations', fn ($items) => $items->pluck('id')->all() === [$conversation->id, $other->id]);
        $before = $page->viewData('history')['before_id'];
        $this->getJson(route('recruiter.messages.history', [$conversation->id, 'before_id' => $before]))
            ->assertOk()->assertJsonCount(2, 'messages')->assertJsonPath('messages.1.content', 'Tin nhắn 2');
    }

    public function test_every_endpoint_checks_owner_role_and_closed_or_locked_participants(): void
    {
        $conversation = $this->conversation();
        $this->flushSession();
        $this->loginDemoUser(UserRole::Candidate);
        $this->postJson(route('candidate.messages.start', $this->application->public_id))->assertNotFound();
        $this->getJson(route('candidate.messages.updates', [$conversation->id, 'after_id' => 0]))->assertNotFound();
        $this->getJson(route('candidate.messages.history', [$conversation->id, 'before_id' => 1]))->assertNotFound();
        $this->postJson(route('candidate.messages.send', $conversation->id), $this->payload('Ngoài quyền'))->assertNotFound();
        $this->postJson(route('candidate.messages.mark-read', $conversation->id), ['through_id' => 1])->assertNotFound();
        $this->getJson(route('candidate.messages.unread'))->assertJsonPath('unread_count', 0);
        $this->flushSession();
        $this->loginDemoUser(UserRole::Admin);
        $this->getJson(route('recruiter.messages.updates', [$conversation->id, 'after_id' => 0]))->assertForbidden();
        $this->recruiter->forceFill(['status' => 'locked'])->save();
        $this->asUser($this->candidate);
        $this->getJson(route('candidate.messages.updates', [$conversation->id, 'after_id' => 0]))
            ->assertOk()->assertJsonPath('can_send', false);
        $this->postJson(route('candidate.messages.send', $conversation->id), $this->payload('Không gửi khi đối phương bị khóa'))->assertForbidden();
        $this->asUser($this->recruiter);
        $this->getJson(route('recruiter.messages.unread'))->assertForbidden();
        $this->recruiter->forceFill(['status' => 'active'])->save();
        $this->application->forceFill(['status' => 'rejected'])->save();
        $this->asUser($this->candidate);
        $this->post(route('candidate.messages.start', $this->application->public_id))->assertStatus(303);
        $this->postJson(route('candidate.messages.send', $conversation->id), $this->payload('Hồ sơ đã kết thúc'))->assertForbidden();
        $this->flushSession();
        $this->loginDemoUser(UserRole::Recruiter);
        $this->application->job->company->forceFill(['recruiter_id' => auth()->id()])->save();
        $this->getJson(route('recruiter.messages.updates', [$conversation->id, 'after_id' => 0]))->assertNotFound();
        $this->asUser($this->recruiter);
        $this->getJson(route('recruiter.messages.updates', [$conversation->id, 'after_id' => 0]))->assertNotFound();
    }

    public function test_unread_marks_only_received_messages_through_visible_id_and_escapes_xss(): void
    {
        $conversation = $this->conversation();
        $send = route('candidate.messages.send', $conversation->id);
        $first = $this->postJson($send, $this->payload('<script>alert(1)</script>') + ['sender_id' => $this->recruiter->id])
            ->assertCreated()->assertJsonPath('message.mine', true)->json('message.id');
        $this->postJson($send, $this->payload('Tin đến sau'))->assertCreated();
        $this->postJson(route('candidate.messages.mark-read', $conversation->id), ['through_id' => $first])
            ->assertJsonPath('unread_count', 0);
        $this->assertNull(Message::findOrFail($first)->read_at);
        $this->asUser($this->recruiter);
        $this->getJson(route('recruiter.messages.unread'))->assertJsonPath('unread_count', 2);
        $this->postJson(route('recruiter.messages.mark-read', $conversation->id), ['through_id' => 99999])->assertNotFound();
        $this->get(route('recruiter.messages', ['conversation' => $conversation->id]))->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->postJson(route('recruiter.messages.mark-read', $conversation->id), ['through_id' => $first])
            ->assertJsonPath('unread_count', 1);
        $readAt = Message::findOrFail($first)->getRawOriginal('read_at');
        $this->assertNotNull($readAt);
        $this->postJson(route('recruiter.messages.mark-read', $conversation->id), ['through_id' => $first])->assertOk();
        $this->assertSame($readAt, Message::findOrFail($first)->getRawOriginal('read_at'));
    }

    public function test_retry_is_idempotent_and_send_is_validated_and_throttled(): void
    {
        $conversation = $this->conversation();
        $url = route('candidate.messages.send', $conversation->id);
        $this->postJson($url, $this->payload(str_repeat('a', 2001)))->assertUnprocessable();
        $this->postJson($url, $this->payload("\u{200B}"))->assertUnprocessable();
        $payload = $this->payload('Tin nhắn có thể gửi lại');
        $id = $this->postJson($url, $payload)->assertCreated()->json('message.id');
        $time = $conversation->fresh()->getRawOriginal('last_message_at');
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('message.id', $id);
        $this->postJson($url, array_replace($payload, ['content' => 'Khác nội dung']))->assertConflict();
        for ($index = 5; $index < 30; $index++) {
            $this->postJson($url, $payload)->assertOk();
        }
        $this->postJson($url, $payload)->assertTooManyRequests();
        $this->assertSame(1, Message::count());
        $this->assertSame($time, $conversation->fresh()->getRawOriginal('last_message_at'));
    }
}
