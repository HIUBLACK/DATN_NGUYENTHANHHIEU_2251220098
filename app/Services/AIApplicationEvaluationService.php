<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Jobs\AIEvaluateApplicationJob;
use App\Models\Application;
use App\Models\ApplicationAiEvaluation;
use App\Models\User;
use App\Support\JobCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AIApplicationEvaluationService
{
    public function __construct(
        private AIMatchingService $matching,
        private AISemanticSimilarityService $semantic,
        private AIResumeAnalysisService $resumeAnalysis,
        private AIOllamaService $ollama
    ) {}

    private const DISABLED_MESSAGE = 'Nhà tuyển dụng đã tắt AI chấm điểm hồ sơ.';

    /** Khóa cùng tài khoản với worker để việc tắt và lưu kết quả có thứ tự nhất quán. */
    public function updateSettings(User $actor, bool $enabled, bool $screening, int $threshold): void
    {
        DB::transaction(function () use ($actor, $enabled, $screening, $threshold) {
            $owner = User::lockForUpdate()->findOrFail($actor->id);
            abort_unless($owner->role === UserRole::Recruiter && $owner->status === UserStatus::Active, 403);
            $owner->forceFill([
                'ai_evaluation_enabled' => $enabled,
                'ai_screening_enabled' => $enabled && $screening,
                'ai_screening_threshold' => $threshold,
            ])->save();
            if (! $enabled) {
                // Hủy token để tiến trình OCR/Ollama đang chạy không thể ghi sau khi bật lại.
                $this->stopPendingEvaluations(ApplicationAiEvaluation::query()
                    ->whereHas('application.job.company', fn (Builder $company) => $company->where('recruiter_id', $owner->id)));
            }
        });
    }

    private function stopPendingEvaluations(Builder $query): void
    {
        $query->whereIn('evaluation_status', ['pending', 'processing'])->update([
            'evaluation_status' => 'failed', 'processing_token' => null,
            'error_code' => 'evaluation_disabled', 'error_message' => self::DISABLED_MESSAGE,
            'lease_expires_at' => null, 'next_retry_at' => null,
        ]);
    }

    private function canRequest(User $actor, Application $application, bool $automatic): bool
    {
        if (! $actor->ai_evaluation_enabled) {
            if ($automatic) {
                return false;
            }
            throw ValidationException::withMessages(['ai' => self::DISABLED_MESSAGE]);
        }

        return ! $automatic || $application->isInProgress();
    }

    /** Chỉ tự động đánh giá hồ sơ được ghi nhận lúc nộp và còn trong quy trình xử lý. */
    public function request(User $actor, string $publicId, bool $automatic = false): ?ApplicationAiEvaluation
    {
        $application = app(RecruiterApplicationService::class)->owned($actor)->where('public_id', $publicId)->firstOrFail();
        Gate::forUser($actor)->authorize('viewNotes', $application);
        Gate::forUser($actor)->authorize('viewSnapshot', $application);
        if (! $this->canRequest($actor, $application, $automatic)) {
            return null;
        }
        try {
            $digest = $this->digest();
        } catch (Throwable) {
            throw ValidationException::withMessages(['ai' => 'Dịch vụ AI chưa sẵn sàng. Hãy thử lại sau.']);
        }

        return DB::transaction(function () use ($actor, $application, $digest, $automatic) {
            // Auto screening khóa tài khoản trước đơn để đọc công tắc mới nhất, cùng thứ tự với xử lý hồ sơ.
            $currentActor = User::lockForUpdate()->findOrFail($actor->id);
            $application = Application::lockForUpdate()->findOrFail($application->id);
            Gate::forUser($currentActor)->authorize('viewNotes', $application);
            if (! $this->canRequest($currentActor, $application, $automatic)) {
                return null;
            }
            $identity = $this->identity($application, $digest);
            $evaluation = $application->aiEvaluations()->where('model_version', $identity)
                ->where('job_version_id', $application->job_version_id)
                ->where('formula_version', $this->matching->formulaForJob($application->jobVersionQuery()->firstOrFail()))->lockForUpdate()->first();
            if ($evaluation && $evaluation->error_code !== 'evaluation_disabled') {
                if ($evaluation->evaluation_status->value === 'completed'
                    || $evaluation->evaluation_status->value === 'pending'
                    || $evaluation->lease_expires_at?->isFuture()
                    || $evaluation->updated_at->gt(now()->subMinute())) {
                    return $evaluation;
                }
            }
            if (! $evaluation) {
                $evaluation = new ApplicationAiEvaluation;
                $evaluation->forceFill([
                    'application_id' => $application->id, 'job_id' => $application->job_id,
                    'job_version_id' => $application->job_version_id,
                    'resume_snapshot_hash' => $application->resume_snapshot_hash,
                    'model_version' => $identity, 'formula_version' => $this->matching->formulaForJob($application->jobVersionQuery()->firstOrFail()),
                ]);
            }
            $evaluation->forceFill([
                'evaluation_status' => 'pending', 'processing_token' => (string) Str::uuid(),
                'attempt_count' => 0, 'error_code' => null, 'error_message' => null,
                'started_at' => null, 'lease_expires_at' => null, 'next_retry_at' => null,
            ])->save();
            DB::afterCommit(function () use ($evaluation, $actor, $automatic) {
                try {
                    AIEvaluateApplicationJob::dispatch($evaluation->id, $evaluation->processing_token, $actor->id, $automatic);
                } catch (Throwable) {
                    // Queue lỗi sau commit: giữ hồ sơ, cho phép yêu cầu lại; không để pending vô hạn.
                    $this->queueFailed($evaluation->id, $evaluation->processing_token);
                }
            });

            return $evaluation;
        });
    }

    /** Định danh <=100 ký tự chứa hash của model, thuật toán và nguồn lịch sử; không dùng CV chính. */
    private function identity(Application $application, string $digest, bool $lockSources = false): string
    {
        $versionQuery = $application->jobVersionQuery()->with('skillRequirements');
        $revisionQuery = $application->resumeRevisionQuery();
        if ($lockSources) {
            $versionQuery->lockForUpdate();
            $revisionQuery->lockForUpdate();
        }
        $version = $versionQuery->firstOrFail();
        $revision = $revisionQuery->first();

        return 'application-v1:'.hash('sha256', json_encode([
            $application->candidate_id, $application->resume_id, $application->resume_revision,
            $application->resume_snapshot_hash, $application->resume_snapshot_path, $application->resume_snapshot_size,
            $revision?->file_hash, $revision?->analysis_result, $revision?->parser_version, $revision?->parsing_status,
            $version->only(array_merge($version->getFillable(), [
                'id', 'job_id', 'industry_id', 'job_specialization_id', 'job_level_id', 'job_position_id',
                'ai_analysis_status', 'ai_analysis_result', 'ai_model_version',
            ])),
            $version->skillRequirements->map(fn ($skill) => [$skill->skill_id, $skill->is_required])->sort()->values()->all(),
            $application->candidate->name, $application->candidate->email, $application->job->company->name,
            $digest, config('ai.model'), config('ai.max_characters'), config('ai.context'), config('ai.output_tokens'),
            config('ai.embedding'), config('ai.matching'), config('job-catalog.skills'), config('job-skill-aliases'),
        ], JSON_THROW_ON_ERROR));
    }

    private function digest(): string
    {
        if (! config('ai.embedding.enabled')) {
            throw new RuntimeException('embedding_disabled');
        }

        return $this->semantic->modelDigest();
    }

    /** Lọc/sắp xếp theo lần đánh giá đã lưu gần nhất; khi hiển thị vẫn kiểm tra stale riêng. */
    public function filterList(Builder $query, string $status, string $sort): void
    {
        $latest = ApplicationAiEvaluation::select('id')
            ->whereColumn('application_id', 'applications.id')->orderByDesc('id')->limit(1);
        if ($status === 'not_evaluated') {
            $query->whereDoesntHave('aiEvaluations');
        } elseif (in_array($status, ['pending', 'processing', 'completed', 'failed'], true)) {
            $query->whereHas('aiEvaluations', fn ($evaluation) => $evaluation
                ->where('id', $latest)->where('evaluation_status', $status));
        }
        if (in_array($sort, ['score', 'score_low'], true)) {
            $score = ApplicationAiEvaluation::select('score')
                ->whereColumn('application_id', 'applications.id')
                ->where('evaluation_status', 'completed')->where('id', $latest)->limit(1);
            if ($sort === 'score_low') {
                // Điểm hợp lệ tối đa 100. Hồ sơ chưa có điểm nằm cuối cả hai chiều.
                $query->orderByRaw('COALESCE(('.$score->toSql().'), 101) ASC', $score->getBindings());
            } else {
                $query->orderByDesc($score);
            }
        }
    }

    /** Hiển thị chỉ kiểm tra metadata, không gọi Qwen/embedding; unavailable là trạng thái UI, không thêm enum DB. */
    public function summaries(User $actor, iterable $applications, bool $storedOnly = false): array
    {
        $enabled = $actor->ai_evaluation_enabled;
        $storedOnly = $storedOnly || ! $enabled;
        $applications = collect($applications instanceof AbstractPaginator
            ? $applications->items() : $applications);
        $latest = ApplicationAiEvaluation::whereIn('id', ApplicationAiEvaluation::query()
            ->selectRaw('MAX(id)')->whereIn('application_id', $applications->pluck('id'))->groupBy('application_id'))
            ->get()->keyBy('application_id');
        try {
            $digest = ! $storedOnly && $latest->isNotEmpty() ? $this->digest() : null;
        } catch (Throwable) {
            $digest = null;
        }
        $results = [];
        foreach ($applications as $application) {
            Gate::forUser($actor)->authorize('viewNotes', $application);
            $evaluation = $latest->get($application->id);
            if ($evaluation && ! $storedOnly && $digest !== null) {
                $current = $application->aiEvaluations()->where('model_version', $this->identity($application, $digest))
                    ->where('formula_version', $this->matching->formulaForJob($application->jobVersionQuery()->firstOrFail()))->first();
                $evaluation = $current ?? $evaluation;
            }
            $state = $evaluation?->evaluation_status->value ?? 'not_evaluated';
            if ((! $enabled && (! $evaluation || in_array($state, ['pending', 'processing'], true)))
                || $evaluation?->error_code === 'evaluation_disabled') {
                $state = 'disabled';
            } elseif ($evaluation && $storedOnly) {
                $state = $this->storedState($application, $evaluation, $state);
            } elseif ($evaluation && $digest === null) {
                $state = 'unavailable';
            } elseif ($evaluation && ($evaluation->model_version !== $this->identity($application, $digest)
                || $evaluation->formula_version !== $this->matching->formulaForJob($application->jobVersionQuery()->firstOrFail())
                || $evaluation->resume_snapshot_hash !== $application->resume_snapshot_hash)) {
                $state = 'stale';
            }
            $labels = [
                'not_evaluated' => 'Chưa đánh giá', 'pending' => 'Chờ đánh giá', 'processing' => 'Đang đánh giá',
                'completed' => 'Đã đánh giá', 'failed' => 'Đánh giá thất bại',
                'stale' => 'Kết quả cũ, cần đánh giá lại', 'unavailable' => 'AI tạm thời chưa sẵn sàng',
                'disabled' => 'Đã dừng chấm điểm AI',
            ];
            $results[$application->id] = [
                'state' => $state, 'label' => $labels[$state],
                'result' => $state === 'completed' ? $evaluation : null,
                'message' => match (true) {
                    $state === 'disabled' => $enabled
                        ? 'Lượt đánh giá đã dừng khi cài đặt AI bị tắt. Bạn có thể yêu cầu đánh giá lại.'
                        : self::DISABLED_MESSAGE,
                    $state === 'failed' && $evaluation->error_code === 'historical_job_analysis_missing' => 'Phiên bản tin lúc ứng tuyển chưa có phân tích AI hợp lệ. Cần hoàn tất phân tích phiên bản đó trước.',
                    $state === 'failed' && $evaluation->error_code === 'job_required_skills_unverified' => 'Chưa đủ bằng chứng để chốt kỹ năng yêu cầu của tin. Chưa tính điểm cho hồ sơ này.',
                    default => null,
                },
                'evaluation_enabled' => $enabled,
                'screening_threshold' => $this->screeningApplies($actor, $application)
                    ? $actor->ai_screening_threshold : null,
            ];
        }

        return $results;
    }

    /** Tính theo cài đặt hiện hành, không gắn nhãn cho đơn cũ hay hồ sơ đã kết thúc. */
    private function screeningApplies(User $actor, Application $application): bool
    {
        return $actor->ai_evaluation_enabled && $actor->ai_screening_enabled
            && $application->ai_screening_enrolled && $application->isInProgress();
    }

    /** Polling kiểm chứng dấu vân tay bằng digest đã lưu trong kết quả hoàn tất. */
    private function storedState(Application $application, ApplicationAiEvaluation $evaluation, string $state): string
    {
        if (! config('ai.embedding.enabled')) {
            return 'unavailable';
        }
        if ($evaluation->job_id !== $application->job_id
            || $evaluation->job_version_id !== $application->job_version_id
            || $evaluation->resume_snapshot_hash !== $application->resume_snapshot_hash
            || $evaluation->formula_version !== $this->matching->formulaForJob($application->jobVersionQuery()->firstOrFail())) {
            return 'stale';
        }
        if ($state === 'completed') {
            $version = config('ai.embedding.model');
            $preprocessing = config('ai.embedding.preprocessing_version');
            $pattern = '/'.preg_quote($version, '/').'@([a-f0-9]{64})\/'.preg_quote($preprocessing, '/').'\s*$/';
            if (! preg_match($pattern, $evaluation->explanation ?? '', $matches)
                || $evaluation->model_version !== $this->identity($application, $matches[1])) {
                return 'stale';
            }
        }

        return $state;
    }

    /** Mở đúng snapshot private, kiểm tra namespace, kích thước và hash trước khi dùng bất kỳ phân tích nào. */
    private function snapshotPath(Application $application): string
    {
        $path = $application->resume_snapshot_path;
        if (! preg_match('#^application-snapshots/'.$application->candidate_id.'/[a-f0-9-]+\.pdf$#i', $path)
            || ! Storage::disk('local')->exists($path)
            || Storage::disk('local')->size($path) !== $application->resume_snapshot_size) {
            throw new RuntimeException('invalid_application_snapshot');
        }

        return $path;
    }

    public function process(int $id, string $token, int $actorId, bool $automatic = false): string
    {
        $evaluation = DB::transaction(function () use ($id, $token, $actorId) {
            $owner = User::lockForUpdate()->findOrFail($actorId);
            $evaluation = ApplicationAiEvaluation::lockForUpdate()->find($id);
            if (! $evaluation || $evaluation->processing_token !== $token
                || in_array($evaluation->evaluation_status->value, ['completed', 'failed'])) {
                return null;
            }
            if (! $owner->ai_evaluation_enabled) {
                $this->stopPendingEvaluations(ApplicationAiEvaluation::whereKey($id)->where('processing_token', $token));

                return null;
            }
            if ($evaluation->lease_expires_at?->isFuture()) {
                throw new RuntimeException('evaluation_busy');
            }
            $evaluation->forceFill([
                'evaluation_status' => 'processing', 'attempt_count' => $evaluation->attempt_count + 1,
                'started_at' => now(), 'lease_expires_at' => now()->addSeconds(345), 'next_retry_at' => null,
            ])->save();

            return $evaluation;
        });
        if (! $evaluation) {
            return 'obsolete';
        }
        try {
            $actor = User::findOrFail($actorId);
            $application = Application::findOrFail($evaluation->application_id);
            Gate::forUser($actor)->authorize('viewNotes', $application);
            Gate::forUser($actor)->authorize('viewSnapshot', $application);
            $digest = $this->digest();
            if ($this->identity($application, $digest) !== $evaluation->model_version
                || $application->job_version_id !== $evaluation->job_version_id
                || $application->job_id !== $evaluation->job_id
                || $application->resume_snapshot_hash !== $evaluation->resume_snapshot_hash) {
                throw new RuntimeException('stale_inputs');
            }
            $version = $application->jobVersionQuery()->with('skillRequirements')->firstOrFail();
            if ($version->ai_analysis_status !== 'completed'
                || ! $this->matching->hasAnalysis($version->ai_analysis_result, array_keys(AIOllamaService::JOB_SECTIONS))) {
                throw new RuntimeException('historical_job_analysis_missing');
            }
            $text = $this->resumeAnalysis->extractPrivatePdf(
                $this->snapshotPath($application), $application->resume_snapshot_hash
            );
            $revision = $application->resumeRevisionQuery()->first();
            $analysis = null;
            if ($revision && $revision->file_hash === $application->resume_snapshot_hash
                && $revision->parsing_status->value === 'completed'
                && $this->matching->hasAnalysis($revision->analysis_result, array_keys(AIOllamaService::SECTIONS))) {
                // Tái kiểm tra bằng chứng với chính snapshot, không tin JSON chỉ vì trạng thái completed.
                try {
                    $analysis = $this->ollama->validateResult($revision->analysis_result, $text);
                } catch (RuntimeException) {
                    $analysis = null;
                }
            }
            // Thiếu phân tích tương ứng: xử lý snapshot riêng trong bộ nhớ, không ghi đè revision hoặc file lịch sử.
            $analysis ??= $this->ollama->analyze($text);
            $cvSkills = JobCatalog::skillsInVerifiedClaims($analysis['technical_skills'], true);
            $scores = $this->matching->matchJobSkills($version, $cvSkills->pluck('id')->all());
            if ($scores['missing_data']) {
                if (in_array('job_required_skills_unverified', $scores['missing_data'], true)) {
                    throw new RuntimeException('job_required_skills_unverified');
                }
                throw new RuntimeException('invalid_skill_catalog');
            }
            $private = [$application->candidate->name, $application->candidate->email, $application->job->company->name];
            $texts = $this->matching->embeddingTexts(
                $analysis, $version->ai_analysis_result,
                $cvSkills->pluck('id')->all(), $version->skillRequirements->pluck('skill_id')->all(), $private
            );
            $semantic = $this->semantic->compare($texts['resume'], $texts['job'], [
                'application', $application->id, $evaluation->model_version, $application->resume_snapshot_hash,
            ]);
            $score = $this->matching->totalScore($semantic['semantic_score'], $scores['skill_score'], $scores['formula_version'] === 'v2-semantic-only');
            $fresh = $application->fresh();
            Gate::forUser($actor->fresh())->authorize('viewNotes', $fresh);
            if ($this->identity($fresh, $this->digest()) !== $evaluation->model_version
                || $semantic['model_digest'] !== $digest) {
                throw new RuntimeException('stale_inputs');
            }
            // Kiểm tra lại hash trước khi lưu, không render/OCR snapshot lần thứ hai.
            $this->resumeAnalysis->verifiedPrivatePdf($this->snapshotPath($fresh), $fresh->resume_snapshot_hash);
            $explanation = implode("\n", $scores['reasons'])."\n".$this->matching->formulaDescription($scores['formula_version'])
                ."\nCV snapshot revision ".$application->resume_revision.'; JobVersion '.$version->id
                .'; '.$semantic['model_version'];
            $result = [
                'evaluation_status' => 'completed', 'score' => $score, 'semantic_score' => $semantic['semantic_score'],
                'skill_score' => $scores['skill_score'], 'formula_version' => $scores['formula_version'],
                'matched_skills' => json_encode($scores['matched_skills'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'missing_skills' => json_encode($scores['missing_skills'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'explanation' => $explanation, 'evaluated_at' => now(), 'lease_expires_at' => null,
                'next_retry_at' => null, 'error_code' => null,
            ];
            $save = fn () => ApplicationAiEvaluation::whereKey($id)->where('processing_token', $token)
                ->where('evaluation_status', 'processing')->update($result) === 1;
            $saved = $automatic && $score !== null
                ? app(RecruiterApplicationService::class)->completeScreening(
                    $actor, $application->public_id, $score,
                    function (Application $locked) use ($save, $evaluation, $digest): bool {
                        // Đối chiếu lại nguồn sau khi khóa hồ sơ. Token bảo vệ lượt đánh giá trước ghi đè.
                        if ($this->identity($locked, $digest, lockSources: true) !== $evaluation->model_version) {
                            throw new RuntimeException('stale_inputs');
                        }

                        return $save();
                    }
                )
                : DB::transaction(function () use ($actorId, $save) {
                    return User::lockForUpdate()->findOrFail($actorId)->ai_evaluation_enabled && $save();
                });

            return $saved ? 'completed' : 'obsolete';
        } catch (Throwable $exception) {
            $permanent = ['stale_inputs', 'invalid_application_snapshot', 'invalid_private_pdf', 'pdf_hash_mismatch',
                'no_extractable_text', 'historical_job_analysis_missing', 'invalid_skill_catalog', 'job_required_skills_unverified',
                'embedding_input_missing', 'embedding_input_too_long', 'embedding_invalid_vectors',
                'embedding_zero_vector', 'embedding_dimension_mismatch', 'invalid_local_endpoint'];
            $permanent = array_merge($permanent, array_keys(AICvOcrService::ERROR_MESSAGES));
            $terminal = in_array($exception->getMessage(), $permanent, true)
                || $exception instanceof AuthorizationException
                || $evaluation->attempt_count >= 3;
            $known = array_merge($permanent, ['embedding_disabled', 'embedding_request_failed',
                'embedding_model_changed', 'embedding_model_unavailable', 'ollama_response_failed',
                'ollama_output_truncated', 'invalid_ai_output', 'unsupported_ai_claim']);
            $code = in_array($exception->getMessage(), $known, true) ? $exception->getMessage() : 'evaluation_unavailable';
            if ($exception instanceof AuthorizationException) {
                $code = 'access_denied';
            } elseif ($exception instanceof \JsonException) {
                $code = 'invalid_ai_json';
            } elseif ($exception instanceof QueryException) {
                $code = 'evaluation_database_error';
            }
            ApplicationAiEvaluation::whereKey($id)->where('processing_token', $token)->where('evaluation_status', 'processing')
                ->update([
                    'evaluation_status' => $terminal ? 'failed' : 'pending', 'error_code' => $code,
                    'lease_expires_at' => null, 'next_retry_at' => $terminal ? null : now()->addSeconds(30),
                ]);
            if ($terminal) {
                return 'failed';
            }
            throw new RuntimeException('Application AI evaluation temporarily unavailable.');
        }
    }

    public function queueFailed(int $id, string $token): void
    {
        ApplicationAiEvaluation::whereKey($id)->where('processing_token', $token)
            ->whereIn('evaluation_status', ['pending', 'processing'])->update([
                'evaluation_status' => 'failed', 'error_code' => 'queue_failed',
                'lease_expires_at' => null, 'next_retry_at' => null,
            ]);
    }
}
