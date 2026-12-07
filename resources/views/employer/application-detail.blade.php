@extends('employer.layout')

@section('content')
    <div id="application-detail-content">
        <section class="card p-3 p-md-4 mb-4" aria-labelledby="applicant-name">
            <h2 class="h3 fw-bold text-break mb-2" id="applicant-name">{{ $application->candidate->name }}</h2>
            <p class="text-muted text-break mb-0">
                <i class="bi bi-briefcase me-1" aria-hidden="true"></i>
                {{ $application->jobVersion->title }}
            </p>
        </section>

        <ul class="nav nav-tabs flex-wrap mb-4" role="tablist" aria-label="Chi tiết hồ sơ ứng tuyển">
            @foreach ([
                'overview' => ['Tổng quan', 'person-lines-fill'],
                'cv' => ['CV đã nộp', 'file-earmark-pdf'],
                'evaluation' => ['Đánh giá AI', 'stars'],
                'history' => ['Lịch sử xử lý', 'clock-history'],
                'notes' => ['Ghi chú nội bộ', 'journal-text'],
            ] as $tab => [$label, $icon])
                <li class="nav-item" role="presentation">
                    <button @class(['nav-link', 'active' => $activeTab === $tab])
                        id="application-tab-{{ $tab }}" type="button" role="tab"
                        data-bs-toggle="tab" data-bs-target="#application-panel-{{ $tab }}"
                        aria-controls="application-panel-{{ $tab }}" aria-selected="{{ $activeTab === $tab ? 'true' : 'false' }}">
                        <i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i>
                        {{ $label }}
                    </button>
                </li>
            @endforeach
        </ul>

        <div class="tab-content">
            <div @class(['tab-pane', 'show active' => $activeTab === 'overview'])
                id="application-panel-overview" role="tabpanel" aria-labelledby="application-tab-overview" tabindex="0">
                <section class="card p-3 p-md-4 mb-3" aria-labelledby="application-info-title">
                    <h2 class="h5 mb-3" id="application-info-title">Thông tin ứng tuyển</h2>
                    <dl class="row gy-2 mb-0">
                        <div class="col-md-6">
                            <dt class="small text-muted">Email</dt>
                            <dd class="text-break">{{ $application->candidate->email }}</dd>
                        </div>
                        <div class="col-md-6">
                            <dt class="small text-muted">Số điện thoại</dt>
                            <dd>{{ $application->candidate->candidateProfile?->phone ?: 'Chưa cung cấp' }}</dd>
                        </div>
                        <div class="col-md-6">
                            <dt class="small text-muted">Ngày ứng tuyển</dt>
                            <dd>{{ \App\Support\DisplayDate::format($application->applied_at) }}</dd>
                        </div>
                        <div class="col-md-6">
                            <dt class="small text-muted">Lượt nộp và phiên bản tin</dt>
                            <dd>Lượt {{ $application->attempt_no }}/2 · V{{ $application->jobVersion->version_number }}</dd>
                        </div>
                    </dl>
                    <div class="border-top pt-3">
                        <h3 class="h6 mb-3">Trạng thái và thao tác</h3>
                        @include('employer.application-status-actions')
                        <div class="mt-2">
                            @include('shared.messaging-start', ['messageRoute' => 'recruiter'])
                        </div>
                    </div>
                </section>
                @if ($application->cover_letter)
                    <section class="card p-3 p-md-4">
                        <h2 class="h5">Thư giới thiệu</h2>
                        <p class="recruiter-content-text mb-0">{{ $application->cover_letter }}</p>
                    </section>
                @endif
            </div>

            <div @class(['tab-pane', 'show active' => $activeTab === 'cv'])
                id="application-panel-cv" role="tabpanel" aria-labelledby="application-tab-cv" tabindex="0">
                <section class="card p-3 p-md-4">
                    <h2 class="h5 mb-2">CV đã nộp</h2>
                    <p class="small text-muted text-break">
                        {{ $application->resume_snapshot_filename }} · CV phiên bản {{ $application->resume_revision }} tại thời điểm nộp
                    </p>
                    <div class="recruiter-actions mb-3">
                        <a href="{{ route('recruiter.application-pdf', $application->public_id) }}" target="_blank" rel="noopener" class="btn btn-outline-dark">
                            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                            Mở PDF
                        </a>
                        <a href="{{ route('recruiter.application-pdf', [$application->public_id, 'download' => 1]) }}" class="btn btn-light">
                            <i class="bi bi-download" aria-hidden="true"></i>
                            Tải CV
                        </a>
                    </div>
                    <iframe title="CV PDF đã nộp" class="recruiter-pdf" loading="lazy"
                        src="{{ route('recruiter.application-pdf', $application->public_id) }}"></iframe>
                </section>
            </div>

            <div @class(['tab-pane', 'show active' => $activeTab === 'evaluation'])
                id="application-panel-evaluation" role="tabpanel" aria-labelledby="application-tab-evaluation" tabindex="0">
                @include('employer.ai-evaluation-detail')
            </div>

            <div @class(['tab-pane', 'show active' => $activeTab === 'history'])
                id="application-panel-history" role="tabpanel" aria-labelledby="application-tab-history" tabindex="0">
                @include('employer.application-status-history')
            </div>

            <div @class(['tab-pane', 'show active' => $activeTab === 'notes'])
                id="application-panel-notes" role="tabpanel" aria-labelledby="application-tab-notes" tabindex="0">
                <div class="card p-3 p-md-4" id="application-note-card">
                    <h2 class="h5 mb-3">
                        <i class="bi bi-journal-text me-2" aria-hidden="true"></i>
                        Ghi chú nội bộ
                    </h2>
                    <form id="application-note-form" method="post" action="{{ route('recruiter.application-note', $application->public_id) }}">
                        @csrf
                        <label for="application-note" class="form-label-custom">Nội dung ghi chú <span class="text-danger">*</span></label>
                        <textarea id="application-note" name="content" class="form-control-custom mb-3" rows="3" maxlength="2000" required>{{ old('note_id') ? '' : old('content') }}</textarea>
                        <button class="btn-dark-custom" type="submit">Thêm ghi chú</button>
                    </form>
                    <div id="application-notes" class="mt-4">
                        @forelse ($application->notes->sortByDesc('id') as $note)
                            <article class="recruiter-note">
                                <p class="recruiter-content-text">{{ $note->content }}</p>
                                <p class="small mb-0">{{ \App\Support\DisplayDate::format($note->created_at) }} · {{ $note->recruiter->name }}</p>
                                <details class="mt-2" @if ((string) old('note_id') === (string) $note->id) open @endif>
                                    <summary>Chỉnh sửa ghi chú</summary>
                                    <form method="post" action="{{ route('recruiter.application-note', $application->public_id) }}" class="mt-2">
                                        @csrf
                                        <input type="hidden" name="note_id" value="{{ $note->id }}">
                                        <input type="hidden" name="note_updated_at" value="{{ $note->updated_at->format('Y-m-d H:i:s.u') }}">
                                        <label for="note-{{ $note->id }}">Nội dung ghi chú <span class="text-danger">*</span></label>
                                        <textarea id="note-{{ $note->id }}" name="content" class="form-control-custom mb-2" rows="3" maxlength="2000" required>{{ (string) old('note_id') === (string) $note->id ? old('content') : $note->content }}</textarea>
                                        <button type="submit" class="btn btn-outline-dark">Lưu ghi chú</button>
                                    </form>
                                </details>
                            </article>
                        @empty
                            <p class="text-muted-green">Chưa có ghi chú nội bộ.</p>
                        @endforelse
                    </div>
            </div>
            </div>
        </div>
    </div>
    <a href="{{ route('recruiter.applications') }}" class="btn btn-light mt-4">
        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
        Quay lại danh sách
    </a>
@endsection
