<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Job;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MessageService
{
    private const PAGE_SIZE = 30;

    private function owned(User $actor): Builder
    {
        abort_unless($actor->status === UserStatus::Active
            && in_array($actor->role, [UserRole::Candidate, UserRole::Recruiter], true), 403);
        $query = Conversation::query()->whereHas('application.job.company', fn (Builder $company) => $company
            ->where('status', 'active')->whereColumn('companies.recruiter_id', 'conversations.recruiter_id'));

        return $actor->role === UserRole::Candidate
            ? $query->whereHas('application', fn (Builder $application) => $application->where('candidate_id', $actor->id))
            : $query->where('recruiter_id', $actor->id);
    }

    public function inbox(User $actor, ?int $id): array
    {
        $conversations = $this->owned($actor)->with(['application.candidate', 'application.jobVersion', 'recruiter'])
            ->withCount(['messages as unread_count' => fn (Builder $query) => $this->unreadMessages($query, $actor)])
            ->orderByDesc('last_message_at')->orderByDesc('id')->paginate(15);
        $current = $id === null ? null : $this->find($actor, $id);

        return [
            'conversations' => $conversations,
            'currentConversation' => $current,
            'history' => $current ? $this->history($current) : null,
            'canSendMessage' => $current && Gate::forUser($actor)->allows('send', $current),
        ];
    }

    public function find(User $actor, int $id): Conversation
    {
        $conversation = $this->owned($actor)->with([
            'application.candidate', 'application.job.company.recruiter', 'application.jobVersion', 'recruiter',
        ])->findOrFail($id);
        Gate::forUser($actor)->authorize('view', $conversation);

        return $conversation;
    }

    public function start(User $actor, string $applicationId): Conversation
    {
        $application = Application::where('public_id', $applicationId)
            ->with(['conversation', 'candidate', 'job.company.recruiter'])->firstOrFail();
        Gate::forUser($actor)->authorize('open', [Conversation::class, $application, $application->conversation]);

        return DB::transaction(function () use ($actor, $application) {
            [$locked, $user] = $this->lockApplication($application, $actor);
            $conversation = $locked->conversation()->lockForUpdate()->first();
            if ($conversation) {
                $conversation->setRelation('application', $locked);
            }
            Gate::forUser($user)->authorize('open', [Conversation::class, $locked, $conversation]);
            if ($conversation) {
                return $conversation;
            }

            // Khóa hồ sơ trước khi kiểm tra và tạo. UNIQUE bảo vệ nếu hai bên cùng mở.
            $conversation = new Conversation;
            $conversation->forceFill([
                'application_id' => $locked->id,
                'recruiter_id' => $locked->job->company->recruiter_id,
            ])->save();

            return $conversation;
        });
    }

    public function history(Conversation $conversation, ?int $before = null): array
    {
        $messages = $conversation->messages()
            ->when($before !== null, fn ($query) => $query->where('id', '<', $before))
            ->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();
        $hasMore = $messages->count() > self::PAGE_SIZE;
        $messages = $messages->take(self::PAGE_SIZE)->reverse()->values();

        return [
            'messages' => $messages,
            'before_id' => $hasMore ? (string) $messages->first()->id : null,
        ];
    }

    public function updates(Conversation $conversation, int $after): array
    {
        $messages = $conversation->messages()->where('id', '>', $after)
            ->orderBy('id')->limit(self::PAGE_SIZE + 1)->get();

        return ['messages' => $messages->take(self::PAGE_SIZE), 'has_more' => $messages->count() > self::PAGE_SIZE];
    }

    public function send(User $actor, Conversation $conversation, string $clientId, string $content): Message
    {
        return DB::transaction(function () use ($actor, $conversation, $clientId, $content) {
            [$locked, $user] = $this->lockConversation($actor, $conversation);
            Gate::forUser($user)->authorize('view', $locked);
            $existing = $locked->messages()->where('sender_id', $user->id)
                ->where('client_message_id', $clientId)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->content === $content, 409, 'Mã gửi lại đã được sử dụng cho nội dung khác.');

                return $existing;
            }
            Gate::forUser($user)->authorize('send', $locked);
            $message = new Message;
            $message->forceFill([
                'conversation_id' => $locked->id, 'sender_id' => $user->id,
                'client_message_id' => $clientId, 'content' => $content,
            ])->save();
            $locked->forceFill(['last_message_at' => $message->created_at])->save();

            return $message;
        });
    }

    public function markRead(User $actor, Conversation $conversation, int $through): void
    {
        DB::transaction(function () use ($actor, $conversation, $through) {
            [$locked, $user] = $this->lockConversation($actor, $conversation);
            Gate::forUser($user)->authorize('view', $locked);
            abort_unless($locked->messages()->whereKey($through)->exists(), 404);
            $query = $locked->messages()->getQuery()->where('id', '<=', $through);
            $this->unreadMessages($query, $user)->update(['read_at' => now()]);
        });
    }

    public function unreadCount(User $actor): int
    {
        return $this->unreadMessages(Message::whereIn('conversation_id', $this->owned($actor)->select('id')), $actor)->count();
    }

    public function conversationUnreadCount(User $actor, Conversation $conversation): int
    {
        return $this->unreadMessages($conversation->messages()->getQuery(), $actor)->count();
    }

    private function unreadMessages(Builder $query, User $actor): Builder
    {
        return $query->where('sender_id', '<>', $actor->id)->whereNull('read_at');
    }

    private function lockConversation(User $actor, Conversation $conversation): array
    {
        [$application, $user] = $this->lockApplication($conversation->application, $actor);
        $locked = $application->conversation()->lockForUpdate()->findOrFail($conversation->id);
        $locked->setRelation('application', $application);

        return [$locked, $user];
    }

    /** Giữ thứ tự khóa tài khoản → doanh nghiệp → tin → hồ sơ như luồng ứng tuyển. */
    private function lockApplication(Application $initial, User $actor): array
    {
        $originalJob = $initial->job;
        $originalCompany = $originalJob->company;
        $users = User::whereIn('id', [$initial->candidate_id, $originalCompany->recruiter_id])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $company = Company::lockForUpdate()->findOrFail($originalCompany->id);
        $job = Job::lockForUpdate()->findOrFail($originalJob->id);
        $application = Application::lockForUpdate()->findOrFail($initial->id);
        abort_unless($company->recruiter_id === $originalCompany->recruiter_id
            && $job->company_id === $company->id && $application->job_id === $job->id
            && $application->candidate_id === $initial->candidate_id && $users->has($actor->id), 404);
        $company->setRelation('recruiter', $users->get($company->recruiter_id));
        $job->setRelation('company', $company);
        $application->setRelation('job', $job)->setRelation('candidate', $users->get($application->candidate_id));

        return [$application, $users->get($actor->id)];
    }
}
