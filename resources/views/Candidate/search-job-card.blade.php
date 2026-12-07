<article class="search-job-card">
    <a
        href="{{ route(($job['real'] ?? false) ? 'jobs.show' : 'jobs.demo', $job['id']) }}"
        class="search-job-card-link"
        aria-label="Xem chi tiết {{ $job['title'] }}"
    ></a>
    <div class="search-job-card-top">
        @if ($job['real'] ?? false)
            @if ($job['logo_url'])
                <img src="{{ $job['logo_url'] }}" alt="Logo {{ $job['company'] }}" class="search-job-logo" loading="lazy">
            @else
                <span class="search-job-logo" aria-hidden="true">DN</span>
            @endif
        @else
            <img src="{{ asset('jobboard/images/'.$job['logo']) }}" alt="Logo minh họa {{ $job['company'] }}" class="search-job-logo" loading="lazy">
        @endif
        <div class="search-job-identity">
            <h3>
                <a href="{{ route(($job['real'] ?? false) ? 'jobs.show' : 'jobs.demo', $job['id']) }}">{{ $job['title'] }}</a>
            </h3>
            <p>{{ $job['company'] }}</p>
        </div>
        <div class="search-job-card-save">
            @include('Candidate.save-job-button')
        </div>
    </div>
    <p class="search-job-salary">
        <span class="icon-money mr-2" aria-hidden="true"></span>
        {{ $job['salary_min'] }}–{{ $job['salary_max'] }} triệu/tháng
    </p>
    <div class="search-job-meta">
        <span>
            <span class="icon-map-marker mr-1" aria-hidden="true"></span>
            {{ $job['location'] }}
        </span>
        <span>{{ $job['level'] }}</span>
        <span>{{ $job['mode'] }}</span>
        <span>{{ $job['type'] }}</span>
    </div>
    <p class="search-job-skills">{{ implode(' · ', $job['skills']) }}</p>
    <div class="search-job-status">
        <span class="badge {{ $job['status'] === 'open' ? 'badge-primary' : 'badge-secondary' }}">{{ $statusLabels[$job['status']] }}</span>
        <span>
            <span class="icon-calendar mr-1" aria-hidden="true"></span>
            Hạn: {{ $job['deadline']->format('d/m/Y') }}
        </span>
        @if (! empty($job['published_at']))
            <span>
                <span class="icon-clock-o mr-1" aria-hidden="true"></span>
                Đăng {{ \App\Support\DisplayDate::format($job['published_at'], 'd/m/Y H:i') }}
            </span>
        @endif
    </div>
</article>
