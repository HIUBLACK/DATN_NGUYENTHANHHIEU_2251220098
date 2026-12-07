<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\Resume;
use App\Models\ResumeRevision;
use App\Models\SavedJob;
use App\Services\CandidateApplicationService;
use App\Services\CandidateDemo;
use App\Services\CandidateProfileService;
use App\Services\CompanyService;
use App\Services\MessageService;
use App\Services\PublicJobService;
use App\Services\SavedJobService;
use App\Support\CandidateCatalog;
use App\Support\CompanyDemoCatalog;
use App\Support\DisplayDate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CandidatePageController extends Controller
{
    public function __construct(
        private CandidateCatalog $catalog,
        private CandidateDemo $demo,
        private PublicJobService $publicJobs,
    ) {}

    public function home(): View
    {
        return view('Candidate.ca_pages.home', $this->sharedData());
    }

    public function jobs(Request $request): View
    {
        $filters = $request->validate([
            'browse' => ['nullable', 'in:industry,skill,specialtyId,level,company,location'],
            'industry' => ['nullable', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:120'],
            'q' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', 'string', 'max:100'],
            'mode' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', 'max:100'],
            'salary' => ['nullable', 'integer', 'min:0'],
            'occupationId' => ['nullable', 'string', 'max:30'],
            'specialtyId' => ['nullable', 'string', 'max:30'],
            'experience' => ['nullable', 'string', 'max:100'],
            'skill' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:newest,salary'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $jobs = $this->publicJobs->search($filters)->paginate(6)->withQueryString()
            ->through(fn ($job) => $this->publicJobs->card($job));

        return view('Candidate.ca_pages.jobs', $this->sharedData() + [
            'advancedFiltersOpen' => count(array_filter(array_intersect_key($filters, array_flip(['specialtyId', 'industry', 'skill', 'company', 'experience', 'type'])))) > 0,
            'title' => 'Việc làm', 'page' => 'jobs', 'jobs' => $jobs,
            'realJobs' => true, 'suggestedJobs' => [], 'featuredCompanies' => $this->publicJobs->featuredCompanies(),
        ]);
    }

    public function job(int $id, CompanyService $companies): View
    {
        $job = $this->publicJobs->query()->findOrFail($id);

        return view('Candidate.ca_pages.job', $this->sharedData() + [
            'page' => 'job', 'title' => $job->publishedVersion->title,
            'job' => $this->publicJobs->card($job),
            'jobCompany' => $companies->publicData($job->company),
            'applicationResumes' => auth()->check() && auth()->user()->can('viewAny', Resume::class)
                ? Resume::forCandidate(auth()->id())->orderByDesc('is_primary')->get() : collect(),
            'applicationEligibility' => auth()->check() && auth()->user()->can('viewAny', Resume::class)
                ? app(CandidateApplicationService::class)->availability(auth()->id(), $job->id) : ['allowed' => false, 'attempt' => 1],
            'applicationVersion' => $job->published_version_id,
        ]);
    }

    public function demoJob(int $id): View
    {
        $job = $this->catalog->find($id);
        abort_unless($job, 404);

        return view('Candidate.ca_pages.job-demo', array_replace($this->sharedData(), ['catalogJobs' => $this->catalog->publicJobs()]) + [
            'page' => 'job',
            'title' => $job['title'],
            'job' => $job,
            'applicationError' => $this->demo->applicationError($job),
        ]);
    }

    public function demoCompany(int $id, CompanyDemoCatalog $companies): View
    {
        $profile = $companies->find($id);
        abort_unless($profile && $profile['status'] === 'active', 404);

        return view('Candidate.ca_pages.company', $this->sharedData() + [
            'page' => 'company',
            'title' => $profile['name'],
            'companyProfile' => $profile,
            'companyJobs' => $this->catalog->publicJobs()->where('company', $profile['name']),
            'isDemoCompany' => true,
        ]);
    }

    public function company(string $company, CompanyService $profiles): View
    {
        $record = $profiles->publicQuery()->where('public_id', $company)->firstOrFail();
        $profile = $profiles->publicData($record);

        return view('Candidate.ca_pages.company', $this->sharedData() + [
            'page' => 'company',
            'title' => $profile['name'],
            'companyProfile' => $profile,
            'companyJobs' => $this->publicJobs->query()->where('company_id', $record->id)->get()->map(fn ($job) => $this->publicJobs->card($job)),
        ]);
    }

    public function page(Request $request): View
    {
        $page = $request->route()->defaults['page'];
        $title = $request->route()->defaults['title'];
        $data = $this->sharedData() + ['title' => $title, 'page' => $page];

        if ($page === 'companies') {
            $companies = app(CompanyService::class);
            $data['companyProfiles'] = $companies->publicQuery()->latest('id')->paginate(12)
                ->through(fn ($company) => $companies->publicData($company));
        }

        if ($page === 'saved') {
            $data['savedJobs'] = app(SavedJobService::class)->listing($request->user());
        }

        if ($page === 'messages') {
            $request->validate(['conversation' => ['nullable', 'integer', 'min:1']]);
            $data += app(MessageService::class)->inbox($request->user(), $request->integer('conversation') ?: null);
        }

        if ($page === 'recommendations') {
            $filters = $request->validate([
                'location' => ['nullable', 'string', 'max:100'],
                'mode' => ['nullable', 'string', 'max:100'],
            ]);
            $data = array_merge($data, app(\App\Services\AIRecommendationService::class)->page($request->user(), $filters));
        }

        if ($page === 'resumes') {
            $data += $this->resumeAnalysisData($request->user()->id);
        }
        if ($page === 'applications') {
            $data['applications'] = Application::with(['jobVersion', 'job.company'])->where('candidate_id', auth()->id())->latest('id')->paginate(10);
        }

        if ($page === 'profile') {
            Gate::authorize('viewAny', CandidateProfile::class);
            $user = $request->user();
            $profile = $user->candidateProfile;
            $data['profileData'] = [
                'name' => $user->name, 'email' => $user->email,
                'phone' => $profile?->phone, 'location' => $profile?->location,
                'profession' => $profile?->professional_title, 'experience' => $profile?->experience_summary,
                'bio' => $profile?->summary,
            ];
            $data['hasAvatar'] = app(CandidateProfileService::class)->ownsAvatar($user->id, $profile?->avatar_path);
            $data['loginMethods'] = $user->google_subject
                ? ($user->has_local_password ? 'Google và mật khẩu' : 'Google')
                : 'Email và mật khẩu';
            $data['profileFields'] = [
                'name' => ['label' => 'Họ và tên', 'type' => 'text', 'required' => true, 'max' => 255],
                'email' => ['label' => 'Email', 'type' => 'email', 'required' => true, 'max' => 255],
                'phone' => ['label' => 'Số điện thoại', 'type' => 'tel', 'required' => false, 'max' => 20],
                'location' => ['label' => 'Địa chỉ / Nơi ở', 'type' => 'text', 'required' => false, 'max' => 100],
                'profession' => ['label' => 'Vị trí chuyên môn', 'type' => 'text', 'required' => false, 'max' => 100],
                'experience' => ['label' => 'Kinh nghiệm', 'type' => 'text', 'required' => false, 'max' => 100],
            ];
        }

        return view('Candidate.ca_pages.'.$page, $data);
    }

    private function resumeAnalysisData(int $candidateId): array
    {
        $resumes = Resume::forCandidate($candidateId)->orderByDesc('is_primary')->latest('id')->get();
        $analyses = ResumeRevision::whereIn('resume_id', $resumes->modelKeys())
            ->whereHas('resume', fn ($query) => $query->whereColumn('resumes.current_revision', 'resume_revisions.revision'))
            ->get()->keyBy('resume_id');
        // Một revision mới có thể được lưu giữa hai truy vấn. Không đưa kết quả đó vào thẻ CV cũ.
        $revisions = $resumes->pluck('current_revision', 'id');
        $analyses = $analyses->filter(fn ($analysis) => $analysis->revision === $revisions->get($analysis->resume_id));

        return compact('resumes', 'analyses');
    }

    public function resumeAnalysisStatus(Request $request)
    {
        $data = $this->resumeAnalysisData($request->user()->id);
        $fragments = [];
        foreach ($data['resumes'] as $resume) {
            $analysis = $data['analyses']->get($resume->id);
            $fragments['cv-'.$resume->public_id.'-'.$resume->current_revision] =
                view('Candidate.resume-analysis', compact('resume', 'analysis'))->render();
        }

        return response()->json(compact('fragments'))->header('Cache-Control', 'private, no-store');
    }

    public function recommendationStatus(Request $request)
    {
        $filters = $request->validate([
            'run' => ['nullable', 'integer', 'min:1'],
            'location' => ['nullable', 'string', 'max:100'],
            'mode' => ['nullable', 'string', 'max:100'],
        ]);
        $data = app(\App\Services\AIRecommendationService::class)->statusPage(
            $request->user(), $request->filled('run') ? $request->integer('run') : null,
            $request->only('location', 'mode')
        );

        return $this->recommendationFragment($data);
    }

    private function recommendationFragment(array $data)
    {
        $html = view('Candidate.recommendation-results', $this->sharedData() + $data)->render();

        return response()->json(['fragments' => ['recommendations' => $html]])
            ->header('Cache-Control', 'private, no-store');
    }

    public function refreshRecommendations(Request $request)
    {
        $filters = $request->validate([
            'location' => ['nullable', 'string', 'max:100'],
            'mode' => ['nullable', 'string', 'max:100'],
        ]);
        $data = app(\App\Services\AIRecommendationService::class)->page($request->user(), $filters, true);
        if ($request->expectsJson()) {
            if ($data['recommendationState'] === 'completed') {
                $data['recommendations']->withPath(route('candidate.recommendations'));
            }

            return $this->recommendationFragment($data);
        }

        return redirect()->route('candidate.recommendations', $filters);
    }

    public function applicationDetail(string $id): View
    {
        $application = Application::with(['jobVersion', 'job.company.recruiter', 'statusHistories', 'conversation', 'candidate'])
            ->where('candidate_id', auth()->id())->where('public_id', $id)->firstOrFail();
        Gate::authorize('view', $application);

        return view('Candidate.ca_pages.application-detail', $this->sharedData() + [
            'page' => 'application-detail', 'title' => 'Chi tiết hồ sơ ứng tuyển', 'application' => $application,
        ]);
    }

    private function sharedData(): array
    {
        $demo = $this->demo->state();
        $demo['active'] = auth()->check() && auth()->user()->role === UserRole::Candidate;
        $demo['notifications'] = [];
        if ($demo['active']) {
            $demo['notifications'] = auth()->user()->notifications()->latest()->limit(100)->get()->map(function ($notification) {
                return [
                    'id' => $notification->id, 'read' => $notification->read_at !== null,
                    'application_id' => $notification->data['application_id'] ?? '',
                    'status' => $notification->data['status'] ?? 'applied',
                    'title' => $notification->data['title'] ?? 'Thông báo',
                    'date' => DisplayDate::format($notification->created_at),
                ];
            })->all();
        }

        return $this->publicJobs->navigation() + [
            'jobMenuGroups' => ['industry' => 'lĩnh vực', 'skill' => 'kỹ năng', 'specialtyId' => 'chuyên môn', 'level' => 'cấp bậc', 'company' => 'công ty', 'location' => 'thành phố'],
            'catalogJobs' => $this->publicJobs->query()->latest('published_at')->limit(7)->get()->map(fn ($job) => $this->publicJobs->card($job)),
            'statusLabels' => $this->catalog->statuses() + ['paused' => 'Tạm dừng'],
            'savedJobIds' => auth()->user()?->can('viewAny', SavedJob::class)
                ? SavedJob::where('candidate_id', auth()->id())->pluck('job_id')->map(fn ($id) => (int) $id)->all() : [],
            'demo' => $demo,
            'unreadNotificationCount' => ($demo['active'] ? auth()->user()->unreadNotifications()->count() : 0),
            'mainResume' => $this->demo->mainResume(),
        ];
    }
}
