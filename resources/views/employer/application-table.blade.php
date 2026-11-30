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
<div class="mt-4">
    {{ $applications->links('pagination::bootstrap-5') }}
</div>
