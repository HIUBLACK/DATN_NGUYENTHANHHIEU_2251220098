<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJobRequest;
use App\Http\Requests\SubmitJobRequest;
use App\Http\Requests\UpdateJobRequest;
use App\Models\Job;
use App\Services\AIApplicationEvaluationService;
use App\Services\RecruiterApplicationService;
use App\Services\RecruiterJobService;
use App\Support\CandidateCatalog;
use App\Support\JobInput;
use App\Support\RecoveryWindow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecruiterJobController extends Controller
{
    public function __construct(private RecruiterJobService $jobs) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'activity' => ['nullable', 'in:'.implode(',', array_keys(JobInput::STATUSES))],
            'moderation' => ['nullable', 'in:'.implode(',', array_keys(JobInput::REVIEWS))],
            'visibility' => ['nullable', 'in:deleted'],
        ]);
        $showDeleted = ($filters['visibility'] ?? null) === 'deleted';
        $jobs = Job::with('company', 'latestVersion', 'publishedVersion')
            ->whereHas('company', fn ($query) => $query->where('recruiter_id', $request->user()->id));
        if ($showDeleted) {
            $jobs->where('deleted_at', '>', RecoveryWindow::cutoff()->format('Y-m-d H:i:s.u'))
                ->orderByDesc('deleted_at');
        } else {
            $jobs->notDeleted();
        }
        if (! empty($filters['q'])) {
            $jobs->whereHas('latestVersion', fn ($query) => $query->where('title', 'like', '%'.addcslashes($filters['q'], '%_\\').'%'));
        }
        if (! empty($filters['activity'])) {
            $jobs->where('status', $filters['activity']);
        }
        if (! empty($filters['moderation'])) {
            $jobs->whereHas('latestVersion', fn ($query) => $query->where('review_status', $filters['moderation']));
        }

        return view('employer.jobs', $this->layout('jobs', 'Quản lý tin tuyển dụng') + [
            'jobs' => $jobs->latest('id')->paginate(10)->withQueryString(),
            'canCreateJob' => Gate::allows('create', Job::class),
            'showDeleted' => $showDeleted,
        ]);
    }

    public function destroy(Request $request, int $job): RedirectResponse
    {
        $data = $request->validate(['job_updated_at' => ['required', 'date_format:Y-m-d H:i:s.u']]);
        $this->jobs->delete($request->user(), $job, $data['job_updated_at']);

        return redirect()->route('recruiter.jobs')->with('job_notice', 'Đã xóa tin tuyển dụng.');
    }

    public function restore(Request $request, int $job): RedirectResponse
    {
        $data = $request->validate(['job_updated_at' => ['required', 'date_format:Y-m-d H:i:s.u']]);
        $this->jobs->restore($request->user(), $job, $data['job_updated_at']);

        return redirect()->route('recruiter.jobs', ['visibility' => 'deleted'])
            ->with('job_notice', 'Đã khôi phục tin. Tin hiện chưa hiển thị công khai.');
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Job::class);
        $key = (string) Str::uuid();
        $tokens = array_slice($request->session()->get('job_creation_keys', []), -9, null, true);
        $tokens[$key] = null;
        $request->session()->put('job_creation_keys', $tokens);

        return view('employer.job-form', $this->layout('job-form', 'Tạo tin tuyển dụng') + [
            'job' => null, 'version' => null, 'form' => [], 'creationKey' => $key,
            'options' => $this->jobs->catalogOptions(), 'baseline' => null,
        ]);
    }

    public function store(StoreJobRequest $request): RedirectResponse
    {
        $key = $request->validated('creation_key');
        $tokens = $request->session()->get('job_creation_keys', []);
        if (! array_key_exists($key, $tokens)) {
            throw ValidationException::withMessages(['job' => 'Phiên tạo tin đã hết hạn. Vui lòng mở lại form tạo tin.']);
        }
        if ($tokens[$key]) {
            $job = Job::findOrFail($tokens[$key]);
            Gate::authorize('viewManagement', $job);
        } else {
            $job = $request->validated('intent') === 'submit'
                ? $this->jobs->saveForReview($request->user(), $request->validated())
                : $this->jobs->create($request->user(), $request->validated());
            $tokens[$key] = $job->id;
            $request->session()->put('job_creation_keys', $tokens);
        }

        if ($request->validated('intent') === 'submit') {
            return redirect()->route('recruiter.job-detail', $job->id)->with('job_notice', 'Đã gửi phiên bản chờ Admin kiểm duyệt.');
        }

        return redirect()->route('recruiter.job-edit', $job->id)->with('job_notice', 'Đã lưu bản nháp tin tuyển dụng.');
    }

    public function edit(int $job): View
    {
        $record = Job::findOrFail($job);
        Gate::authorize('update', $record);
        $version = $this->jobs->latest($record);

        return view('employer.job-form', $this->layout('job-form', 'Chỉnh sửa tin tuyển dụng') + [
            'job' => $record, 'version' => $version, 'form' => $this->jobs->formData($version),
            'options' => $this->jobs->catalogOptions(), 'baseline' => $this->jobs->reviewBaseline($record),
        ]);
    }

    public function update(UpdateJobRequest $request, int $job): RedirectResponse
    {
        if ($request->validated('intent') === 'submit') {
            $this->jobs->saveForReview($request->user(), $request->validated(), $job);

            return redirect()->route('recruiter.job-detail', $job)->with('job_notice', 'Đã gửi phiên bản chờ Admin kiểm duyệt.');
        }
        $this->jobs->update($request->user(), $job, $request->validated());

        return redirect()->route('recruiter.job-edit', $job)->with('job_notice', 'Đã lưu nội dung nháp. Bản công khai không thay đổi.');
    }

    public function show(Request $request, int $job, RecruiterApplicationService $applicationService, AIApplicationEvaluationService $evaluations): View
    {
        $record = Job::with('company', 'publishedVersion')->findOrFail($job);
        Gate::authorize('viewManagement', $record);
        $sort = $request->query('sort');
        $sort = in_array($sort, ['score', 'score_low'], true) ? $sort : '';
        $applicantsTab = $request->query('tab') === 'applications';
        $showArchived = $request->query('visibility') === 'archived';
        $actor = $request->user();
        $query = $applicationService->listing($actor, $showArchived)->where('job_id', $record->id)
            ->with(['candidate', 'jobVersion', 'job.company']);
        $evaluations->filterList($query, '', $sort);
        $applications = $query->orderByDesc('applied_at')->orderByDesc('id')->paginate(15)
            ->appends(['tab' => 'applications', 'sort' => $sort ?: null, 'visibility' => $showArchived ? 'archived' : null]);

        return view('employer.job-detail', $this->layout('job-detail', 'Chi tiết và xem trước tin tuyển dụng') + [
            'job' => $record, 'version' => $this->jobs->latest($record),
            'versions' => $record->versions()->with('moderationLog')->orderByDesc('version_number')->get(),
            'applications' => $applications, 'applicantsTab' => $applicantsTab, 'applicantsSort' => $sort,
            'showArchived' => $showArchived,
            'aiSummaries' => $evaluations->summaries($actor, $applications, storedOnly: true),
            'statusLabels' => app(CandidateCatalog::class)->statuses(),
            'statusTones' => ['applied' => 'pending', 'reviewing' => 'pending', 'interview' => 'pending',
                'hired' => 'success', 'rejected' => 'failed', 'withdrawn' => 'failed'],
        ]);
    }

    public function submit(SubmitJobRequest $request, int $job): RedirectResponse
    {
        $this->jobs->submit($request->user(), $job, $request->validated());

        return redirect()->route('recruiter.job-detail', $job)->with('job_notice', 'Đã gửi phiên bản chờ Admin kiểm duyệt.');
    }

    public function analysisStatus(int $job, int $version)
    {
        $record = Job::with('company')->findOrFail($job);
        Gate::authorize('viewManagement', $record);
        $requested = $record->versions()->findOrFail($version);
        $latest = $this->jobs->latest($record);
        $state = $latest->id === $requested->id ? $requested->ai_analysis_status : 'stale';
        $html = view('employer.job-ai-status', ['version' => $requested, 'state' => $state])->render();

        return response()->json(['fragments' => ['job-ai-'.$requested->id => $html]])
            ->header('Cache-Control', 'private, no-store');
    }

    public function transition(Request $request, int $job, string $action): RedirectResponse
    {
        $this->jobs->transition($request->user(), $job, $action);

        return redirect()->route('recruiter.job-detail', $job)->with('job_notice', 'Đã xử lý trạng thái tin tuyển dụng.');
    }

    private function layout(string $page, string $title): array
    {
        return ['page' => $page, 'title' => $title, 'section' => 'jobs', 'seed' => [], 'realJobs' => true];
    }
}
