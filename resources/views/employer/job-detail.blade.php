@extends('employer.layout')

@section('content')
    <section class="card p-4 mb-4" aria-labelledby="job-preview-title">
        <div class="small fw-semibold text-primary mb-2">
            <i class="bi bi-eye me-1" aria-hidden="true"></i>
            Bản xem trước
        </div>
        <h2 id="job-preview-title" class="h3 fw-bold text-break mb-3">{{ $version->title }}</h2>

        <dl class="row g-3 mb-0">
            <div class="col-6 col-lg-3">
                <dt class="small text-muted mb-1">Trạng thái tin</dt>
                <dd class="mb-0">
                    @include('employer.job-activity-badge')
                </dd>
            </div>
            <div class="col-6 col-lg-3">
                <dt class="small text-muted mb-1">Phiên bản đang xem</dt>
                <dd class="fw-semibold mb-0">V{{ $version->version_number }}</dd>
            </div>
            <div class="col-6 col-lg-3">
                <dt class="small text-muted mb-1">Kiểm duyệt</dt>
                <dd class="mb-0">
                    <span @class([
                        'badge',
                        'bg-success-subtle text-success-emphasis' => $version->review_status->value === 'approved',
                        'bg-warning-subtle text-warning-emphasis' => $version->review_status->value === 'pending',
                        'bg-danger-subtle text-danger-emphasis' => $version->review_status->value === 'rejected',
                        'bg-secondary-subtle text-secondary-emphasis' => in_array($version->review_status->value, ['draft', 'cancelled'], true),
                    ])>
                        {{ App\Support\JobInput::REVIEWS[$version->review_status->value] }}
                    </span>
                </dd>
            </div>
            <div class="col-6 col-lg-3">
                <dt class="small text-muted mb-1">{{ $job->deleted_at ? 'Bản đã duyệt gần nhất' : 'Bản công khai' }}</dt>
                <dd class="fw-semibold mb-0">
                    {{ $job->publishedVersion ? 'V'.$job->publishedVersion->version_number : 'Chưa có' }}
                </dd>
            </div>
        </dl>

        @if ($job->deleted_at)
            <div class="d-flex flex-wrap align-items-center gap-2 border-top pt-3 mt-3">
                <p class="mb-0">Đã xóa lúc {{ \App\Support\DisplayDate::format($job->deleted_at) }}.</p>
                @include('employer.job-restore-action')
            </div>
        @elseif (! $job->hasExpired() && (auth()->user()->can('update', $job) || auth()->user()->can('operate', $job)))
            <div class="d-flex flex-wrap gap-2 border-top pt-3 mt-3">
                @can('update', $job)
                    <a href="{{ route('recruiter.job-edit', $job->id) }}" class="btn btn-primary">
                        <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>
                        Chỉnh sửa
                    </a>
                    @if ($version->review_status->value === 'draft')
                        <form method="post" action="{{ route('recruiter.job-submit', $job->id) }}">
                            @csrf
                            <input type="hidden" name="version_id" value="{{ $version->id }}">
                            <input type="hidden" name="updated_at" value="{{ $version->getRawOriginal('updated_at') }}">
                            <button class="btn-dark-custom" type="submit">
                                <i class="bi bi-send" aria-hidden="true"></i>
                                Gửi bản đã lưu để duyệt
                            </button>
                        </form>
                    @endif
                @endcan
                @can('operate', $job)
                    @foreach (['pause' => ['Tạm dừng', 'pause-circle', 'open'], 'reopen' => ['Mở lại', 'play-circle', 'paused'], 'close' => ['Đóng tin', 'x-circle', 'open,paused']] as $action => [$label, $icon, $states])
                        @if (in_array($job->status->value, explode(',', $states), true))
                            <form method="post" action="{{ route('recruiter.job-transition', [$job->id, $action]) }}">
                                @csrf
                                <button class="btn {{ $action === 'close' ? 'btn-outline-danger' : 'btn-outline-dark' }}" type="submit">
                                    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
                                    {{ $label }}
                                </button>
                            </form>
                        @endif
                    @endforeach
                @endcan
            </div>
        @endif
    </section>

    <ul class="nav nav-tabs mb-4" role="tablist" aria-label="Nội dung tin tuyển dụng">
        <li class="nav-item" role="presentation">
            <button @class(['nav-link', 'active' => ! $applicantsTab]) id="job-content-tab" type="button" role="tab"
                data-bs-toggle="tab" data-bs-target="#job-content"
                aria-controls="job-content" aria-selected="{{ $applicantsTab ? 'false' : 'true' }}">
                <i class="bi bi-file-text me-1" aria-hidden="true"></i>
                Chi tiết tin
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="job-analysis-tab" type="button" role="tab"
                data-bs-toggle="tab" data-bs-target="#job-analysis"
                aria-controls="job-analysis" aria-selected="false">
                <i class="bi bi-stars me-1" aria-hidden="true"></i>
                Phân tích AI
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="job-history-tab" type="button" role="tab"
                data-bs-toggle="tab" data-bs-target="#job-history"
                aria-controls="job-history" aria-selected="false">
                <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                Lịch sử phiên bản
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button @class(['nav-link', 'active' => $applicantsTab]) id="job-applications-tab" type="button" role="tab"
                data-bs-toggle="tab" data-bs-target="#job-applications"
                aria-controls="job-applications" aria-selected="{{ $applicantsTab ? 'true' : 'false' }}">
                <i class="bi bi-people me-1" aria-hidden="true"></i>
                Hồ sơ ứng tuyển <span class="badge bg-primary ms-1">{{ $applications->total() }}</span>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <section class="tab-pane card p-4" id="job-analysis" role="tabpanel"
            aria-labelledby="job-analysis-tab" tabindex="0">
            <h2 class="h5 mb-3">Dữ liệu phân tích tin tuyển dụng</h2>
            @include('employer.job-ai-status', ['state' => $version->ai_analysis_status])
        </section>
        <div @class(['tab-pane', 'show active' => ! $applicantsTab]) id="job-content" role="tabpanel"
            aria-labelledby="job-content-tab" tabindex="0">
            <section class="card p-4 mb-4" aria-labelledby="job-info-title">
                <h2 id="job-info-title" class="h5 mb-3">
                    <i class="bi bi-briefcase me-2" aria-hidden="true"></i>
                    Thông tin tuyển dụng
                </h2>
                <dl class="row mb-0">
                    <dt class="col-sm-4">Vị trí công việc</dt>
                    <dd class="col-sm-8">{{ $version->position ?? 'Chưa nhập' }}</dd>
                    <dt class="col-sm-4">Lĩnh vực</dt>
                    <dd class="col-sm-8">{{ $version->industry?->name ?? 'Chưa chọn' }}</dd>
                    <dt class="col-sm-4">Chuyên môn</dt>
                    <dd class="col-sm-8">{{ $version->specialization?->name ?? 'Chưa chọn' }}</dd>
                    <dt class="col-sm-4">Cấp bậc</dt>
                    <dd class="col-sm-8">{{ $version->level?->name ?? 'Chưa chọn' }}</dd>
                    <dt class="col-sm-4">Hình thức làm việc</dt>
                    <dd class="col-sm-8">{{ App\Support\JobInput::MODES[$version->work_mode] ?? 'Chưa chọn' }}</dd>
                    <dt class="col-sm-4">Loại công việc</dt>
                    <dd class="col-sm-8">{{ App\Support\JobInput::TYPES[$version->employment_type] ?? 'Chưa chọn' }}</dd>
                    <dt class="col-sm-4">Số lượng tuyển</dt>
                    <dd class="col-sm-8">{{ $version->quantity ?? 'Chưa nhập' }}</dd>
                    <dt class="col-sm-4">Hạn ứng tuyển</dt>
                    <dd class="col-sm-8 mb-sm-0">{{ $version->application_deadline?->format('d/m/Y') ?? 'Chưa nhập' }}</dd>
                </dl>
            </section>

            <section class="card p-4 mb-4" aria-labelledby="job-location-title">
                <h2 id="job-location-title" class="h5 mb-3">
                    <i class="bi bi-geo-alt me-2" aria-hidden="true"></i>
                    Mức lương và địa điểm
                </h2>
                <dl class="row mb-0">
                    <dt class="col-sm-4">Lương (VNĐ/tháng)</dt>
                    <dd class="col-sm-8">
                        @if ($version->salary_negotiable)
                            Thỏa thuận
                        @elseif ($version->salary_min === null && $version->salary_max === null)
                            Chưa nhập
                        @else
                            {{ $version->salary_min !== null ? number_format((float) $version->salary_min, 0, ',', '.') : 'Chưa nhập' }}
                            –
                            {{ $version->salary_max !== null ? number_format((float) $version->salary_max, 0, ',', '.') : 'Chưa nhập' }}
                        @endif
                    </dd>
                    <dt class="col-sm-4">Tỉnh/thành phố</dt>
                    <dd class="col-sm-8">{{ App\Support\Provinces::ALL[$version->province_code] ?? 'Chưa cập nhật' }}</dd>
                    <dt class="col-sm-4">Địa chỉ làm việc</dt>
                    <dd class="col-sm-8 company-profile-text mb-0">{{ $version->full_location ?: 'Chưa nhập' }}</dd>
                </dl>
            </section>

            @foreach ([
                'description' => ['Mô tả công việc', 'file-text'],
                'requirements' => ['Yêu cầu ứng viên', 'list-check'],
                'benefits' => ['Quyền lợi', 'gift'],
            ] as $field => [$label, $icon])
                <section class="card p-4 mb-4" aria-labelledby="job-{{ $field }}-title">
                    <h2 id="job-{{ $field }}-title" class="h5 mb-3">
                        <i class="bi bi-{{ $icon }} me-2" aria-hidden="true"></i>
                        {{ $label }}
                    </h2>
                    <p class="company-profile-text mb-0">{{ $version->$field ?: 'Chưa nhập' }}</p>
                    @if ($field === 'requirements')
                        <h3 class="h6 mt-3">Kỹ năng</h3>
                        <p class="mb-0">{{ $version->skills->pluck('name')->implode(', ') ?: 'Chưa chọn' }}</p>
                    @endif
                </section>
            @endforeach
        </div>
        <section class="tab-pane card p-4" id="job-history" role="tabpanel" aria-labelledby="job-history-tab" tabindex="0">
            <h2 class="h5 mb-3">Lịch sử phiên bản</h2>
            <ul class="list-group list-group-flush">
                @foreach ($versions as $history)
                    <li class="list-group-item px-0">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <strong>Phiên bản {{ $history->version_number }}</strong>
                            <span class="badge bg-light text-dark">
                                {{ App\Support\JobInput::REVIEWS[$history->review_status->value] }}
                            </span>
                            @if ($job->publishedVersion?->id === $history->id)
                                <span class="badge bg-primary">Bản công khai</span>
                            @endif
                        </div>
                        @if ($history->moderationLog?->reason)
                            <p class="alert alert-warning mt-2 mb-0">
                                <strong>Lý do từ chối:</strong> {{ $history->moderationLog->reason }}
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
        <section @class(['tab-pane', 'show active' => $applicantsTab]) id="job-applications" role="tabpanel"
            aria-labelledby="job-applications-tab" tabindex="0">
            <div class="card p-4 mb-3">
                <h2 class="h5 mb-3">Hồ sơ ứng tuyển của tin này</h2>
                <form method="get" action="{{ route('recruiter.job-detail', $job->id) }}" class="row g-2 align-items-end">
                    <input type="hidden" name="tab" value="applications">
                    <div class="col-sm-7 col-lg-4">
                        <label for="job-applicants-sort" class="form-label">Sắp xếp hồ sơ</label>
                        <select id="job-applicants-sort" name="sort" class="form-select">
                            <option value="">Nộp gần đây nhất</option>
                            <option value="score" @selected($applicantsSort === 'score')>Điểm AI từ cao xuống thấp</option>
                            <option value="score_low" @selected($applicantsSort === 'score_low')>Điểm AI từ thấp lên cao</option>
                        </select>
                    </div>
                    <div class="col-sm-5 col-lg-3">
                        @include('employer.application-archive-filter', ['archiveFilterId' => 'job-applicant-visibility'])
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="bi bi-sort-down me-1" aria-hidden="true"></i>
                            Áp dụng
                        </button>
                    </div>
                </form>
                <p class="small text-muted mt-3 mb-0">Sắp xếp theo điểm AI đã lưu gần nhất. Hồ sơ chưa có điểm nằm cuối danh sách.</p>
            </div>
            @include('employer.application-table')
        </section>
    </div>
@endsection
