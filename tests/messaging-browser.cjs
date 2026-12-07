const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const { once } = require('node:events');
const fs = require('node:fs');
const http = require('node:http');
const os = require('node:os');
const path = require('node:path');
const { setTimeout: sleep } = require('node:timers/promises');

async function until(check, timeout = 12000) {
    const deadline = Date.now() + timeout;
    do {
        try {
            const result = await check();
            if (result) return result;
        } catch {
            // Edge cÃ³ thá»ƒ chÆ°a má»Ÿ cá»•ng DevTools khi thá»­ láº§n Ä‘áº§u.
        }
        await sleep(100);
    } while (Date.now() < deadline);
    throw new Error('Timed out waiting for browser state');
}

const fixture = `<!doctype html><meta charset="utf-8">
    <span data-message-badge="/unread" hidden></span>
    <div data-conversation-unread="1" hidden></div>
    <div data-messaging-thread data-conversation-id="1" data-can-send="1" data-before-id=""
        data-history-url="/history" data-updates-url="/updates" data-read-url="/read">
        <h2>Recruiter</h2>
        <ol data-message-list></ol>
        <button data-message-older hidden>Older</button>
        <p data-message-empty>Empty</p><p data-message-locked hidden>Read only</p><p data-message-feedback></p>
        <form data-message-form method="post" action="/send">
            <input name="_token" value="fixture"><textarea data-message-input required></textarea>
            <button type="submit" data-message-send>Gửi tin nhắn</button>
        </form>
    </div><script src="/messaging.js" defer></script>`;

async function main() {
    const source = fs.readFileSync(path.join(__dirname, '../public/js/messaging.js'));
    const userData = fs.mkdtempSync(path.join(os.tmpdir(), 'viejob-message-browser-'));
    const requests = [];
    const sent = [];
    const reads = [];
    const malicious = '<img src=x onerror="window.injected=1">';
    const history = [{id: '1', content: malicious, mine: false, date: 'now', unread: true}];
    const server = http.createServer(async (request, response) => {
        const url = new URL(request.url, 'http://127.0.0.1');
        const json = (status, body) => response.writeHead(status, {'Content-Type': 'application/json'}).end(JSON.stringify(body));
        if (url.pathname === '/messaging.js') {
            response.writeHead(200, {'Content-Type': 'text/javascript'}).end(source);
        } else if (url.pathname === '/updates') {
            const cursor = url.searchParams.get('after_id');
            requests.push(cursor);
            json(200, {messages: history.filter(item => Number(item.id) > Number(cursor)),
                can_send: true, unread_count: reads.length ? 0 : 1, conversation_unread_count: reads.length ? 0 : 1, has_more: false});
        } else if (url.pathname === '/send' || url.pathname === '/read') {
            let raw = '';
            for await (const chunk of request) raw += chunk;
            const payload = JSON.parse(raw);
            assert.equal(request.headers['x-csrf-token'], 'fixture');
            if (url.pathname === '/read') {
                reads.push(payload.through_id);
                json(200, {unread_count: 0, conversation_unread_count: 0});
                return;
            }
            sent.push(payload);
            if (sent.length === 1) {
                history.push({id: '2', content: payload.content, mine: true, date: 'now', unread: true});
                // Lưu rồi mất phản hồi, khiến trình duyệt phải gửi lại cùng UUID.
                json(503, {});
            } else {
                json(200, {message: history[1]});
            }
        } else {
            response.writeHead(200, {'Content-Type': 'text/html; charset=utf-8'}).end(fixture);
        }
    }).listen(0, '127.0.0.1');
    await once(server, 'listening');
    const pageUrl = `http://127.0.0.1:${server.address().port}`;
    const executable = process.env.EDGE_BIN || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
    const browser = spawn(executable, [
        '--headless', '--disable-gpu', '--no-first-run', '--remote-debugging-port=0', '--no-sandbox',
        `--user-data-dir=${userData}`, pageUrl,
    ], { stdio: 'ignore', windowsHide: true });
    let socket;
    try {
        const port = await until(() => fs.readFileSync(path.join(userData, 'DevToolsActivePort'), 'utf8').split('\n')[0]);
        const target = await until(async () => {
            const pages = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
            return pages.find(page => page.url === pageUrl + '/');
        });
        socket = new WebSocket(target.webSocketDebuggerUrl);
        await once(socket, 'open');
        let messageId = 0;
        async function evaluate(expression) {
            const id = ++messageId;
            const reading = new Promise((resolve, reject) => {
                const timeout = setTimeout(() => {
                    socket.removeEventListener('message', listener);
                    reject(new Error('DevTools timeout: ' + expression));
                }, 4000);
                const listener = event => {
                    const message = JSON.parse(event.data);
                    if (message.id !== id) return;
                    clearTimeout(timeout);
                    socket.removeEventListener('message', listener);
                    if (message.error || message.result.exceptionDetails) {
                        reject(new Error(message.error?.message || message.result.exceptionDetails.exception.description));
                    }
                    else resolve(message.result.result.value);
                };
                socket.addEventListener('message', listener);
            });
            socket.send(JSON.stringify({ id, method: 'Runtime.evaluate', params: { expression, returnByValue: true } }));
            return reading;
        }

        const value = "document.querySelector('[data-message-input]').value";
        await until(() => evaluate("document.readyState === 'complete' && !!document.querySelector('[data-message-input]')"));
        await evaluate(value + " = 'Dự thảo cần giữ'");
        await until(() => reads.length === 1);
        assert.equal(reads[0], '1');
        assert.equal(await evaluate(value), 'Dự thảo cần giữ');
        assert.equal(await evaluate("document.querySelector('[data-message-list] p').textContent"), malicious);
        assert.equal(await evaluate("Boolean(window.injected || document.querySelector('[data-message-list] img'))"), false);
        assert.equal(await evaluate("document.querySelector('[data-message-badge]').hidden"), true);
        await evaluate("Object.defineProperty(document, 'hidden', {value:true, configurable:true}); document.dispatchEvent(new Event('visibilitychange'))");
        const hiddenCount = requests.length;
        await sleep(3250);
        assert.equal(requests.length, hiddenCount);
        await evaluate("Object.defineProperty(document, 'hidden', {value:false, configurable:true}); document.dispatchEvent(new Event('visibilitychange'))");
        await until(() => requests.length > hiddenCount);
        assert.equal(requests.at(-1), '1');
        const button = "document.querySelector('[data-message-send]')";
        await until(() => evaluate('!' + button + '.disabled'));
        await evaluate(button + '.click()');
        await until(() => evaluate(button + ".textContent === 'Thử gửi lại'"));
        assert.equal(await evaluate(value), 'Dự thảo cần giữ');
        await evaluate(button + '.click()');
        await until(() => sent.length === 2);
        assert.equal(sent[0].client_message_id, sent[1].client_message_id);
        await until(() => evaluate("document.querySelectorAll('[data-message-id=\"2\"]').length === 1"));
        assert.equal(await evaluate(value), '');
        console.log('Edge: polling theo ID, tạm dừng tab ẩn, đánh dấu đọc, giữ bản nháp, chống XSS và retry cùng UUID.');
    } finally {
        socket?.close();
        browser.kill();
        server.close();
        if (path.dirname(userData) === os.tmpdir() && path.basename(userData).startsWith('viejob-message-browser-')) {
            await sleep(700);
            try {
                fs.rmSync(userData, { recursive: true, maxRetries: 2, retryDelay: 200 });
            } catch {
                // Edge cÃ³ thá»ƒ váº«n Ä‘ang Ä‘Ã³ng cÃ¡c tiáº¿n trÃ¬nh con.
            }
        }
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
