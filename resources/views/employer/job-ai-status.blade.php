<div data-ai-key="job-ai-{{ $version->id }}"
    data-ai-state="{{ $state }}"
    data-ai-url="{{ route('recruiter.job-ai-status', [$version->job_id, $version->id]) }}"
    aria-live="polite">
    <p class="small mb-2">
        Phân tích tin bằng AI · V{{ $version->version_number }}:
        {{ ['pending' => 'Chờ phân tích', 'processing' => 'Đang phân tích', 'completed' => 'Hoàn thành', 'failed' => 'Phân tích thất bại', 'stale' => 'Đã có phiên bản tin mới'][$state] ?? 'Chưa phân tích' }}
    </p>
    @if ($state === 'completed' && $version->ai_analysis_result)
        <details class="mb-2">
            <summary>Xem kết quả phân tích tin</summary>
            @foreach (\App\Services\AIOllamaService::JOB_SECTIONS as $key => $label)
                @if (! empty($version->ai_analysis_result[$key]))
                    <p class="small fw-bold mb-1">{{ $label }}</p>
                    <ul class="small">
                        @foreach ($version->ai_analysis_result[$key] as $item)
                            <li>{{ $item['text'] }}</li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
        </details>
    @endif
</div>
