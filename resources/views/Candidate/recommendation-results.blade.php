<div data-ai-key="recommendations"
    data-ai-state="{{ $recommendationState }}"
    data-ai-url="{{ route('candidate.recommendation-status', array_filter(request()->only('location', 'mode', 'page') + ['run' => $recommendationRunId])) }}"
    aria-live="polite">
    <div class="recommendation-controls">
        <div class="recommendation-current-resume">
            <span class="icon-file-text" aria-hidden="true"></span>
            <span>CV chính: <strong>{{ $recommendationResume ?? 'Chưa có' }}</strong></span>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('candidate.resumes') }}">Thay đổi CV chính</a>
        <form method="post" data-ai-action action="{{ route('candidate.recommendations.refresh', request()->only('page')) }}">
            @csrf
            <input type="hidden" name="location" value="{{ request('location') }}">
            <input type="hidden" name="mode" value="{{ request('mode') }}">
            <button class="btn btn-primary text-white" type="submit">Kiểm tra lại đề xuất</button>
        </form>
    </div>
    @if ($recommendationState === 'completed')
        @forelse ($recommendations as $recommendation)
            <article class="recommendation-job-card">
                <ul class="job-listings mb-0">
                    @include('Candidate.job-row', ['job' => $recommendation['job'], 'recommendationView' => true])
                </ul>
                <div class="recommendation-score-card" style="--match-score: {{ max(0, min(100, (int) $recommendation['score'])) }}%">
                    <span class="recommendation-score-label">Độ phù hợp</span>
                    <div class="recommendation-score-number"><span>{{ $recommendation['score'] }}</span><small>%</small></div>
                    <div class="recommendation-score-track" role="img" aria-label="Điểm phù hợp {{ $recommendation['score'] }} phần trăm"><span></span></div>
                </div>
            </article>
        @empty
            @include('Candidate.empty-state', ['emptyTitle' => 'Chưa có tin đủ dữ liệu phù hợp với bộ lọc'])
        @endforelse
        {{ $recommendations->links() }}
    @else
        @include('Candidate.empty-state', [
            'emptyTitle' => $recommendationMessage,
            'emptyDescription' => 'Kết quả tự cập nhật khi tác vụ hoàn tất. Có thể thử lại tác vụ lỗi sau ít nhất 60 giây.',
            'emptyUrl' => route('candidate.resumes'),
            'emptyAction' => 'Hoàn thiện CV',
        ])
    @endif
</div>
