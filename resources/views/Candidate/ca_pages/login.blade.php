@extends('Candidate.master')

@section('content')
    <section class="site-section auth-page-section">
        <div class="container">
            <div class="row justify-content-center auth-layout">
                <div class="col-lg-8 col-xl-7">
                    <div class="auth-card">
                        <img class="auth-logo" src="{{ asset('jobboard/images/viejob-logo.png') }}" alt="VIEJOB">
                        <span class="auth-eyebrow">CỔNG VIỆC LÀM THÔNG MINH</span>
                        <h2 class="mb-2">Đăng nhập VIEJOB</h2>
                        <p class="auth-intro">Chào mừng bạn trở lại. Nhập thông tin tài khoản để tiếp tục.</p>
                        @include('Candidate.google-button', ['googleButtonLabel' => 'Đăng nhập với Google'])
                        <div class="auth-divider">Hoặc đăng nhập bằng email</div>
                        @include('Candidate.auth-form', ['mode' => 'login', 'buttonLabel' => 'Đăng nhập'])
                        @if (\App\Services\PasswordRecoveryService::available())
                            <a href="{{ route('password.request') }}" class="d-inline-block mt-3">Quên mật khẩu?</a>
                        @endif
                        <p class="auth-switch">Chưa có tài khoản? <a href="{{ route('register') }}">Đăng ký ngay</a></p>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
