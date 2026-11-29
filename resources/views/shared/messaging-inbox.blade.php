<div class="row">
    <aside class="col-md-4 mb-3" aria-label="Danh sách cuộc trò chuyện">
        <div class="card p-3">
            <h2 class="h5">Cuộc trò chuyện</h2>
            <div class="list-group">
                @forelse ($conversations as $conversation)
                    <a href="{{ route($routePrefix, ['conversation' => $conversation->id]) }}"
                        @class(['list-group-item', 'list-group-item-action', 'active' => $currentConversation?->id === $conversation->id])>
                        <strong>{{ $conversation->peerFor(auth()->user())->name }}</strong>
                        <div class="small text-break">{{ $conversation->application->jobVersion->title }}</div>
                        <div class="small">
                            {{ $conversation->last_message_at ? \App\Support\DisplayDate::format($conversation->last_message_at) : 'Chưa có tin nhắn' }}
                        </div>
                        <span class="badge bg-primary badge-primary text-white"
                            data-conversation-unread="{{ $conversation->id }}"
                            @if ($conversation->unread_count === 0) hidden @endif>
                            {{ $conversation->unread_count }}
                        </span>
                    </a>
                @empty
                    <p class="small text-muted mb-0">Mở một hồ sơ ứng tuyển để bắt đầu trò chuyện.</p>
                @endforelse
            </div>
            @if ($conversations->hasPages())
                <div class="mt-3">
                    {{ $conversations->links('pagination::bootstrap-4') }}
                </div>
            @endif
        </div>
    </aside>
    <section class="col-md-8">
        @if ($currentConversation)
            <div class="card p-3" data-messaging-thread
                data-conversation-id="{{ $currentConversation->id }}"
                data-history-url="{{ route($routePrefix.'.history', $currentConversation->id) }}"
                data-updates-url="{{ route($routePrefix.'.updates', $currentConversation->id) }}"
                data-read-url="{{ route($routePrefix.'.mark-read', $currentConversation->id) }}"
                data-before-id="{{ $history['before_id'] }}"
                data-can-send="{{ $canSendMessage ? '1' : '0' }}">
                <h2 class="h5">{{ $currentConversation->peerFor(auth()->user())->name }}</h2>
                <p class="small text-muted">{{ $currentConversation->application->jobVersion->title }}</p>
                <div class="mb-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-message-older
                        @if (! $history['before_id']) hidden @endif>
                        Xem tin nhắn cũ hơn
                    </button>
                </div>
                <ol class="messaging-history list-unstyled mb-3" data-message-list aria-label="Lịch sử tin nhắn" tabindex="0">
                    @foreach ($history['messages'] as $message)
                        <li class="messaging-entry" data-message-id="{{ $message->id }}"
                            data-unread="{{ $message->sender_id !== auth()->id() && $message->read_at === null ? '1' : '0' }}">
                            <div class="small text-muted">
                                {{ $message->sender_id === auth()->id() ? 'Bạn' : $currentConversation->peerFor(auth()->user())->name }}
                                · {{ \App\Support\DisplayDate::format($message->created_at) }}
                            </div>
                            <p class="messaging-content mb-0">{{ $message->content }}</p>
                        </li>
                    @endforeach
                </ol>
                <p class="small text-muted" data-message-empty @if ($history['messages']->isNotEmpty()) hidden @endif>
                    Chưa có tin nhắn trong cuộc trò chuyện này.
                </p>
                <p class="small text-muted" data-message-locked @if ($canSendMessage) hidden @endif>
                    Cuộc trò chuyện hiện chỉ cho phép xem lịch sử.
                </p>
                <p class="small mb-2" data-message-feedback role="status" aria-live="polite"></p>
                <form method="post" action="{{ route($routePrefix.'.send', $currentConversation->id) }}" data-message-form
                    @if (! $canSendMessage) hidden @endif>
                    @csrf
                    <label for="message-content" class="form-label">Tin nhắn</label>
                    <textarea id="message-content" name="content" class="form-control mb-2" rows="3"
                        maxlength="2000" required data-message-input></textarea>
                    <button type="submit" class="btn btn-primary" data-message-send>Gửi tin nhắn</button>
                </form>
            </div>
        @else
            <div class="card p-3">
                <p class="mb-0">Chọn một cuộc trò chuyện để xem tin nhắn.</p>
            </div>
        @endif
    </section>
</div>
