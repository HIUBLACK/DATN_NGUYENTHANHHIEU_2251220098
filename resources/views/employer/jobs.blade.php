@extends('employer.layout')

@section('content')
    <nav class="nav nav-tabs mb-3" aria-label="Danh sách tin tuyển dụng">
        <a @class(['nav-link', 'active' => ! $showDeleted])
            href="{{ route('recruiter.jobs', request()->only('q', 'activity', 'moderation')) }}">
            Tin tuyển dụng
        </a>
        <a @class(['nav-link', 'active' => $showDeleted])
            href="{{ route('recruiter.jobs', request()->only('q', 'activity', 'moderation') + ['visibility' => 'deleted']) }}">
            Đã xóa
        </a>
    </nav>
    <div class="card p-4 mb-4">
        <form method="get" class="row g-3 align-items-end">
            @if ($showDeleted)
                <input type="hidden" name="visibility" value="deleted">
            @endif
            <div class="col-md-5">
                <label for="job-search" class="form-label-custom">Tìm tiêu đề</label>
                <input id="job-search" name="q" value="{{ request('q') }}" class="form-control-custom" maxlength="150">
            </div>
            @foreach (['activity' => ['Hoạt động', App\Support\JobInput::STATUSES], 'moderation' => ['Kiểm duyệt', App\Support\JobInput::REVIEWS]] as $field => [$label, $options])
                <div class="col-md-3">
                    <label for="job-{{ $field }}" class="form-label-custom">{{ $label }}</label>
                    <select id="job-{{ $field }}" name="{{ $field }}" class="form-select-custom">
                        <option value="">Tất cả</option>
                        @foreach ($options as $value => $text)
                            <option value="{{ $value }}" @selected(request($field) === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
            <div class="col-md-1">
                <button class="btn btn-outline-dark" aria-label="Tìm tin" type="submit">
                    <i class="bi bi-search" aria-hidden="true"></i>
                </button>
            </div>
        </form>
    </div>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="mb-0">{{ $jobs->total() }} tin tuyển dụng</p>
        @if ($canCreateJob)
            <a href="{{ route('recruiter.job-create') }}" class="btn-dark-custom">
                <i class="bi bi-plus-circle" aria-hidden="true"></i>
                Tạo tin mới
            </a>
        @else
            <p class="mb-0">Cần hồ sơ doanh nghiệp đang hoạt động để tạo tin.</p>
        @endif
    </div>
    <div class="table-card-custom table-responsive">
        <table class="table-custom">
            <thead>
                <tr>
                    <th>STT</th>
                    <th>Tiêu đề / Ngày tạo</th>
                    <th>Hạn ứng tuyển</th>
                    <th>Hoạt động</th>
                    <th>Kiểm duyệt</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($jobs as $job)
                    <tr>
                        <td>{{ $jobs->firstItem() + $loop->index }}</td>
                        <td>
                            <strong>{{ $job->latestVersion?->title }}</strong>
                            <small class="d-block">{{ \App\Support\DisplayDate::format($job->created_at, 'd/m/Y') }}</small>
                            @if ($job->deleted_at)
                                <small class="d-block text-muted">Đã xóa {{ \App\Support\DisplayDate::format($job->deleted_at) }}</small>
                                @include('employer.recovery-days', ['removedAt' => $job->deleted_at])
                            @endif
                        </td>
                        <td>{{ $job->publishedVersion?->application_deadline?->format('d/m/Y') ?? $job->latestVersion?->application_deadline?->format('d/m/Y') ?? 'Chưa nhập' }}</td>
                        <td>
                            @include('employer.job-activity-badge')
                        </td>
                        <td>{{ App\Support\JobInput::REVIEWS[$job->latestVersion->review_status->value] }}</td>
                        <td>
                            <div class="job-row-actions">
                                <a href="{{ route('recruiter.job-detail', $job->id) }}" class="btn btn-sm job-row-view">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                    Xem tin
                                </a>
                                @if ($job->deleted_at)
                                    @include('employer.job-restore-action')
                                @elsecan('delete', $job)
                                    <button class="btn btn-sm btn-outline-danger" type="button"
                                        data-bs-toggle="modal" data-bs-target="#delete-job-{{ $job->id }}">
                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                        Xóa
                                    </button>
                                @endif
                                @can('update', $job)
                                    <a href="{{ route('recruiter.job-edit', $job->id) }}" class="btn btn-sm job-row-tool"
                                        aria-label="Chỉnh sửa {{ $job->latestVersion?->title }}" title="Chỉnh sửa">
                                        <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                    </a>
                                @endcan
                                @can('operate', $job)
                                    @if (! $job->hasExpired() && in_array($job->status->value, ['open', 'paused'], true))
                                        <div class="dropdown">
                                            <button type="button" id="job-actions-{{ $job->id }}" class="btn btn-sm job-row-tool"
                                                data-bs-toggle="dropdown" data-bs-config='{"popperConfig":{"strategy":"fixed"}}'
                                                aria-expanded="false" aria-label="Thêm thao tác cho {{ $job->latestVersion?->title }}"
                                                title="Thêm thao tác">
                                                <i class="bi bi-three-dots" aria-hidden="true"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end job-row-menu"
                                                aria-labelledby="job-actions-{{ $job->id }}">
                                                <li>
                                                    @if ($job->status->value === 'open')
                                                        <form method="post" action="{{ route('recruiter.job-transition', [$job->id, 'pause']) }}">
                                                            @csrf
                                                            <button type="submit" class="dropdown-item">
                                                                <i class="bi bi-pause-circle me-2" aria-hidden="true"></i>
                                                                Tạm dừng
                                                            </button>
                                                        </form>
                                                    @else
                                                        <form method="post" action="{{ route('recruiter.job-transition', [$job->id, 'reopen']) }}">
                                                            @csrf
                                                            <button type="submit" class="dropdown-item">
                                                                <i class="bi bi-play-circle me-2" aria-hidden="true"></i>
                                                                Mở lại
                                                            </button>
                                                        </form>
                                                    @endif
                                                </li>
                                                <li>
                                                    <hr class="dropdown-divider">
                                                </li>
                                                <li>
                                                    <form method="post" action="{{ route('recruiter.job-transition', [$job->id, 'close']) }}">
                                                        @csrf
                                                        <button type="submit" class="dropdown-item text-danger">
                                                            <i class="bi bi-x-circle me-2" aria-hidden="true"></i>
                                                            Đóng tin
                                                        </button>
                                                    </form>
                                                </li>
                                            </ul>
                                        </div>
                                    @endif
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">Chưa có tin tuyển dụng phù hợp.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">
        {{ $jobs->links() }}
    </div>
    @unless ($showDeleted)
        @foreach ($jobs as $job)
            @can('delete', $job)
                <div class="modal fade" id="delete-job-{{ $job->id }}" tabindex="-1"
                    aria-labelledby="delete-job-title-{{ $job->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <form class="modal-content" method="post" action="{{ route('recruiter.job-delete', $job->id) }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="job_updated_at" value="{{ $job->getRawOriginal('updated_at') }}">
                            <div class="modal-header">
                                <h2 class="modal-title h5" id="delete-job-title-{{ $job->id }}">Xóa tin tuyển dụng?</h2>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                            </div>
                            <div class="modal-body">
                                <p class="fw-semibold">{{ $job->latestVersion?->title }}</p>
                                <p class="mb-0">Tin sẽ ngừng hiển thị và nhận hồ sơ mới. Yêu cầu đang chờ duyệt sẽ được hủy. Hồ sơ và lịch sử vẫn có thể xem.</p>
                                <p class="mt-2 mb-0">Bạn có thể khôi phục tin trong {{ \App\Support\RecoveryWindow::DAYS }} ngày kể từ lúc xóa.</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                                <button type="submit" class="btn btn-danger">Xác nhận xóa</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endcan
        @endforeach
    @endunless
@endsection
