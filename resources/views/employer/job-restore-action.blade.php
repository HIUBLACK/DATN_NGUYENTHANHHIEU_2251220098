@can('restore', $job)
    <form method="post" action="{{ route('recruiter.job-restore', $job->id) }}">
        @csrf
        <input type="hidden" name="job_updated_at" value="{{ $job->getRawOriginal('updated_at') }}">
        <button class="btn btn-sm btn-outline-primary" type="submit">
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
            Khôi phục
        </button>
    </form>
@endcan
