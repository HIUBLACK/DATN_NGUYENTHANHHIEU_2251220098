(() => {
    const badges = [...document.querySelectorAll('[data-message-badge]')];
    const thread = document.querySelector('[data-messaging-thread]');
    let badgeBusy = false;

    function showCount(badge, count) {
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.hidden = count === 0;
        badge.title = `${count} tin nhắn chưa đọc`;
    }

    function updateBadges(data) {
        document.querySelectorAll('[data-message-badge]').forEach(badge => showCount(badge, data.unread_count));
        const local = thread && document.querySelector(
            `[data-conversation-unread="${thread.dataset.conversationId}"]`
        );
        if (local && typeof data.conversation_unread_count === 'number') {
            showCount(local, data.conversation_unread_count);
        }
    }

    async function fetchJson(url, options = {}) {
        const response = await fetch(url, {
            cache: 'no-store',
            ...options,
            headers: {Accept: 'application/json', ...options.headers},
        });
        const data = response.headers.get('Content-Type')?.includes('application/json')
            ? await response.json() : {};
        if (!response.ok || response.redirected) {
            const error = new Error(data.message || 'Không thể thực hiện thao tác. Hãy thử lại.');
            error.status = response.redirected ? 401 : response.status;
            throw error;
        }
        return data;
    }

    if (!thread) {
        async function refreshBadge() {
            if (!badges.length || badgeBusy || document.hidden) return;
            badgeBusy = true;
            try {
                updateBadges(await fetchJson(badges[0].dataset.messageBadge, {signal: AbortSignal.timeout(12000)}));
            } catch {
                // Badge sẽ lấy lại khi người dùng quay về tab.
            } finally {
                badgeBusy = false;
            }
        }
        document.addEventListener('visibilitychange', refreshBadge);
        refreshBadge();
        return;
    }

    const list = thread.querySelector('[data-message-list]');
    const form = thread.querySelector('[data-message-form]');
    const input = thread.querySelector('[data-message-input]');
    const sendButton = thread.querySelector('[data-message-send]');
    const sendLabel = sendButton.querySelector('[data-message-send-label]') || sendButton;
    const feedback = thread.querySelector('[data-message-feedback]');
    const older = thread.querySelector('[data-message-older]');
    const csrf = form.elements._token.value;
    const known = new Set([...list.children].map(item => item.dataset.messageId));
    let after = list.lastElementChild?.dataset.messageId || '0';
    let before = thread.dataset.beforeId;
    let through = '0';
    let busy = false;
    let stopped = false;
    let canSend = thread.dataset.canSend === '1';
    let pendingSend;
    let pollController;
    let timer;

    function newClientId() {
        // getRandomValues cũng hoạt động khi thử website trên HTTP nội bộ.
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    }

    function messageNode(message) {
        const item = document.createElement('li');
        item.className = 'messaging-entry';
        item.classList.toggle('messaging-entry-mine', message.mine);
        item.dataset.messageId = message.id;
        item.dataset.unread = !message.mine && message.unread ? '1' : '0';
        const meta = document.createElement('div');
        meta.className = 'messaging-time';
        meta.textContent = `${message.mine ? 'Bạn' : thread.querySelector('h2').textContent} · ${message.date}`;
        const content = document.createElement('p');
        content.className = 'messaging-content mb-0';
        content.textContent = message.content;
        item.append(meta, content);
        return item;
    }

    function insertMessages(messages, prepend = false) {
        const fragment = document.createDocumentFragment();
        for (const message of messages) {
            if (!known.has(message.id)) {
                known.add(message.id);
                fragment.append(messageNode(message));
            }
        }
        if (prepend) list.prepend(fragment);
        else list.append(fragment);
        thread.querySelector('[data-message-empty]').hidden = list.children.length > 0;
    }

    function schedule(delay = 3000) {
        clearTimeout(timer);
        if (!document.hidden && !stopped) {
            timer = setTimeout(poll, delay);
        }
    }

    function refreshControls() {
        form.hidden = !canSend;
        thread.querySelector('[data-message-locked]').hidden = canSend;
        sendButton.disabled = busy || !canSend || stopped;
        older.disabled = busy || stopped;
        older.hidden = !before;
    }

    function handleError(error, sending = false) {
        if ([401, 419].includes(error.status)) {
            stopped = true;
            feedback.textContent = 'Phiên đăng nhập đã hết hạn. Hãy đăng nhập lại để tiếp tục.';
        } else if ([403, 404].includes(error.status)) {
            if (sending && error.status === 403) {
                canSend = false;
                feedback.textContent = 'Cuộc trò chuyện hiện chỉ cho phép đọc.';
            } else {
                stopped = true;
                feedback.textContent = 'Bạn không còn quyền truy cập cuộc trò chuyện này.';
            }
        } else if (error.status === 429) {
            feedback.textContent = 'Bạn thao tác quá nhanh. Vui lòng thử lại sau.';
        } else if (sending && [409, 422].includes(error.status)) {
            pendingSend = null;
            feedback.textContent = error.message;
        } else {
            feedback.textContent = sending
                ? 'Chưa xác nhận được tin đã gửi. Bấm Thử gửi lại.'
                : 'Chưa cập nhật được tin nhắn. Hệ thống sẽ thử lại.';
        }
    }

    function post(url, data) {
        return fetchJson(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify(data),
            signal: AbortSignal.timeout(12000),
        });
    }

    function nearBottom() {
        return list.scrollHeight - list.scrollTop - list.clientHeight < 24;
    }

    async function markVisibleRead() {
        if (document.hidden || !nearBottom() || after === through || !list.querySelector('[data-unread="1"]')) return;
        const data = await post(thread.dataset.readUrl, {through_id: after});
        through = after;
        list.querySelectorAll('[data-unread="1"]').forEach(item => { item.dataset.unread = '0'; });
        updateBadges(data);
    }

    async function poll() {
        if (busy || stopped || document.hidden) return;
        busy = true;
        refreshControls();
        const controller = new AbortController();
        pollController = controller;
        const deadline = setTimeout(() => controller.abort('timeout'), 12000);
        let delay = 3000;
        try {
            const url = new URL(thread.dataset.updatesUrl, location.href);
            url.searchParams.set('after_id', after);
            const data = await fetchJson(url, {signal: controller.signal});
            const follow = nearBottom();
            insertMessages(data.messages);
            after = data.messages.at(-1)?.id || after;
            canSend = data.can_send;
            if (follow) list.scrollTop = list.scrollHeight;
            updateBadges(data);
            await markVisibleRead();
            if (!pendingSend) feedback.textContent = '';
            if (data.has_more) delay = 250;
        } catch (error) {
            if (controller.signal.reason !== 'hidden') {
                handleError(error);
                delay = 9000;
            }
        } finally {
            clearTimeout(deadline);
            pollController = null;
            busy = false;
            refreshControls();
            schedule(delay);
        }
    }

    older.addEventListener('click', async () => {
        if (busy || !before || stopped) return;
        busy = true;
        refreshControls();
        try {
            const url = new URL(thread.dataset.historyUrl, location.href);
            url.searchParams.set('before_id', before);
            const data = await fetchJson(url, {signal: AbortSignal.timeout(12000)});
            const previousHeight = list.scrollHeight;
            insertMessages(data.messages, true);
            list.scrollTop += list.scrollHeight - previousHeight;
            before = data.before_id;
        } catch (error) {
            handleError(error);
        } finally {
            busy = false;
            refreshControls();
            schedule();
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const content = input.value.trim();
        if (busy || !canSend || stopped || !content.length) return;
        if (pendingSend?.content !== content) {
            pendingSend = {content, client_message_id: newClientId()};
        }
        busy = true;
        refreshControls();
        try {
            await post(form.action, pendingSend);
            if (input.value.trim() === pendingSend.content) input.value = '';
            pendingSend = null;
            feedback.textContent = '';
        } catch (error) {
            handleError(error, true);
        } finally {
            busy = false;
            sendLabel.textContent = pendingSend ? 'Thử gửi lại' : 'Gửi tin nhắn';
            refreshControls();
            // Chỉ đổi cursor khi poll nhận đủ tin theo thứ tự, kể cả khi POST đã trả ID mới hơn.
            schedule(pendingSend ? 3000 : 0);
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearTimeout(timer);
            pollController?.abort('hidden');
        } else {
            schedule(0);
        }
    });

    list.scrollTop = list.scrollHeight;
    schedule(0);
})();
