<div data-ai-key="job-ai-{{ $version->id }}"
    data-ai-state="{{ $state }}"
    data-ai-url="{{ route('recruiter.job-ai-status', [$version->job_id, $version->id]) }}"
    aria-live="polite">
    <p class="small mb-2">
        Phân tích tin bằng AI · V{{ $version->version_number }}:
        {{ ['pending' => 'Chờ phân tích', 'processing' => 'Đang phân tích', 'completed' => 'Hoàn thành', 'failed' => 'Phân tích thất bại', 'stale' => 'Đã có phiên bản tin mới'][$state] ?? 'Chưa phân tích' }}
    </p>
    @if ($state === 'completed' && $version->ai_analysis_result)
        <details class="mb-2" open>
            <summary>Xem kết quả phân tích tin</summary>
            <div class="mt-3">
                @if (($version->ai_analysis_result['skill_resolution']['state'] ?? null) === 'insufficient')
                    <p class="text-warning">Chưa đủ bằng chứng để chốt kỹ năng yêu cầu. Chưa tính điểm phù hợp cho phiên bản này.</p>
                @elseif (($version->ai_analysis_result['skill_resolution']['state'] ?? null) === 'none')
                    @if (($version->ai_analysis_result['skill_resolution']['semantic_only_reason'] ?? null) === 'outside_catalog')
                        <p class="text-muted">Kỹ năng được nhận diện chưa có trong danh mục. Điểm phù hợp dùng 100% điểm ngữ nghĩa; điểm kỹ năng không áp dụng.</p>
                    @else
                        <p class="text-muted">Không có kỹ năng yêu cầu. Điểm phù hợp dùng 100% điểm ngữ nghĩa.</p>
                    @endif
                @endif
                @include('partials.ai-analysis-result', [
                    'sections' => array_diff_key(\App\Services\AIOllamaService::JOB_SECTIONS, ['preferred_skills' => true]),
                    'result' => $version->ai_analysis_result,
                ])
            </div>
        </details>
    @endif
</div>
