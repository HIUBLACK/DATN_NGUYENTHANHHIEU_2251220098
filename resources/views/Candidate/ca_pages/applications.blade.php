@extends('Candidate.master')

@section('content')
    <section class="site-section candidate-account-page">
        <div class="container">
            <div class="account-page-heading">
                <span class="icon-paper-plane" aria-hidden="true"></span>
                <div><h2>Việc đã ứng tuyển</h2><p>{{ $applications->total() }} hồ sơ đang được theo dõi</p></div>
            </div>
            @forelse ($applications as $application)
                <article class="account-item-card application-item-card" id="application-{{ $application->public_id }}">
                    <a class="application-card-link" href="{{ route('candidate.application-detail', $application->public_id) }}" aria-label="Xem hồ sơ ứng tuyển {{ $application->jobVersion->title }}"></a>
                    <div class="account-item-icon"><span class="icon-file-text" aria-hidden="true"></span></div>
                    <div class="account-item-content">
                        <h3>{{ $application->jobVersion->title }}</h3>
                        <p class="account-item-subtitle">{{ $application->job->company->name }}</p>
                        <div class="account-item-meta"><span>{{ \App\Support\DisplayDate::format($application->applied_at) }}</span><span>Lượt {{ $application->attempt_no }}/2</span></div>
                    </div>
                    <div class="account-item-actions">
                        <span class="account-status">{{ $statusLabels[$application->status->value] }}</span>
                    </div>
                </article>
            @empty
                @include('Candidate.empty-state', ['emptyTitle' => 'Chưa có hồ sơ ứng tuyển'])
            @endforelse
            {{ $applications->links() }}
        </div>
    </section>
@endsection
