@can('open', [\App\Models\Conversation::class, $application, $application->conversation])
    <form method="post" action="{{ route($messageRoute.'.messages.start', $application->public_id) }}">
        @csrf
        <button type="submit" class="btn btn-outline-primary">Nhắn tin</button>
    </form>
@endcan
