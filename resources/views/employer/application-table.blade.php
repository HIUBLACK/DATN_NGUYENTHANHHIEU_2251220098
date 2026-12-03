<p id="application-count">{{ $applications->total() }} hồ sơ ứng tuyển</p>
<div class="table-card-custom">
    <div class="table-responsive">
        <table class="table-custom">
            <thead>
                <tr>
                    <th scope="col" class="recruiter-order">STT</th>
                    <th>Ứng viên / Vị trí</th>
                    <th>Ngày ứng tuyển</th>
                    <th>Trạng thái</th>
                    <th>Điểm AI / Đánh giá</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody id="application-table-body"
                data-ai-url="{{ route('recruiter.evaluations-status', ['ids' => $applications->pluck('public_id')->all()]) }}">
                @forelse ($applications as $application)
                    <tr>
                        <td class="recruiter-order">{{ $applications->firstItem() + $loop->index }}</td>
                        <td>
                            <a href="{{ route('recruiter.application-detail', ['id' => $application->public_id]) }}">{{ $application->candidate->name }}</a>
                            <p class="small mb-0">{{ $application->jobVersion->title }}</p>
                        </td>
                        <td>
                            {{ \App\Support\DisplayDate::format($application->applied_at) }}
                            <p class="small mb-0">Lượt {{ $application->attempt_no }}/2</p>
                            @if ($application->recruiter_archived_at)
                                <p class="small mb-0 text-muted">
                                    Đã lưu trữ {{ \App\Support\DisplayDate::format($application->recruiter_archived_at) }}
                                </p>
                                @include('employer.recovery-days', ['removedAt' => $application->recruiter_archived_at])
                            @endif
                        </td>
                        <td>
                            @include('employer.application-status-badge')
                        </td>
                        <td>
                            @include('employer.ai-evaluation-cell', ['ai' => $aiSummaries[$application->id]])
                        </td>
                        <td>
                            <div class="recruiter-actions">
                                <a class="btn btn-light btn-sm" href="{{ route('recruiter.application-detail', ['id' => $application->public_id]) }}">
                                    <i class="bi bi-person-lines-fill" aria-hidden="true"></i> Chi tiết
                                </a>
                                <a class="btn btn-outline-dark btn-sm" href="{{ route('recruiter.application-pdf', $application->public_id) }}" target="_blank" rel="noopener">
                                    <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Xem CV
                                </a>
                                @if ($application->recruiter_archived_at)
                                    @can('restoreArchive', $application)
                                        <form method="post" action="{{ route('recruiter.application-restore', $application->public_id) }}">
                                            @csrf
                                            <input type="hidden" name="updated_at" value="{{ $application->getRawOriginal('updated_at') }}">
                                            <button type="submit" class="btn btn-outline-primary btn-sm">
                                                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Khôi phục
                                            </button>
                                        </form>
                                    @endcan
                                @else
                                    @can('manageArchive', $application)
                                        <button type="button" class="btn btn-outline-secondary btn-sm"
                                            data-bs-toggle="modal" data-bs-target="#archive-{{ $application->public_id }}">
                                            <i class="bi bi-archive" aria-hidden="true"></i> Lưu trữ
                                        </button>
                                    @endcan
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center p-4">Không có hồ sơ phù hợp.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@unless ($showArchived)
    @foreach ($applications as $application)
        @can('manageArchive', $application)
            @include('employer.application-archive-modal')
        @endcan
    @endforeach
@endunless
<div class="mt-4">
    {{ $applications->links('pagination::bootstrap-5') }}
</div>
