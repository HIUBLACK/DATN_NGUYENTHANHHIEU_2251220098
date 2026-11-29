@extends('Candidate.master')

@section('content')
    <section class="site-section candidate-account-page">
        <div class="container">
            <div class="account-page-heading"><span class="icon-heart" aria-hidden="true"></span><div><h2>Việc làm đã lưu</h2><p>Các cơ hội bạn muốn xem lại</p></div></div>
            @forelse ($savedJobs as $savedJob)
                @if ($savedJob['card'])
                    <ul class="job-listings saved-job-list mb-2">
                        @include('Candidate.job-row', ['job' => $savedJob['card'], 'recommendationView' => true, 'savedView' => true])
                    </ul>
                    <p class="saved-date">Đã lưu ngày {{ \App\Support\DisplayDate::format($savedJob['saved_at']) }}</p>
                @else
                    <div class="account-item-card saved-unavailable-card mb-3">
                        <h2 class="h5">Công việc không khả dụng</h2>
                        <p>Tin đã được ẩn. Nội dung chi tiết không được công khai.</p>
                        <form action="{{ route('candidate.unsave', $savedJob['job_id']) }}" method="post">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-light">Bỏ lưu</button>
                        </form>
                    </div>
                @endif
            @empty
                @include('Candidate.empty-state', ['emptyTitle' => 'Chưa có việc làm đã lưu'])
            @endforelse
            {{ $savedJobs->links('pagination::bootstrap-4') }}
        </div>
    </section>
@endsection
