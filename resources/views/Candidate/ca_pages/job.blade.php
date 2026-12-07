@extends('Candidate.master')

@section('content')
    <section class="job-detail-page">
        <div class="container">
            <nav class="job-detail-breadcrumb" aria-label="Đường dẫn">
                <a href="{{ route('home') }}">Trang chủ</a>
                <span aria-hidden="true">/</span>
                <a href="{{ route('jobs') }}">Việc làm</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">Chi tiết tuyển dụng</span>
            </nav>

            <div class="row">
                <div class="col-lg-8">
                    <section class="job-detail-card job-detail-summary" aria-labelledby="job-title">
                        <div class="job-detail-status">
                            <span class="badge badge-primary">{{ $statusLabels[$job['status']] }}</span>
                            <span>
                                @if (! empty($job['published_at']))
                                    Đăng {{ \App\Support\DisplayDate::format($job['published_at'], 'd/m/Y H:i') }} ·
                                @endif
                                Hạn ứng tuyển: {{ $job['deadline']->format('d/m/Y') }}
                            </span>
                        </div>
                        <h1 id="job-title" class="job-detail-title">{{ $job['title'] }}</h1>
                        <a href="{{ $job['company_url'] }}" class="job-detail-company-link">{{ $job['company'] }}</a>
                        <p class="job-detail-salary">
                            <span class="icon-money" aria-hidden="true"></span>
                            {{ $job['salary_negotiable'] ? 'Lương thỏa thuận' : $job['salary_min'].'–'.$job['salary_max'].' triệu/tháng' }}
                        </p>
                        <div class="job-detail-actions">
                            <div class="job-detail-apply">
                                @guest
                                    <a href="{{ route('login') }}" class="btn btn-primary text-white">Đăng nhập để ứng tuyển</a>
                                @else
                                    @can('viewAny', App\Models\Resume::class)
                                        @if (! $applicationEligibility['allowed'])
                                            <p class="alert alert-info" role="status">Bạn đã nộp hồ sơ hoặc đã sử dụng đủ lượt ứng tuyển.</p>
                                            <a href="{{ route('candidate.applications') }}" class="btn btn-outline-primary">Xem hồ sơ đã nộp</a>
                                        @elseif ($applicationResumes->isEmpty())
                                            <a href="{{ route('candidate.resumes') }}" class="btn btn-primary text-white">Tải CV để ứng tuyển</a>
                                        @else
                                            <button type="button" class="btn btn-primary text-white" data-toggle="modal" data-target="#apply-real-modal">Ứng tuyển ngay</button>
                                        @endif
                                    @else
                                        <p class="job-detail-account-note">Ứng tuyển bằng tài khoản ứng viên.</p>
                                    @endcan
                                @endguest
                            </div>
                            @include('Candidate.save-job-button', ['saveButtonClass' => 'btn btn-outline-primary job-detail-save', 'saveButtonLabel' => true])
                        </div>

                        <ul class="job-detail-meta">
                            <li>
                                <span class="icon-map-marker" aria-hidden="true"></span>
                                <span>{{ $job['location_detail'] ?: $job['location'] }}</span>
                            </li>
                            <li>
                                <span class="icon-building" aria-hidden="true"></span>
                                <span>{{ $job['mode'] }} · {{ $job['type'] }}</span>
                            </li>
                        </ul>
                        <div class="job-detail-taxonomy">
                            @if (! empty($job['skills']))
                                <div class="job-detail-taxonomy-row">
                                    <span class="job-detail-label">Kỹ năng</span>
                                    <div class="job-detail-skills">
                                        @foreach ($job['skills'] as $skill)
                                            <a href="{{ route('jobs', ['skill' => $skill]) }}" class="job-detail-skill">{{ $skill }}</a>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                            @if ($job['specialization'])
                                <div class="job-detail-taxonomy-row">
                                    <span class="job-detail-label">Chuyên môn</span>
                                    <span>{{ $job['specialization'] }}</span>
                                </div>
                            @endif
                            @if (! empty($jobCompany['industry']))
                                <div class="job-detail-taxonomy-row">
                                    <span class="job-detail-label">Lĩnh vực</span>
                                    <span>{{ $jobCompany['industry'] }}</span>
                                </div>
                            @endif
                        </div>
                    </section>

                    <section class="job-detail-card job-detail-description" aria-label="Nội dung tuyển dụng">
                        <nav class="job-detail-section-nav" aria-label="Mục nội dung">
                            <a href="#job-description">Mô tả</a>
                            <a href="#job-requirements">Yêu cầu</a>
                            <a href="#job-benefits">Quyền lợi</a>
                        </nav>
                        @foreach (['description' => 'Mô tả công việc', 'requirements' => 'Yêu cầu ứng viên', 'benefits' => 'Quyền lợi dành cho bạn'] as $field => $label)
                            <section class="job-detail-section" id="job-{{ $field }}" aria-labelledby="job-{{ $field }}-title">
                                <h2 class="job-detail-heading" id="job-{{ $field }}-title">{{ $label }}</h2>
                                <p class="company-profile-text">{{ $job[$field] ?: 'Nhà tuyển dụng chưa cập nhật nội dung này.' }}</p>
                            </section>
                        @endforeach
                    </section>
                </div>

                <aside class="col-lg-4" aria-label="Thông tin doanh nghiệp và vị trí">
                    <section class="job-detail-card" aria-labelledby="job-company-title">
                        <div class="job-detail-company">
                            @if ($job['logo_url'])
                                <img src="{{ $job['logo_url'] }}" alt="Logo {{ $job['company'] }}" width="72" height="72">
                            @else
                                <span class="job-detail-company-placeholder" aria-hidden="true">
                                    <span class="icon-building"></span>
                                </span>
                            @endif
                            <h2 id="job-company-title">
                                <a href="{{ $job['company_url'] }}">{{ $job['company'] }}</a>
                            </h2>
                        </div>
                        <a href="{{ $job['company_url'] }}" class="job-detail-company-profile">Xem thông tin công ty</a>
                        <dl class="job-detail-company-facts">
                            @foreach (['company_type' => 'Mô hình', 'industry' => 'Lĩnh vực', 'size' => 'Quy mô', 'country' => 'Quốc gia', 'working_hours' => 'Thời gian làm việc', 'ot_policy' => 'Chính sách OT', 'address' => 'Địa chỉ'] as $field => $label)
                                @if (! empty($jobCompany[$field]))
                                    <div>
                                        <dt>{{ $label }}</dt>
                                        <dd>{{ $jobCompany[$field] }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </section>

                    <section class="job-detail-card" aria-labelledby="job-overview-title">
                        <h2 class="job-detail-heading" id="job-overview-title">Thông tin công việc</h2>
                        <dl class="job-detail-company-facts">
                            @foreach (['position' => 'Vị trí', 'level' => 'Cấp bậc', 'experience' => 'Kinh nghiệm', 'location' => 'Địa điểm'] as $field => $label)
                                @if (! empty($job[$field]))
                                    <div>
                                        <dt>{{ $label }}</dt>
                                        <dd>{{ $job[$field] }}</dd>
                                    </div>
                                @endif
                            @endforeach
                            <div>
                                <dt>Số lượng tuyển</dt>
                                <dd>{{ $job['quantity'] }} người</dd>
                            </div>
                        </dl>
                    </section>
                </aside>
            </div>
        </div>
    </section>

    @if ($applicationEligibility['allowed'] && $applicationResumes->isNotEmpty())
        @include('Candidate.real-apply-modal')
    @endif
@endsection
