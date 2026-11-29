@extends('Candidate.master')

@section('content')
    <section class="site-section auth-page-section">
        <div class="container">
            <div class="row justify-content-center auth-layout">
                <div class="col-lg-8 col-xl-7">
                    <div class="auth-card">
                        <img class="auth-logo" src="{{ asset('jobboard/images/viejob-logo.png') }}" alt="VIEJOB">
                        <span class="auth-eyebrow">BẮT ĐẦU HÀNH TRÌNH MỚI</span>
                        <h2 class="mb-2">Tạo tài khoản VIEJOB</h2>
                        <p class="auth-intro">Ứng viên xây dựng hồ sơ để tìm việc; nhà tuyển dụng đăng tin và tiếp cận ứng viên phù hợp.</p>
                        @include('Candidate.google-button', ['googleButtonLabel' => 'Đăng ký với Google'])
                        <div class="auth-divider">Hoặc đăng ký bằng email</div>
                        @include('Candidate.auth-form', ['mode' => 'register', 'buttonLabel' => 'Đăng ký'])
                        <p class="auth-switch">Đã có tài khoản? <a href="{{ route('login') }}">Đăng nhập</a></p>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
