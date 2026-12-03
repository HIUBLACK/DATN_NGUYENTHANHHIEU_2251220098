@php
    $activity = $job->status->value;
    $expired = in_array($activity, ['open', 'paused'], true) && $job->hasExpired();
    $tone = ($expired || $job->deleted_at) ? 'danger' : match ($activity) {
        'open' => 'success',
        'paused' => 'warning',
        'blocked' => 'danger',
        'draft' => 'info',
        default => 'secondary',
    };
@endphp

<span class="badge rounded-pill bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis">
    @if ($job->deleted_at)
        Đã xóa
    @else
        {{ $expired ? 'Hết hạn' : App\Support\JobInput::STATUSES[$activity] }}
    @endif
</span>
