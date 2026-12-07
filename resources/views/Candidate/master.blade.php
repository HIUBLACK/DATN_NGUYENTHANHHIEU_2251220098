<!doctype html>
<html lang="vi">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <title>{{ $title ?? 'Việc làm dành cho bạn' }} — VIEJOB</title>
        <link rel="stylesheet" href="{{ asset('jobboard/css/custom-bs.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/css/jquery.fancybox.min.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/css/bootstrap-select.min.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/fonts/icomoon/style.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/fonts/line-icons/style.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/css/owl.carousel.min.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/css/animate.min.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/css/style.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/css/candidate.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/css/theme.css') }}">
        @if (in_array($page ?? '', ['jobs', 'company']))
            <link rel="stylesheet" href="{{ asset('jobboard/css/jobs.css') }}">
        @endif
        <link rel="stylesheet" href="{{ asset('css/company-profile.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/css/job-menu.css') }}">
        <link rel="stylesheet" href="{{ asset('jobboard/css/candidate-typography.css') }}">
        @if (in_array($page ?? '', ['login', 'register']))
            <link rel="stylesheet" href="{{ asset('jobboard/css/auth.css') }}">
        @endif
        @if (in_array($page ?? '', ['applications', 'saved', 'recommendations', 'resumes', 'application-detail']))
            <link rel="stylesheet" href="{{ asset('jobboard/css/candidate-account.css') }}">
        @endif
        @if (($page ?? '') === 'job')
            <link rel="stylesheet" href="{{ asset('jobboard/css/job-detail.css') }}">
        @endif
        @if (($page ?? '') === 'messages')
            <link rel="stylesheet" href="{{ asset('recruiter/libs/bootstrap-icons/bootstrap-icons.css') }}">
            <link rel="stylesheet" href="{{ asset('css/messaging.css') }}">
        @endif
    </head>
    <body id="top" class="{{ ($page ?? '') === 'job' ? 'job-detail-layout' : (($page ?? '') === 'jobs' ? 'jobs-list-layout' : (in_array($page ?? '', ['login', 'register']) ? 'auth-layout-page' : '')) }}">
        <a class="sr-only sr-only-focusable" href="#main-content">Chuyển đến nội dung</a>
        <div id="overlayer"></div>
        <div class="loader">
            <div class="spinner-border text-primary" role="status">
                <span class="sr-only">Đang tải...</span>
            </div>
        </div>

        <div class="site-wrap">
            @include('Candidate.header')

            @if (($page ?? '') === 'job')
                <div class="job-header-backdrop" aria-hidden="true"></div>
            @endif

            <main id="main-content" @class(['candidate-messaging-page' => ($page ?? '') === 'messages'])>
                @isset($title)
                    @if (! in_array($page ?? '', ['about', 'job', 'jobs']))
                        @include('Candidate.page-hero')
                    @endif
                @endisset

                @if (request()->routeIs('candidate.settings'))
                    <div class="container pt-3">
                        <div class="alert alert-info" role="note">
                            Bạn đã đăng nhập. Nội dung của trang này vẫn là demo trong phiên. CV và hồ sơ ứng tuyển đã dùng dữ liệu thật.
                        </div>
                    </div>
                @endif
                @yield('content')
            </main>

            @include('Candidate.footer')
            @include('Candidate.confirm-modal')
        </div>

        <script src="{{ asset('jobboard/js/jquery.min.js') }}"></script>
        <script src="{{ asset('jobboard/js/bootstrap.bundle.min.js') }}"></script>
        <script src="{{ asset('jobboard/js/isotope.pkgd.min.js') }}"></script>
        <script src="{{ asset('jobboard/js/stickyfill.min.js') }}"></script>
        <script src="{{ asset('jobboard/js/jquery.fancybox.min.js') }}"></script>
        <script src="{{ asset('jobboard/js/jquery.easing.1.3.js') }}"></script>
        <script src="{{ asset('jobboard/js/jquery.waypoints.min.js') }}"></script>
        <script src="{{ asset('jobboard/js/jquery.animateNumber.min.js') }}"></script>
        <script src="{{ asset('jobboard/js/owl.carousel.min.js') }}"></script>
        <script src="{{ asset('jobboard/js/bootstrap-select.min.js') }}"></script>
        <script src="{{ asset('jobboard/js/navigation-bridge.js') }}"></script>
        <script src="{{ asset('jobboard/js/custom.js') }}"></script>
        <script src="{{ asset('jobboard/js/candidate.js') }}"></script>
        <script src="{{ asset('jobboard/js/application-submit.js') }}"></script>
        @if (in_array($page ?? '', ['recommendations', 'resumes'], true))
            <script src="{{ asset('js/ai-status.js') }}" defer></script>
        @endif
        <script src="{{ asset('js/auth-session.js') }}" data-logout-url="{{ route('logout') }}"></script>
        <script type="application/json" id="job-menu-data">{!! Illuminate\Support\Js::encode(['categories' => $jobCategories, 'occupations' => $occupationOptions, 'specialties' => $specialtyOptions, 'filters' => $filterOptions, 'url' => route('jobs')]) !!}</script>
        <script src="{{ asset('jobboard/js/job-menu.js') }}"></script>
        @include('shared.form-validation')
        @if ($demo['active'])
            <script src="{{ asset('js/messaging.js') }}" defer></script>
        @endif
    </body>
</html>
