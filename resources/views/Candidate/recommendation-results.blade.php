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
                <div class="recommendation-score-card d-block">
                    <div class="row">
                        @foreach (['score' => 'Điểm phù hợp', 'semantic_score' => 'Điểm ngữ nghĩa', 'skill_score' => 'Điểm kỹ năng'] as $field => $label)
                            <div class="col-md-4 mb-3">
                                <span class="recommendation-score-label">{{ $label }}</span>
                                @if ($recommendation[$field] !== null)
                                    <div class="recommendation-score-number">
                                        <span>{{ number_format((float) $recommendation[$field], 2, ',', '.') }}</span>
                                        <small>/100</small>
                                    </div>
                                    <div class="recommendation-score-track"
                                        style="--match-score: {{ max(0, min(100, (float) $recommendation[$field])) }}%"
                                        role="progressbar" aria-label="{{ $label }}"
                                        aria-valuenow="{{ $recommendation[$field] }}" aria-valuemin="0" aria-valuemax="100">
                                        <span></span>
                                    </div>
                                @else
                                    <p class="text-muted mb-0">Không áp dụng</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <p class="small text-muted">
                        {{ $recommendation['skill_score'] === null ? '100% điểm ngữ nghĩa · Không có kỹ năng yêu cầu.' : '60% điểm ngữ nghĩa + 40% điểm kỹ năng.' }}
                    </p>
                    <div class="row border-top pt-3">
                        <div class="col-md-6 mb-2">
                            <h3 class="h6">Kỹ năng phù hợp</h3>
                            @forelse ($recommendation['matched'] as $skill)
                                <span class="badge badge-success text-wrap mr-1 mb-1">{{ $skill }}</span>
                            @empty
                                <p class="small text-muted mb-0">Chưa tìm thấy kỹ năng phù hợp.</p>
                            @endforelse
                        </div>
                        <div class="col-md-6 mb-2">
                            <h3 class="h6">Kỹ năng chưa tìm thấy bằng chứng trong CV</h3>
                            @forelse ($recommendation['missing'] as $skill)
                                <span class="badge badge-warning text-wrap mr-1 mb-1">{{ $skill }}</span>
                            @empty
                                <p class="small text-muted mb-0">Không có.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </article>
        @empty
            @include('Candidate.empty-state', [
                'emptyTitle' => 'Chưa có tin đủ dữ liệu phù hợp với bộ lọc',
                'emptyDescription' => 'Các tin thiếu kết quả phân tích hợp lệ hoặc chưa chốt được kỹ năng yêu cầu sẽ chưa được tính điểm. Bạn có thể kiểm tra lại đề xuất sau khi dữ liệu AI được cập nhật.',
            ])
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
