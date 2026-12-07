@extends('Candidate.master')

@section('content')
    <section class="site-section">
        <div class="container">
            <article class="application-detail-card">
                <div class="application-detail-main">
                    <div class="application-detail-heading">
                        <span class="icon-briefcase" aria-hidden="true"></span>
                        <div>
                            <h2>{{ $application->jobVersion->title }}</h2>
                            <p>{{ $application->job->company->name }}</p>
                        </div>
                    </div>
                    <div class="application-detail-facts">
                        <span>Phiên bản tin V{{ $application->jobVersion->version_number }}</span>
                        <span>Lượt {{ $application->attempt_no }}/2</span>
                        <span>Nộp ngày {{ \App\Support\DisplayDate::format($application->applied_at) }}</span>
                    </div>
                    <div class="application-resume-panel">
                        <span class="icon-file-text" aria-hidden="true"></span>
                        <div><strong>CV đã nộp</strong><p>{{ $application->resume_snapshot_filename }} · Phiên bản {{ $application->resume_revision }}</p></div>
                    </div>
                    <div class="application-detail-actions">
                        @include('shared.messaging-start', ['messageRoute' => 'candidate'])
                        <a href="{{ route('candidate.snapshot', $application->public_id) }}" target="_blank" rel="noopener" class="btn btn-primary text-white"><span class="icon-eye mr-2" aria-hidden="true"></span>Xem CV đã nộp</a>
                        <a href="{{ route('candidate.snapshot', [$application->public_id, 'download' => 1]) }}" class="btn btn-outline-primary"><span class="icon-download mr-2" aria-hidden="true"></span>Tải CV</a>
                    </div>
                    @if ($application->cover_letter)
                        <div class="application-cover-letter">
                            <h3>Thư giới thiệu</h3>
                            <p class="company-profile-text">{{ $application->cover_letter }}</p>
                        </div>
                    @endif
                    <div class="application-footer-actions">
                        <a href="{{ route('candidate.applications') }}" class="btn btn-light"><span class="icon-arrow-left mr-2" aria-hidden="true"></span>Quay lại danh sách</a>
                        @can('withdraw', $application)
                            <form method="post" action="{{ route('candidate.withdraw', $application->public_id) }}" data-confirm="Xác nhận rút hồ sơ? Bạn chỉ được ứng tuyển lại một lần sau khi rút lượt đầu.">
                                @csrf
                                <button type="submit" class="btn btn-outline-danger">Rút hồ sơ</button>
                            </form>
                        @endcan
                    </div>
                    @if ($application->status->value === 'withdrawn' && $application->attempt_no === 1)
                        <div class="application-reapply-note">
                            <p>Bạn có thể ứng tuyển lại một lần nếu tin còn nhận hồ sơ.</p>
                            <a href="{{ route('jobs.show', $application->job_id) }}" class="btn btn-outline-primary">Kiểm tra tin và ứng tuyển lại</a>
                        </div>
                    @endif
                </div>
                <aside class="application-history-panel">
                    <h3><span class="icon-time mr-2" aria-hidden="true"></span>Lịch sử trạng thái</h3>
                    <ol class="application-history-list">
                        @foreach ($application->statusHistories->sortBy('id') as $event)
                            @php
                                $historyStatus = $event->new_status->value;
                                $historyIcon = [
                                    'applied' => 'icon-paper-plane',
                                    'reviewing' => 'icon-search',
                                    'interview' => 'icon-calendar',
                                    'hired' => 'icon-check-circle',
                                    'rejected' => 'icon-close',
                                    'withdrawn' => 'icon-undo',
                                ][$historyStatus] ?? 'icon-info';
                            @endphp
                            <li class="application-history-item status-{{ $historyStatus }}">
                                <span class="application-history-icon {{ $historyIcon }}" aria-hidden="true"></span>
                                <div><strong>{{ $statusLabels[$historyStatus] }}</strong><time>{{ \App\Support\DisplayDate::format($event->created_at) }}</time></div>
                            </li>
                        @endforeach
                    </ol>
                </aside>
            </article>
        </div>
    </section>
@endsection
