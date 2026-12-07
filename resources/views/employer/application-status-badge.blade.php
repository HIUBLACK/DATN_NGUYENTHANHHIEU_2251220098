<span data-ai-key="application-status-{{ $application->public_id }}"
    class="badge-table {{ $statusTones[$application->status->value] }}" aria-live="polite">
    {{ $statusLabels[$application->status->value] }}
</span>
