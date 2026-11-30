@extends('employer.layout')

@section('content')
    <div class="card p-4">
        <nav class="nav nav-tabs mb-4" aria-label="Cài đặt nhà tuyển dụng">
            <a href="{{ route('recruiter.account') }}"
                @class(['nav-link', 'active' => request()->routeIs('recruiter.account')])
                @if (request()->routeIs('recruiter.account')) aria-current="page" @endif>
                <i class="bi bi-person-circle me-1" aria-hidden="true"></i>
                Cài đặt tài khoản
            </a>
            <a href="{{ route('recruiter.settings-support') }}"
                @class(['nav-link', 'active' => request()->routeIs('recruiter.settings-support')])
                @if (request()->routeIs('recruiter.settings-support')) aria-current="page" @endif>
                <i class="bi bi-sliders me-1" aria-hidden="true"></i>
                Cài đặt hỗ trợ
            </a>
        </nav>

        @if (request()->routeIs('recruiter.settings-support'))
            <section aria-labelledby="ai-screening-title">
                <h2 id="ai-screening-title" class="h5">Sàng lọc hồ sơ bằng AI</h2>
                <p class="small text-muted">Hồ sơ mới chưa được xử lý sẽ tự động bị từ chối nếu điểm phù hợp hợp lệ nhỏ hơn hoặc bằng ngưỡng.</p>
                <form action="{{ route('recruiter.screening-update') }}" method="post">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="ai_evaluation_enabled" value="0">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="ai-evaluation-enabled"
                            name="ai_evaluation_enabled" value="1"
                            @checked(old('ai_evaluation_enabled', auth()->user()->ai_evaluation_enabled))>
                        <label class="form-check-label" for="ai-evaluation-enabled">AI chấm điểm hồ sơ</label>
                    </div>
                    <input type="hidden" name="ai_screening_enabled" value="0">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="ai-screening-enabled"
                            name="ai_screening_enabled" value="1"
                            @checked(old('ai_screening_enabled', auth()->user()->ai_screening_enabled))
                            @disabled(! old('ai_evaluation_enabled', auth()->user()->ai_evaluation_enabled))>
                        <label class="form-check-label" for="ai-screening-enabled">Tự động đánh giá và từ chối theo ngưỡng</label>
                    </div>
                    <div class="mb-3">
                        <label for="ai-screening-threshold" class="form-label">Ngưỡng tự động từ chối</label>
                        <input class="form-range" type="range" id="ai-screening-threshold" name="ai_screening_threshold"
                            min="0" max="100" step="1" aria-describedby="ai-screening-range"
                            value="{{ old('ai_screening_threshold', auth()->user()->ai_screening_threshold ?? 50) }}">
                        <output id="ai-screening-range" for="ai-screening-threshold" class="small">
                            0–{{ old('ai_screening_threshold', auth()->user()->ai_screening_threshold ?? 50) }} điểm
                        </output>
                    </div>
                    <button type="submit" class="btn btn-primary">Lưu cấu hình sàng lọc</button>
                </form>
            </section>
            <script src="{{ asset('recruiter/js/ai-screening.js') }}" defer></script>
        @else
            <h2 class="h5">Thông tin và bảo mật tài khoản</h2>
            <p>{{ auth()->user()->name }} · {{ auth()->user()->email }}</p>
            @include('auth.password-errors')
            @include('auth.account-password', ['useThemeButtonText' => true, 'preventPasswordAutofill' => true])
            @include('auth.google-link', ['preventPasswordAutofill' => true])
            <div class="d-flex flex-wrap gap-2 mt-3">
                <form action="{{ route('logout') }}" method="post">
                    @csrf
                    <button type="submit" class="btn btn-outline-dark">Đăng xuất</button>
                </form>
                <button type="button" id="reset-recruiter-demo" class="btn btn-outline-danger">Đặt lại dữ liệu nghiệp vụ demo</button>
            </div>
        @endif
    </div>
@endsection
