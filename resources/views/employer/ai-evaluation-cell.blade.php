<div data-ai-key="evaluation-{{ $application->public_id }}"
    data-ai-state="{{ $ai['state'] }}"
    aria-live="polite">
    @if ($ai['result'])
        <strong>{{ number_format($ai['result']->score, 2, ',', '.') }}/100</strong>
    @endif
    <p class="text-muted-green mb-0">{{ $ai['label'] }}</p>
    @include('employer.ai-screening-indicator')
</div>
