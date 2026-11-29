<div data-ai-key="application-status-{{ $application->public_id }}"
    data-ai-url="{{ route('recruiter.evaluation-status', $application->public_id) }}"
    aria-live="polite">
    <div class="mb-3">
        <span class="badge-table {{ $statusTones[$application->status->value] }}">{{ $statusLabels[$application->status->value] }}</span>
    </div>
    <div class="recruiter-actions">
        @foreach ($nextStatuses as $status)
            <form method="post" action="{{ route('recruiter.application-status', $application->public_id) }}" data-application-confirm="Chuyển hồ sơ sang {{ $statusLabels[$status] }}?">
                @csrf
                <input type="hidden" name="status" value="{{ $status }}">
                <input type="hidden" name="expected_status" value="{{ $application->status->value }}">
                <input type="hidden" name="updated_at" value="{{ $application->updated_at->format('Y-m-d H:i:s.u') }}">
                <button type="submit" class="btn btn-outline-dark">{{ $statusLabels[$status] }}</button>
            </form>
        @endforeach
        @if (empty($nextStatuses))
            <span class="text-muted-green">Trạng thái kết thúc; không thể chuyển tiếp.</span>
        @endif
    </div>
</div>
