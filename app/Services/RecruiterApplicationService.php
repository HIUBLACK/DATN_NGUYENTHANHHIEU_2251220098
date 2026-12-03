<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicationNote;
use App\Models\ApplicationStatusHistory;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Notifications\ApplicationReceipt;
use App\Support\RecoveryWindow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecruiterApplicationService
{
    public const TRANSITIONS = [
        'applied' => ['reviewing', 'rejected'],
        'reviewing' => ['interview', 'rejected'],
        'interview' => ['hired', 'rejected'],
        'hired' => [],
        'rejected' => [],
        'withdrawn' => [],
    ];

    public function owned(User $user): Builder
    {
        return Application::whereHas('job.company', function (Builder $query) use ($user) {
            $query->where('recruiter_id', $user->id)->where('status', 'active');
        });
    }

    /** Bộ lọc dành cho danh sách quản lý. Chi tiết và các quan hệ lịch sử vẫn dùng owned(). */
    public function listing(User $user, bool $archived): Builder
    {
        $query = $this->owned($user);

        return $archived
            ? $query->where('recruiter_archived_at', '>', RecoveryWindow::cutoff()->format('Y-m-d H:i:s.u'))
            : $query->whereNull('recruiter_archived_at');
    }

    /** Khóa cùng thứ tự với luồng đổi trạng thái và AI Screening. */
    public function setArchived(User $actor, string $publicId, bool $archived, string $expectedUpdatedAt): void
    {
        DB::transaction(function () use ($actor, $publicId, $archived, $expectedUpdatedAt) {
            $application = $this->lockOwned($actor, $publicId);
            $gate = Gate::forUser($actor->fresh());
            $gate->authorize('manageArchive', $application);

            if (($application->recruiter_archived_at !== null) === $archived) {
                return;
            }
            if (! $archived) {
                $gate->authorize('restoreArchive', $application);
            }
            if ($application->getRawOriginal('updated_at') !== $expectedUpdatedAt) {
                throw ValidationException::withMessages(['archive' => 'Hồ sơ đã thay đổi. Vui lòng tải lại trang.']);
            }

            $application->recruiter_archived_at = $archived ? now('UTC') : null;
            $application->save();
        }, 3);
    }

    public function changeStatus(User $actor, string $publicId, array $input): void
    {
        DB::transaction(function () use ($actor, $publicId, $input) {
            $application = $this->lockOwned($actor, $publicId);
            Gate::forUser($actor->fresh())->authorize('changeStatus', $application);
            $oldStatus = $application->status->value;
            if ($input['expected_status'] !== $oldStatus
                || $input['updated_at'] !== $application->updated_at->format('Y-m-d H:i:s.u')
                || ! in_array($input['status'], self::TRANSITIONS[$oldStatus], true)) {
                throw ValidationException::withMessages(['status' => 'Trạng thái đã thay đổi hoặc thao tác không hợp lệ. Hãy tải lại hồ sơ.']);
            }
            $this->recordStatus($actor, $application, $input['status']);
        });
    }

    /**
     * Lưu điểm và quyết định trong một transaction. Recruiter hoặc Candidate đã xử lý đơn thì giữ kết quả của họ.
     */
    public function completeScreening(User $actor, string $publicId, float $score, callable $persistEvaluation): bool
    {
        return DB::transaction(function () use ($actor, $publicId, $score, $persistEvaluation) {
            $application = $this->lockOwned($actor, $publicId);
            $owner = User::lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($owner)->authorize('viewNotes', $application);
            if (! $owner->ai_evaluation_enabled || ! $persistEvaluation($application)) {
                return false;
            }
            if ($owner->ai_screening_enabled && $application->ai_screening_enrolled
                && $application->status === ApplicationStatus::Applied
                && $score <= $owner->ai_screening_threshold
                && Gate::forUser($owner)->allows('changeStatus', $application)) {
                $note = sprintf('AI tự động từ chối theo cấu hình của nhà tuyển dụng. Điểm %.2f/100, ngưỡng %d/100.',
                    $score, $owner->ai_screening_threshold);
                $this->recordStatus($owner, $application, 'rejected', $note);
            }

            return true;
        });
    }

    private function recordStatus(User $actor, Application $application, string $status, ?string $note = null): void
    {
        $oldStatus = $application->status->value;
        $application->status = $status;
        $application->save();
        $history = new ApplicationStatusHistory;
        $history->forceFill([
            'application_id' => $application->id,
            'actor_id' => $actor->id,
            'old_status' => $oldStatus,
            'new_status' => $status,
            'note' => $note,
        ])->save();

        $receipt = new ApplicationReceipt($application->public_id, $application->jobVersion->title, $status, $application->job->company->name);
        DB::afterCommit(fn () => $this->notifyCandidate($application, $receipt));
    }

    public function saveNote(User $actor, string $publicId, array $input): void
    {
        DB::transaction(function () use ($actor, $publicId, $input) {
            $application = $this->lockOwned($actor, $publicId);
            Gate::forUser($actor->fresh())->authorize('addNote', $application);
            if (! empty($input['note_id'])) {
                $note = $application->notes()->where('recruiter_id', $actor->id)->lockForUpdate()->findOrFail($input['note_id']);
                if ($input['note_updated_at'] !== $note->updated_at->format('Y-m-d H:i:s.u')) {
                    throw ValidationException::withMessages(['content' => 'Ghi chú đã thay đổi. Hãy tải lại trước khi sửa.']);
                }
            } else {
                $note = new ApplicationNote;
                $note->application_id = $application->id;
                $note->recruiter_id = $actor->id;
            }
            $note->content = $input['content'];
            $note->save();
        });
    }

    private function lockOwned(User $actor, string $publicId): Application
    {
        $initial = $this->owned($actor)->where('public_id', $publicId)->firstOrFail();
        // Same order as Candidate apply; withdrawal also locks Candidate before application.
        User::whereIn('id', [$actor->id, $initial->candidate_id])->orderBy('id')->lockForUpdate()->get();
        $company = Company::lockForUpdate()->findOrFail($initial->job->company_id);
        $job = Job::lockForUpdate()->findOrFail($initial->job_id);
        $job->setRelation('company', $company);
        $application = Application::lockForUpdate()->findOrFail($initial->id);
        $application->setRelation('job', $job);

        return $application;
    }

    private function notifyCandidate(Application $application, ApplicationReceipt $receipt): void
    {
        try {
            $application->candidate->notifyNow($receipt, ['database']);
        } catch (Throwable) {
            Log::warning('Application status notification failed.', ['application_id' => $application->id]);
        }
        if ($application->status->value === 'reviewing') {
            return;
        }
        try {
            $application->candidate->notifyNow($receipt, ['mail']);
        } catch (Throwable) {
            Log::warning('Application status email delivery failed.', ['application_id' => $application->id]);
        }
    }
}
