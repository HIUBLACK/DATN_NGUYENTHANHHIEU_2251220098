@extends('employer.layout')

@section('content')
    <div class="card p-4 mb-4">
        <form id="application-filters" method="get" action="{{ route('recruiter.applications') }}" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="candidate-search" class="form-label-custom">Tìm theo tên ứng viên</label>
                <input id="candidate-search" name="q" value="{{ request('q') }}" maxlength="150" class="form-control-custom" placeholder="Nhập họ tên">
            </div>
            <div class="col-md-3">
                <label for="application-status" class="form-label-custom">Trạng thái hồ sơ</label>
                <select id="application-status" name="status" class="form-select-custom">
                    <option value="">Tất cả trạng thái</option>
                    @foreach ($statusLabels as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="application-job" class="form-label-custom">Tin tuyển dụng</label>
                <select id="application-job" name="jobId" class="form-select-custom">
                    <option value="">Tất cả tin tuyển dụng</option>
                    @foreach ($jobs as $job)
                        <option value="{{ $job->id }}" @selected((string) request('jobId') === (string) $job->id)>{{ $job->latestVersion?->title }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="application-ai-status" class="form-label-custom">Đánh giá AI</label>
                <select id="application-ai-status" name="ai_status" class="form-select-custom">
                    <option value="">Tất cả trạng thái đã lưu</option>
                    @foreach (['not_evaluated' => 'Chưa đánh giá', 'pending' => 'Chờ đánh giá', 'processing' => 'Đang đánh giá', 'completed' => 'Đã đánh giá', 'failed' => 'Thất bại'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('ai_status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="application-sort" class="form-label-custom">Sắp xếp</label>
                <select id="application-sort" name="sort" class="form-select-custom">
                    <option value="">Ngày ứng tuyển mới nhất</option>
                    <option value="score" @selected(request('sort') === 'score')>Điểm AI đã lưu cao nhất</option>
                </select>
            </div>
            <div class="col-md-3">
                @include('employer.application-archive-filter', ['archiveFilterId' => 'application-visibility'])
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-outline-dark">
                    <i class="bi bi-search" aria-hidden="true"></i> Tìm kiếm
                </button>
                <a href="{{ route('recruiter.applications') }}" class="btn btn-light">
                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                    Xóa tìm kiếm
                </a>
            </div>
        </form>
    </div>
    <p class="small text-muted-green">Điểm AI là mức độ phù hợp tham khảo, không phải xác suất trúng tuyển. Quyết định tuyển dụng thuộc về nhà tuyển dụng.</p>
    <p class="small text-muted-green">Bộ lọc và sắp xếp AI dùng lần đánh giá đã lưu gần nhất. Kết quả cũ sẽ được đánh dấu cần đánh giá lại.</p>
    @include('employer.application-table')
@endsection
