<div @class(['messaging-shell', 'messaging-shell-open' => $currentConversation])>
    <aside class="messaging-sidebar" aria-label="Danh sách cuộc trò chuyện">
        <div class="messaging-sidebar-header">
            <span class="messaging-avatar messaging-symbol" aria-hidden="true">
                <i class="bi bi-chat-dots"></i>
            </span>
            <h2 class="h5 mb-0">Cuộc trò chuyện</h2>
        </div>
        <div class="messaging-conversations">
            @forelse ($conversations as $conversation)
                @php
                    $peerName = $conversation->peerFor(auth()->user())->name;
                    $isCurrent = $currentConversation?->id === $conversation->id;
                @endphp
                <a href="{{ route($routePrefix, ['conversation' => $conversation->id, 'page' => $conversations->currentPage() > 1 ? $conversations->currentPage() : null]) }}"
                    @class(['messaging-conversation', 'is-current' => $isCurrent])
                    @if ($isCurrent) aria-current="page" @endif>
                    <span class="messaging-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($peerName), 0, 1)) }}</span>
                    <span class="messaging-conversation-info">
                        <strong class="text-truncate">{{ $peerName }}</strong>
                        <span class="text-truncate messaging-context">{{ $conversation->application->jobVersion->title }}</span>
                        <span class="messaging-time">
                            {{ $conversation->last_message_at ? \App\Support\DisplayDate::format($conversation->last_message_at) : 'Chưa có tin nhắn' }}
                        </span>
                    </span>
                    <span class="messaging-unread" data-conversation-unread="{{ $conversation->id }}"
                        @if ($conversation->unread_count === 0) hidden @endif>
                        {{ $conversation->unread_count > 99 ? '99+' : $conversation->unread_count }}
                    </span>
                </a>
            @empty
                <p class="messaging-sidebar-empty">Mở một hồ sơ ứng tuyển để bắt đầu trò chuyện.</p>
            @endforelse
        </div>
        @if ($conversations->hasPages())
            <div class="messaging-pagination">
                {{ $conversations->links('pagination::bootstrap-4') }}
            </div>
        @endif
    </aside>

    @if ($currentConversation)
        @php($peerName = $currentConversation->peerFor(auth()->user())->name)
        <section class="messaging-thread" aria-labelledby="messaging-peer" data-messaging-thread
            data-conversation-id="{{ $currentConversation->id }}"
            data-history-url="{{ route($routePrefix.'.history', $currentConversation->id) }}"
            data-updates-url="{{ route($routePrefix.'.updates', $currentConversation->id) }}"
            data-read-url="{{ route($routePrefix.'.mark-read', $currentConversation->id) }}"
            data-before-id="{{ $history['before_id'] }}"
            data-can-send="{{ $canSendMessage ? '1' : '0' }}">
            <header class="messaging-thread-header">
                <a class="btn btn-sm messaging-back" href="{{ route($routePrefix, ['page' => $conversations->currentPage() > 1 ? $conversations->currentPage() : null]) }}"
                    aria-label="Quay lại danh sách cuộc trò chuyện">
                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                </a>
                <span class="messaging-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($peerName), 0, 1)) }}</span>
                <div class="messaging-peer">
                    <h2 class="h6 mb-1 text-break" id="messaging-peer">{{ $peerName }}</h2>
                    <p class="messaging-context text-break mb-0">{{ $currentConversation->application->jobVersion->title }}</p>
                </div>
            </header>
            <button type="button" class="btn btn-sm messaging-older" data-message-older
                @if (! $history['before_id']) hidden @endif>
                <i class="bi bi-arrow-up me-1" aria-hidden="true"></i>
                Xem tin nhắn cũ hơn
            </button>
            <div class="messaging-thread-empty" data-message-empty @if ($history['messages']->isNotEmpty()) hidden @endif>
                <span class="messaging-avatar" aria-hidden="true">
                    <i class="bi bi-chat-text"></i>
                </span>
                <p class="mb-0">Chưa có tin nhắn trong cuộc trò chuyện này.</p>
            </div>
            <ol class="messaging-history list-unstyled mb-0" data-message-list aria-label="Lịch sử tin nhắn" tabindex="0">
                @foreach ($history['messages'] as $message)
                    @php($mine = $message->sender_id === auth()->id())
                    <li @class(['messaging-entry', 'messaging-entry-mine' => $mine])
                        data-message-id="{{ $message->id }}" data-unread="{{ ! $mine && $message->read_at === null ? '1' : '0' }}">
                        <div class="messaging-time">
                            {{ $mine ? 'Bạn' : $peerName }} · {{ \App\Support\DisplayDate::format($message->created_at) }}
                        </div>
                        <p class="messaging-content mb-0">{{ $message->content }}</p>
                    </li>
                @endforeach
            </ol>
            <div class="messaging-footer">
                <p class="messaging-context mb-0" data-message-locked @if ($canSendMessage) hidden @endif>
                    <i class="bi bi-lock me-1" aria-hidden="true"></i>
                    Cuộc trò chuyện hiện chỉ cho phép xem lịch sử.
                </p>
                <p class="small mb-0 messaging-feedback" data-message-feedback role="status"></p>
                <form method="post" action="{{ route($routePrefix.'.send', $currentConversation->id) }}" data-message-form
                    @if (! $canSendMessage) hidden @endif>
                    @csrf
                    <div class="messaging-compose">
                        <label for="message-content" class="visually-hidden sr-only">Nội dung tin nhắn</label>
                        <textarea id="message-content" name="content" class="form-control" rows="2"
                            maxlength="2000" placeholder="Nhập tin nhắn…" required data-message-input></textarea>
                        <button type="submit" class="btn messaging-send" data-message-send>
                            <i class="bi bi-send-fill" aria-hidden="true"></i>
                            <span data-message-send-label>Gửi tin nhắn</span>
                        </button>
                    </div>
                </form>
            </div>
        </section>
    @else
        <section class="messaging-placeholder" aria-label="Khung tin nhắn">
            <span class="messaging-avatar messaging-symbol" aria-hidden="true">
                <i class="bi bi-chat-text"></i>
            </span>
            <h2 class="h5 mb-1">Tin nhắn của bạn</h2>
            <p class="messaging-context mb-0">Chọn một cuộc trò chuyện để xem tin nhắn.</p>
        </section>
    @endif
</div>
