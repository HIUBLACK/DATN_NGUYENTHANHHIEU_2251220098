<?php

namespace App\Policies;

use App\Enums\CompanyStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ConversationPolicy
{
    public function open(User $user, Application $application, ?Conversation $conversation): Response
    {
        if ($conversation) {
            return $this->view($user, $conversation);
        }
        if (! $this->ownsApplication($user, $application)) {
            return Response::denyAsNotFound();
        }

        return $this->canSendFor($application) ? Response::allow() : Response::deny('Hồ sơ hiện không thể bắt đầu trò chuyện.');
    }

    public function view(User $user, Conversation $conversation): Response
    {
        $application = $conversation->application;
        $ownerId = $application->job->company->recruiter_id;
        $allowed = $this->ownsApplication($user, $application)
            && (string) $ownerId === (string) $conversation->recruiter_id;

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    public function send(User $user, Conversation $conversation): Response
    {
        $view = $this->view($user, $conversation);
        if ($view->denied()) {
            return $view;
        }

        return $this->canSendFor($conversation->application)
            ? Response::allow() : Response::deny('Cuộc trò chuyện hiện chỉ cho phép xem lịch sử.');
    }

    private function ownsApplication(User $user, Application $application): bool
    {
        $company = $application->job->company;
        if ($user->status !== UserStatus::Active || $company->status !== CompanyStatus::Active) {
            return false;
        }

        return match ($user->role) {
            UserRole::Candidate => $application->candidate_id === $user->id,
            UserRole::Recruiter => $company->recruiter_id === $user->id,
            default => false,
        };
    }

    private function canSendFor(Application $application): bool
    {
        $candidate = $application->candidate;
        $recruiter = $application->job->company->recruiter;

        return $application->isInProgress()
            && $candidate->role === UserRole::Candidate && $recruiter->role === UserRole::Recruiter
            && $candidate->status === UserStatus::Active && $recruiter->status === UserStatus::Active;
    }
}
