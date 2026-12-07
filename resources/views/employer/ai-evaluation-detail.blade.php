<section id="ai-evaluation" class="card p-4 mb-4" aria-labelledby="ai-evaluation-title"
    data-ai-key="evaluation-{{ $application->public_id }}"
    data-ai-state="{{ $ai['state'] }}"
    data-ai-url="{{ route('recruiter.evaluation-status', $application->public_id) }}"
    aria-live="polite">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 id="ai-evaluation-title" class="h4 mb-0">
            <i class="bi bi-stars me-2" aria-hidden="true"></i>
            Đánh giá phù hợp bằng AI
        </h2>
        <span class="badge-table {{ $ai['state'] === 'completed' ? 'success' : 'pending' }}">{{ $ai['label'] }}</span>
    </div>
    <p class="alert alert-light border">Điểm AI là mức độ phù hợp tham khảo, không phải xác suất trúng tuyển. Quyết định tuyển dụng thuộc về nhà tuyển dụng.</p>
    @include('employer.ai-screening-indicator')
    @if ($ai['result'])
        @php
            $result = $ai['result'];
            $metrics = [
                ['Điểm phù hợp', $result->score, 'fit', 'bullseye'],
                ['Tương đồng ngữ nghĩa', $result->semantic_score, 'semantic', 'diagram-3'],
                ['Mức độ khớp kỹ năng', $result->skill_score, 'skills', 'braces'],
            ];
            $skillGroups = [
                ['Kỹ năng có bằng chứng đáp ứng', $result->matched_skills, 'matched', 'check-circle', 'Chưa tìm thấy bằng chứng'],
                ['Kỹ năng yêu cầu chưa tìm thấy bằng chứng', $result->missing_skills, 'missing', 'search', 'Không có'],
            ];
        @endphp
        <div class="row g-3 mb-4">
            @foreach ($metrics as [$label, $score, $tone, $icon])
                @php
                    $value = max(0, min(100, (float) $score));
                    $formattedScore = number_format($value, 2, ',', '.');
                @endphp
                <div class="col-md-4">
                    <div class="ai-evaluation-metric ai-evaluation-metric-{{ $tone }}">
                        <h3 class="h6 mb-2">
                            <i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i>
                            {{ $label }}
                        </h3>
                        @if ($score === null)
                            <p class="text-body-secondary mb-0">Không áp dụng</p>
                        @else
                            <p class="ai-evaluation-score mb-2" aria-hidden="true">
                                {{ $formattedScore }}<span class="fs-6 fw-normal text-body-secondary">/100</span>
                            </p>
                            <div class="progress ai-evaluation-progress" role="progressbar" aria-label="{{ $label }}"
                                aria-valuenow="{{ $value }}" aria-valuemin="0" aria-valuemax="100"
                                aria-valuetext="{{ $formattedScore }} trên 100">
                                <div class="progress-bar" style="width: {{ $value }}%"></div>
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <p class="small text-body-secondary">
            {{ $result->skill_score === null ? '100% điểm ngữ nghĩa · Không có kỹ năng yêu cầu.' : '60% điểm ngữ nghĩa + 40% điểm kỹ năng.' }}
        </p>
        <div class="row g-3 mb-3">
            @foreach ($skillGroups as [$label, $skills, $tone, $icon, $emptyText])
                <div class="col-md-6">
                    <div class="ai-evaluation-skill-group ai-evaluation-skill-group-{{ $tone }}">
                        <h3 class="h6 mb-2">
                            <i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i>
                            {{ $label }}
                        </h3>
                        @php($skillNames = collect($skills)->pluck('name')->filter())
                        @if ($skillNames->isNotEmpty())
                            <ul class="list-unstyled d-flex flex-wrap gap-2 mb-0" role="list">
                                @foreach ($skillNames as $name)
                                    <li class="ai-evaluation-skill">{{ $name }}</li>
                                @endforeach
                            </ul>
                        @else
                            <p class="small text-body-secondary mb-0">{{ $emptyText }}</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <p class="small text-body-secondary mb-2">
            Đánh giá lúc {{ \App\Support\DisplayDate::format($result->evaluated_at) }} · Công thức {{ $result->formula_version }}
        </p>
    @elseif (in_array($ai['state'], ['pending', 'processing']))
        <p>AI đang chờ hoặc đang xử lý. Kết quả sẽ tự cập nhật trong khi bạn xử lý hồ sơ.</p>
    @else
        <p>{{ $ai['message'] ?? 'Chưa có điểm hợp lệ cho dữ liệu hiện tại. Có thể yêu cầu đánh giá riêng hồ sơ này.' }}</p>
    @endif
    @if (! in_array($ai['state'], ['completed', 'pending', 'processing']))
        <form method="post" data-ai-action action="{{ route('recruiter.application-evaluate', $application->public_id) }}" class="mb-3">
            @csrf
            <button type="submit" class="btn btn-primary" @disabled(! $ai['evaluation_enabled'])>
                <i class="bi bi-stars me-1" aria-hidden="true"></i>
                {{ $ai['state'] === 'not_evaluated' ? 'Yêu cầu đánh giá AI' : 'Thử đánh giá lại' }}
            </button>
        </form>
    @endif
    <p class="mb-0">Tin ứng tuyển: <strong>{{ $application->jobVersion->title }}</strong> · Phiên bản V{{ $application->jobVersion->version_number }}</p>
</section>
