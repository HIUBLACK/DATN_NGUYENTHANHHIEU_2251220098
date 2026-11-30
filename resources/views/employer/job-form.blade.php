@extends('employer.layout')

@section('content')
    <div class="card job-form-intro p-3 p-md-4 mb-4">
        <div class="d-flex align-items-start gap-3">
            <span class="job-form-icon job-form-icon-lg">
                <i class="bi bi-briefcase" aria-hidden="true"></i>
            </span>
            <div>
                <h2 class="h4 fw-bold mb-1">{{ $job ? 'Cập nhật nội dung tin' : 'Soạn tin tuyển dụng mới' }}</h2>
                <p class="text-muted mb-0">Bấm Gửi duyệt để xem lại nội dung trước khi xác nhận.</p>
                @unless ($job)
                    <p class="small text-muted mt-1 mb-0">Bạn có thể lưu bản nháp chỉ với tiêu đề.</p>
                @endunless
            </div>
        </div>
        @if ($version)
            <div class="job-form-version mt-3">
                <p>Phiên bản {{ $version->version_number }} · {{ App\Support\JobInput::REVIEWS[$version->review_status->value] }} · Bản công khai: {{ $job->publishedVersion?->version_number ?? 'Chưa có' }}</p>
                @if ($version->moderationLog?->reason)
                    <div class="alert alert-warning">Lý do từ chối: {{ $version->moderationLog->reason }}</div>
                @endif
                @if ($version->review_status->value !== 'draft')
                    <div class="alert alert-info">Bản đã gửi được giữ nguyên. Thay đổi chỉ được gửi kiểm duyệt sau khi bạn xác nhận.</div>
                @endif
            </div>
        @endif
        <nav class="d-flex flex-wrap gap-2 border-top mt-3 pt-3" aria-label="Các mục trong form tuyển dụng">
            <a class="btn btn-sm job-form-shortcut" href="#job-group-position">Thông tin vị trí</a>
            <a class="btn btn-sm job-form-shortcut" href="#job-group-conditions">Lương và điều kiện</a>
            <a class="btn btn-sm job-form-shortcut" href="#job-group-location">Địa điểm làm việc</a>
            <a class="btn btn-sm job-form-shortcut" href="#job-group-content">Nội dung và kỹ năng</a>
        </nav>
    </div>
    <form method="post" id="real-job-form" action="{{ $job ? route('recruiter.job-update', $job->id) : route('recruiter.job-store') }}">
        @csrf
        <input type="hidden" name="intent" id="job-intent" value="submit">
        @if ($job)
            @method('PUT')
            <input type="hidden" name="version_id" value="{{ old('version_id', $form['version_id']) }}">
            <input type="hidden" name="updated_at" value="{{ old('updated_at', $form['updated_at']) }}">
        @else
            <input type="hidden" name="creation_key" value="{{ $creationKey }}">
        @endif
        <fieldset class="job-form-groups" @disabled($version?->review_status->value === 'pending')>
            <section class="card job-form-section p-3 p-md-4" id="job-group-position" aria-labelledby="job-heading-position">
                <h2 class="h5 job-form-heading mb-3" id="job-heading-position">
                    <span class="job-form-icon">
                        <i class="bi bi-briefcase" aria-hidden="true"></i>
                    </span>
                    Thông tin vị trí
                </h2>
                <div class="row g-3">
                    <div class="col-12 form-group-custom">
                        <label class="form-label-custom" for="title">
                            Tiêu đề tin tuyển dụng <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input id="title" name="title" class="form-control-custom" maxlength="150"
                            placeholder="Ví dụ: Lập trình viên Backend Laravel"
                            value="{{ old('title', $form['title'] ?? '') }}" required>
                    </div>
                    @foreach (['industry_id' => ['Lĩnh vực', 'industries'], 'job_position_id' => ['Vị trí công việc', 'positions'], 'job_specialization_id' => ['Chuyên môn CNTT', 'specializations'], 'job_level_id' => ['Cấp bậc', 'levels']] as $field => [$label, $key])
                        <div class="col-lg-6 form-group-custom">
                            <label class="form-label-custom" for="{{ $field }}">{{ $label }}</label>
                            <select id="{{ $field }}" name="{{ $field }}" class="form-select-custom" required>
                                <option value="">Chưa chọn</option>
                                @foreach ($options[$key] as $item)
                                    <option value="{{ $item->id }}" data-category="{{ $item->job_category_id ?? '' }}" @selected((string) old($field, $form[$field] ?? '') === (string) $item->id)>
                                        {{ $item->name }}
                                    </option>
                                @endforeach
                            </select>
                            @if ($field === 'job_position_id' && empty($form['job_position_id']) && ! empty($form['position']))
                                <p class="small mt-2">Vị trí đã lưu: {{ $form['position'] }}. Chọn vị trí trong danh mục để gửi phiên bản mới.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="card job-form-section p-3 p-md-4" id="job-group-conditions" aria-labelledby="job-heading-conditions">
                <h2 class="h5 job-form-heading mb-3" id="job-heading-conditions">
                    <span class="job-form-icon">
                        <i class="bi bi-wallet2" aria-hidden="true"></i>
                    </span>
                    Mức lương và điều kiện tuyển dụng
                </h2>
                <div class="row g-3">
                    @foreach ([
                        'salary_min' => ['Lương tối thiểu (VNĐ/tháng)', '9999999999999.99'],
                        'salary_max' => ['Lương tối đa (VNĐ/tháng)', '9999999999999.99'],
                        'quantity' => ['Số lượng tuyển', '1000'],
                    ] as $field => [$label, $max])
                        <div class="col-lg-6 form-group-custom">
                            <label class="form-label-custom" for="{{ $field }}">{{ $label }}</label>
                            @if ($field === 'quantity')
                                <input type="number" required id="{{ $field }}" name="{{ $field }}" class="form-control-custom" min="1" max="{{ $max }}" step="1" value="{{ old($field, $form[$field] ?? '') }}">
                            @else
                                <div class="d-flex gap-2" data-salary-control>
                                    <button type="button" class="btn btn-outline-primary" data-salary-step="-1" aria-label="Giảm {{ $label }} 100.000 VNĐ">−</button>
                                    <input type="text" required id="{{ $field }}" class="form-control-custom flex-grow-1 w-50" inputmode="numeric" autocomplete="off" data-salary-input data-limit="{{ $max }}" value="{{ old($field, $form[$field] ?? '') }}">
                                    <input type="hidden" name="{{ $field }}" data-salary-value value="{{ old($field, $form[$field] ?? '') }}">
                                    <button type="button" class="btn btn-outline-primary" data-salary-step="1" aria-label="Tăng {{ $label }} 100.000 VNĐ">+</button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                    @foreach (['work_mode' => ['Hình thức làm việc', App\Support\JobInput::MODES], 'employment_type' => ['Loại công việc', App\Support\JobInput::TYPES]] as $field => [$label, $choices])
                        <div class="col-lg-6 form-group-custom">
                            <label class="form-label-custom" for="{{ $field }}">{{ $label }}</label>
                            <select id="{{ $field }}" name="{{ $field }}" class="form-select-custom" required>
                                <option value="">Chưa chọn</option>
                                @foreach ($choices as $value => $text)
                                    <option value="{{ $value }}" @selected(old($field, $form[$field] ?? '') === $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="col-lg-6 form-group-custom">
                        <label class="form-label-custom" for="application_deadline">Hạn ứng tuyển</label>
                        <input type="date" required id="application_deadline" name="application_deadline" class="form-control-custom" value="{{ old('application_deadline', $form['application_deadline'] ?? '') }}">
                    </div>
                </div>
            </section>

            <section class="card job-form-section p-3 p-md-4" id="job-group-location" aria-labelledby="job-heading-location">
                <h2 class="h5 job-form-heading mb-3" id="job-heading-location">
                    <span class="job-form-icon">
                        <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    </span>
                    Địa điểm làm việc
                </h2>
                <div class="row g-3">
                    @include('shared.administrative-address', ['addressValues' => $form, 'addressField' => 'location'])
                    <div class="col-12 form-group-custom">
                        <label class="form-label-custom" for="location">Số nhà, tên đường</label>
                        <input id="location" name="location" class="form-control-custom" maxlength="150"
                            value="{{ old('location', $form['location'] ?? '') }}" required>
                    </div>
                </div>
            </section>

            <section class="card job-form-section p-3 p-md-4" id="job-group-content" aria-labelledby="job-heading-content">
                <h2 class="h5 job-form-heading mb-3" id="job-heading-content">
                    <span class="job-form-icon">
                        <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                    </span>
                    Nội dung công việc và kỹ năng
                </h2>
                <div class="row g-3">
                    @foreach (['description' => 'Mô tả công việc', 'requirements' => 'Yêu cầu ứng viên', 'benefits' => 'Quyền lợi'] as $field => $label)
                        <div class="col-12 form-group-custom">
                            <label class="form-label-custom" for="{{ $field }}">{{ $label }}</label>
                            <textarea id="{{ $field }}" name="{{ $field }}" class="form-control-custom" required rows="5" maxlength="10000">{{ old($field, $form[$field] ?? '') }}</textarea>
                        </div>
                    @endforeach
                    <div class="col-12 form-group-custom" data-job-skills>
                        <label class="form-label-custom" for="skills" id="job-skills-label">Kỹ năng yêu cầu</label>
                        <select id="skills" name="skills[]" class="form-select-custom" required multiple size="6">
                            @foreach ($options['skills'] as $skill)
                                <option value="{{ $skill->id }}" @selected(in_array($skill->id, old('skills', $form['skills'] ?? [])))>{{ $skill->name }}</option>
                            @endforeach
                        </select>
                        <div class="job-skill-picker" data-skill-picker hidden>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <p class="small text-muted mb-0" id="job-skills-help">Tìm và tích chọn các kỹ năng bắt buộc.</p>
                                <span class="badge bg-primary-subtle text-primary-emphasis" data-skill-count role="status"></span>
                            </div>
                            <ul class="list-unstyled d-flex flex-wrap gap-2 mb-2" data-skill-selected aria-label="Kỹ năng đã chọn"></ul>
                            <div class="job-skill-search">
                                <i class="bi bi-search" aria-hidden="true"></i>
                                <input type="search" id="job-skills-search" class="form-control-custom"
                                    placeholder="Tìm kỹ năng, ví dụ: Laravel" autocomplete="off"
                                    aria-labelledby="job-skills-label" aria-describedby="job-skills-help">
                            </div>
                            <div class="job-skill-options" data-skill-options role="group" aria-label="Danh sách kỹ năng"></div>
                            <p class="small text-muted mb-0 mt-2" data-skill-empty hidden>Không tìm thấy kỹ năng phù hợp.</p>
                        </div>
                    </div>
                </div>
            </section>
        </fieldset>
        <div class="card d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 p-3 p-md-4">
            <a href="{{ route('recruiter.jobs') }}" class="btn btn-outline-dark">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                Quay lại
            </a>
            <div class="d-flex flex-wrap gap-2">
                @if (! $job || $version?->review_status->value === 'draft')
                    <button type="button" id="job-save-draft" class="btn btn-outline-primary">
                        <i class="bi bi-save me-1" aria-hidden="true"></i>
                        {{ $job ? 'Lưu thay đổi' : 'Lưu bản nháp' }}
                    </button>
                @endif
                <button type="button" id="job-review-open" class="btn-dark-custom"
                    @disabled($version?->review_status->value === 'pending')>
                    <i class="bi bi-send me-1" aria-hidden="true"></i>
                    Gửi duyệt
                </button>
            </div>
        </div>
    </form>
    @include('employer.component.job-review-modal')
    <script src="{{ asset('recruiter/js/job-salary.js') }}"></script>
    <script src="{{ asset('recruiter/js/job-skills.js') }}" defer></script>
@endsection
