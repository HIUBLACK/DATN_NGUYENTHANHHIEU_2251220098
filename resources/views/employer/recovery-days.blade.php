@php
    $daysRemaining = \App\Support\RecoveryWindow::daysRemaining($removedAt);
@endphp

@if ($daysRemaining === 0)
    <small class="d-block text-danger">Đã hết hạn khôi phục</small>
@elseif ($daysRemaining <= 3)
    <small class="d-block text-warning-emphasis fw-semibold">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        Sắp hết hạn · Còn {{ $daysRemaining }} ngày
    </small>
@else
    <small class="d-block text-muted">Còn {{ $daysRemaining }} ngày để khôi phục</small>
@endif
