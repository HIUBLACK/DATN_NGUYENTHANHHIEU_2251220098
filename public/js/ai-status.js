(() => {
    const waiting = new Set(['pending', 'processing', 'cv_pending']);
    const startedAt = new Map();
    let timer;
    let activePoll;
    let submitting = false;
    let stopped = false;
    let resumed = false;
    let failures = 0;

    function regions() {
        return Array.from(document.querySelectorAll('[data-ai-key]'));
    }

    function statusUrl(region) {
        return region.closest('[data-ai-url]')?.dataset.aiUrl;
    }

    function pendingUrls() {
        return [...new Set(regions()
            .filter(region => waiting.has(region.dataset.aiState))
            .map(statusUrl).filter(Boolean))];
    }

    function notice(region, message) {
        let element = region.querySelector('[data-ai-notice]');
        if (!element) {
            element = document.createElement('p');
            element.className = 'small mb-1';
            element.dataset.aiNotice = '';
            region.append(element);
        }
        element.textContent = message;
    }

    function applyFragments(fragments, url) {
        regions().forEach(region => {
            const html = fragments[region.dataset.aiKey];
            if (url && statusUrl(region) !== url) {
                return;
            }
            if (typeof html !== 'string') {
                if (url) {
                    region.replaceChildren();
                    region.dataset.aiState = 'stale';
                    notice(region, 'Phiên bản đã thay đổi hoặc không còn khả dụng.');
                }
                return;
            }
            const template = document.createElement('template');
            template.innerHTML = html.trim();
            const replacement = template.content.firstElementChild;
            if (!replacement || replacement.dataset.aiKey !== region.dataset.aiKey) {
                return;
            }

            // Chỉ thay vùng AI đã đổi. Giữ các form, bộ lọc và nội dung đang nhập bên ngoài.
            region.querySelector('[data-ai-notice]')?.remove();
            if (!region.isEqualNode(replacement)) {
                region.replaceWith(replacement);
            }
        });
    }

    async function readResponse(response) {
        if (response.redirected || [401, 403, 419].includes(response.status)) {
            stopped = true;
            throw new Error('Phiên truy cập đã hết hạn hoặc quyền truy cập đã thay đổi.');
        }
        const isJson = response.headers.get('Content-Type')?.includes('application/json');
        const data = isJson ? await response.json() : null;
        if (!response.ok || !data?.fragments) {
            throw new Error(response.status === 422 && data?.message
                ? data.message : 'Chưa thể cập nhật AI. Vui lòng thử lại.');
        }
        return data.fragments;
    }

    function schedule(immediate = false) {
        clearTimeout(timer);
        if (stopped || submitting || activePoll || document.hidden) {
            return;
        }
        const urls = pendingUrls();
        for (const url of startedAt.keys()) {
            if (!urls.includes(url)) {
                startedAt.delete(url);
            }
        }
        if (!urls.length) {
            return;
        }
        const now = Date.now();
        urls.forEach(url => {
            if (!startedAt.has(url)) {
                startedAt.set(url, now);
            }
        });
        const slow = urls.some(url => now - startedAt.get(url) >= 60000);
        const delay = Math.min(30000, (slow ? 10000 : 3000) * 2 ** failures);
        timer = setTimeout(poll, immediate ? 0 : delay);
    }

    function poll() {
        if (document.hidden || stopped || submitting || activePoll) {
            return;
        }
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), 15000);
        activePoll = {controller, done: pollRegions(controller.signal)};
        activePoll.done.finally(() => {
            clearTimeout(deadline);
            activePoll = null;
            schedule(resumed);
            resumed = false;
        });
    }

    async function pollRegions(signal) {
        let failed = false;
        for (const url of pendingUrls()) {
            try {
                const response = await fetch(url, {
                    headers: {Accept: 'application/json'},
                    cache: 'no-store',
                    signal,
                });
                if (response.status === 404) {
                    applyFragments({}, url);
                    continue;
                }
                applyFragments(await readResponse(response), url);
            } catch (error) {
                if (signal.reason === 'paused' || signal.reason === 'submit') {
                    return;
                }
                failed = true;
                const message = stopped ? error.message : 'Mất kết nối cập nhật AI. Hệ thống sẽ thử lại.';
                regions().filter(region => statusUrl(region) === url && waiting.has(region.dataset.aiState))
                    .forEach(region => notice(region, message));
                if (stopped) {
                    break;
                }
            }
        }
        failures = failed ? Math.min(failures + 1, 4) : 0;
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearTimeout(timer);
            activePoll?.controller.abort('paused');
            return;
        }
        resumed = Boolean(activePoll);
        schedule(true);
    });

    document.addEventListener('submit', async event => {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('[data-ai-action]')) {
            return;
        }
        event.preventDefault();
        if (submitting || stopped) {
            return;
        }
        submitting = true;
        clearTimeout(timer);
        if (activePoll) {
            activePoll.controller.abort('submit');
            await activePoll.done;
        }
        const region = form.closest('[data-ai-key]');
        const button = event.submitter;
        if (button) {
            button.disabled = true;
        }
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), 20000);
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {Accept: 'application/json'},
                signal: controller.signal,
            });
            applyFragments(await readResponse(response));
            startedAt.clear();
            failures = 0;
        } catch (error) {
            notice(region, error.name === 'AbortError' ? 'Yêu cầu AI quá thời gian chờ. Hãy kiểm tra lại trạng thái.' : error.message);
        } finally {
            clearTimeout(deadline);
            if (button) {
                button.disabled = false;
            }
            submitting = false;
            schedule(true);
        }
    });

    schedule();
})();
