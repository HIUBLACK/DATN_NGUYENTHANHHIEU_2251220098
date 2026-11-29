<div class="mt-3">
    @if (\App\Services\GoogleAuthService::configured())
        <a href="{{ route('google.redirect', ['context' => $page === 'register' ? 'register' : 'login']) }}" class="btn btn-outline-primary btn-block">
            <img src="{{ asset('jobboard/images/google.svg') }}" alt="" width="20" height="20" class="auth-google-logo">
            {{ $googleButtonLabel }}
        </a>
    @else
        <button type="button" class="btn btn-outline-primary btn-block" disabled aria-describedby="google-availability">
            <img src="{{ asset('jobboard/images/google.svg') }}" alt="" width="20" height="20" class="auth-google-logo">
            {{ $googleButtonLabel }}
        </button>
        <p id="google-availability" class="small text-muted mt-2 mb-0">
            Đăng nhập bằng Google chưa được cấu hình. Vui lòng sử dụng email và mật khẩu.
        </p>
    @endif
</div>
