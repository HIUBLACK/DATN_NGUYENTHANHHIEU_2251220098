<div class="modal fade" id="archive-{{ $application->public_id }}" tabindex="-1"
    aria-labelledby="archive-title-{{ $application->public_id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="{{ route('recruiter.application-archive', $application->public_id) }}">
            @csrf
            <input type="hidden" name="updated_at" value="{{ $application->getRawOriginal('updated_at') }}">
            <div class="modal-header">
                <h2 class="modal-title h5" id="archive-title-{{ $application->public_id }}">Lưu trữ hồ sơ ứng tuyển?</h2>
                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body">
                <p class="fw-semibold">{{ $application->candidate->name }} · {{ $application->jobVersion->title }}</p>
                <p class="mb-0">Hồ sơ sẽ rời danh sách quản lý mặc định. Trạng thái và lịch sử được giữ lại. Bạn có thể khôi phục trong mục Đã lưu trữ.</p>
                <p class="mt-2 mb-0">Bạn có thể khôi phục hồ sơ trong {{ \App\Support\RecoveryWindow::DAYS }} ngày kể từ lúc lưu trữ.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary">Xác nhận lưu trữ</button>
            </div>
        </form>
    </div>
</div>
