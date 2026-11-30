@php
    $activity = $job->status->value;
    $expired = in_array($activity, ['open', 'paused'], true) && $job->hasExpired();
    $tone = $expired ? 'danger' : match ($activity) {
        'open' => 'success',
        'paused' => 'warning',
        'blocked' => 'danger',
        'draft' => 'info',
        default => 'secondary',
    };
@endphp

<span class="badge rounded-pill bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis">
    {{ $expired ? 'Hết hạn' : App\Support\JobInput::STATUSES[$activity] }}
</span>
