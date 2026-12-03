<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecruiterApplicationRequest;
use App\Models\Job;
use App\Models\User;
use App\Services\RecruiterApplicationService;
use App\Services\AIApplicationEvaluationService;
use App\Support\CandidateCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class RecruiterApplicationController extends Controller
{
    public function __construct(
        private RecruiterApplicationService $applications,
        private AIApplicationEvaluationService $evaluations
    ) {}

    public function index(Request $request)
    {
        $showArchived = $request->query('visibility') === 'archived';
        $query = $this->applications->listing($request->user(), $showArchived)->with(['candidate', 'jobVersion', 'job.company']);
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 150);
        if ($search !== '') {
            $query->whereHas('candidate', fn ($candidate) => $candidate->where('name', 'like', '%'.$search.'%'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('jobId')) {
            $query->where('job_id', (int) $request->query('jobId'));
        }
        $this->evaluations->filterList($query, (string) $request->query('ai_status', ''), (string) $request->query('sort', ''));
        $jobs = Job::whereHas('company', fn ($company) => $company->where('recruiter_id', $request->user()->id)->where('status', 'active'))
            ->with('latestVersion')->orderByDesc('id')->get();
        $applications = $query->orderByDesc('applied_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('employer.applications', $this->layout('applications', 'Hồ sơ ứng tuyển') + [
            'applications' => $applications,
            'aiSummaries' => $this->evaluations->summaries($request->user(), $applications),
            'jobs' => $jobs,
            'showArchived' => $showArchived,
        ]);
    }

    public function show(Request $request)
    {
        $application = $this->applications->owned($request->user())->where('public_id', (string) $request->query('id'))
            ->with(['candidate.candidateProfile', 'jobVersion', 'statusHistories.actor', 'notes.recruiter', 'job.company.recruiter', 'conversation'])
            ->firstOrFail();
        Gate::authorize('view', $application);
        Gate::authorize('viewNotes', $application);

        $selectedTab = $request->query('tab');
        $activeTab = in_array($selectedTab, ['overview', 'cv', 'evaluation', 'history', 'notes'], true)
            ? $selectedTab : 'overview';
        if ($request->session()->hasOldInput('content') || $request->session()->hasOldInput('note_id')) {
            $activeTab = 'notes';
        }

        return view('employer.application-detail', $this->layout('application-detail', 'Chi tiết hồ sơ ứng tuyển') + [
            'application' => $application,
            'activeTab' => $activeTab,
            'ai' => $this->evaluations->summaries($request->user(), [$application])[$application->id],
            'nextStatuses' => RecruiterApplicationService::TRANSITIONS[$application->status->value],
        ]);
    }

    public function snapshot(Request $request, string $id)
    {
        $application = $this->applications->owned($request->user())->where('public_id', $id)->firstOrFail();
        Gate::authorize('viewSnapshot', $application);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($application->resume_snapshot_path), 404);
        $headers = [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "sandbox; default-src 'none'",
        ];
        if ($request->boolean('download')) {
            return $disk->download($application->resume_snapshot_path, $application->resume_snapshot_filename, $headers);
        }

        return $disk->response($application->resume_snapshot_path, $application->resume_snapshot_filename, $headers);
    }

    public function evaluate(Request $request, string $id)
    {
        $evaluation = $this->evaluations->request($request->user(), $id);
        if ($request->expectsJson()) {
            return $this->evaluationStatus($request, $id);
        }
        $message = $evaluation->evaluation_status->value === 'completed'
            ? 'Đánh giá đã hoàn thành. Bạn có thể xem kết quả bên dưới.'
            : 'Đã ghi nhận yêu cầu đánh giá AI. Kết quả sẽ tự cập nhật.';

        return redirect()->route('recruiter.application-detail', ['id' => $id, 'tab' => 'evaluation'])
            ->with('job_notice', $message);
    }

    /** Chỉ đọc các hồ sơ thuộc doanh nghiệp của Recruiter và trả vùng AI đang hiển thị. */
    public function evaluationStatus(Request $request, ?string $id = null)
    {
        $ids = $id ? [$id] : $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:15'],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ])['ids'];

        // Điểm và trạng thái đơn phải cùng ảnh chụp dữ liệu, vì completed sẽ dừng polling.
        return DB::transaction(fn () => $this->evaluationFragments($request->user(), $ids, $id !== null));
    }

    private function evaluationFragments(User $actor, array $ids, bool $detail)
    {
        $applications = $this->applications->owned($actor)
            ->whereIn('public_id', $ids)->with(['candidate', 'job.company', 'jobVersion'])->get();
        abort_unless($applications->count() === count($ids), 404);
        $summaries = $this->evaluations->summaries($actor, $applications, storedOnly: true);
        $fragments = [];
        $layout = $this->layout('applications', 'Hồ sơ ứng tuyển');
        foreach ($applications as $application) {
            $fragments['evaluation-'.$application->public_id] = view(
                $detail ? 'employer.ai-evaluation-detail' : 'employer.ai-evaluation-cell',
                ['application' => $application, 'ai' => $summaries[$application->id]]
            )->render();
            $data = ['application' => $application] + $layout;
            if ($detail) {
                $application->load('statusHistories.actor');
                $data['nextStatuses'] = RecruiterApplicationService::TRANSITIONS[$application->status->value];
                $fragments['application-history-'.$application->public_id] =
                    view('employer.application-status-history', $data)->render();
            }
            $fragments['application-status-'.$application->public_id] = view(
                $detail ? 'employer.application-status-actions' : 'employer.application-status-badge', $data
            )->render();
        }

        return response()->json(compact('fragments'))->header('Cache-Control', 'private, no-store');
    }

    public function transition(RecruiterApplicationRequest $request, string $id)
    {
        $this->applications->changeStatus($request->user(), $id, $request->validated());

        return redirect()->route('recruiter.application-detail', ['id' => $id])->with('job_notice', 'Đã cập nhật trạng thái hồ sơ.');
    }

    public function note(RecruiterApplicationRequest $request, string $id)
    {
        $this->applications->saveNote($request->user(), $id, $request->validated());

        return redirect()->route('recruiter.application-detail', ['id' => $id, 'tab' => 'notes'])
            ->with('job_notice', 'Đã lưu ghi chú nội bộ.');
    }

    public function archive(RecruiterApplicationRequest $request, string $id)
    {
        $archived = $request->routeIs('recruiter.application-archive');
        $this->applications->setArchived($request->user(), $id, $archived, $request->validated('updated_at'));

        return back()->with('job_notice', $archived ? 'Đã lưu trữ hồ sơ ứng tuyển.' : 'Đã khôi phục hồ sơ ứng tuyển.');
    }

    private function layout(string $page, string $title): array
    {
        return [
            'page' => $page, 'title' => $title, 'section' => 'applications', 'seed' => [],
            'realApplications' => true,
            'statusLabels' => array_intersect_key(app(CandidateCatalog::class)->statuses(), RecruiterApplicationService::TRANSITIONS),
            'statusTones' => ['applied' => 'pending', 'reviewing' => 'pending', 'interview' => 'pending', 'hired' => 'success', 'rejected' => 'failed', 'withdrawn' => 'failed'],
        ];
    }
}
