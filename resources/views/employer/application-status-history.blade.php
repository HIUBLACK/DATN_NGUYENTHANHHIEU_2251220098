<div class="card p-4" data-ai-key="application-history-{{ $application->public_id }}"
    data-ai-url="{{ route('recruiter.evaluation-status', $application->public_id) }}"
    aria-live="polite">
    <h2 class="h5 mb-4">Lịch sử xử lý</h2>
    <ol class="recruiter-timeline">
        @foreach ($application->statusHistories->sortBy('id') as $event)
            <li>
                <strong>{{ $statusLabels[$event->new_status->value] }}</strong>
                <p class="small mb-0">{{ \App\Support\DisplayDate::format($event->created_at) }} · {{ $event->actor->name }}</p>
                @if ($event->note)
                    <p class="small mb-0">{{ $event->note }}</p>
                @endif
            </li>
        @endforeach
    </ol>
</div>
