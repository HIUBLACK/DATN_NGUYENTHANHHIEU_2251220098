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
            // Edge có thể chưa mở cổng DevTools khi thử lần đầu.
        }
        await sleep(100);
    } while (Date.now() < deadline);
    throw new Error('Timed out waiting for browser state');
}

function fragment(state) {
    const content = state === 'completed' ? 'PHP · 88/100' : state;
    return `<div data-ai-key="cv-1" data-ai-url="/status" data-ai-state="${state}">${content}
        <form action="/retry" method="post" data-ai-action><button>Thử lại</button></form></div>`;
}

async function main() {
    const source = fs.readFileSync(path.join(__dirname, '../public/js/ai-status.js'));
    const userData = fs.mkdtempSync(path.join(os.tmpdir(), 'viejob-ai-browser-'));
    let requests = 0;
    let retry = 0;
    const server = http.createServer((request, response) => {
        if (request.url === '/ai-status.js') {
            response.writeHead(200, { 'Content-Type': 'text/javascript' }).end(source);
        } else if (request.url === '/status' || request.url === '/retry') {
            const isRetry = request.url === '/retry';
            if (isRetry) {
                assert.equal(request.method, 'POST');
                retry++;
            } else {
                requests++;
            }
            const status = !isRetry && requests === 1 ? 503 : 200;
            const state = isRetry ? 'pending' : 'completed';
            const body = status === 200 ? { fragments: { 'cv-1': fragment(state) } } : {};
            response.writeHead(status, { 'Content-Type': 'application/json' }).end(JSON.stringify(body));
        } else {
            response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' }).end(
                `<!doctype html><input id="notes"><script src="/ai-status.js" defer></script>${fragment('processing')}`
            );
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

        await until(() => evaluate("document.readyState === 'complete' && Boolean(document.querySelector('#notes'))"));
        await evaluate("document.querySelector('#notes').value = 'Ghi chú chưa lưu'");
        await until(() => evaluate("document.querySelector('[data-ai-notice]')?.textContent.includes('thử lại')"));
        assert.equal(requests, 1);
        await evaluate("Object.defineProperty(document, 'hidden', { value: true, configurable: true }); document.dispatchEvent(new Event('visibilitychange'))");
        await sleep(6300);
        assert.equal(requests, 1);
        await evaluate("Object.defineProperty(document, 'hidden', { value: false, configurable: true }); document.dispatchEvent(new Event('visibilitychange'))");
        await until(() => evaluate("document.querySelector('[data-ai-state=completed]')?.textContent.includes('88/100')"));
        assert.equal(await evaluate("document.querySelector('#notes').value"), 'Ghi chú chưa lưu');
        assert.equal(requests, 2);
        await sleep(3300);
        assert.equal(requests, 2);
        await evaluate("document.querySelector('[data-ai-action] button').click()");
        await until(() => retry === 1 && requests === 3);
        await until(() => evaluate("Boolean(document.querySelector('[data-ai-state=completed]'))"));
        assert.equal(await evaluate("document.querySelector('#notes').value"), 'Ghi chú chưa lưu');
        console.log('Edge: retry sau lỗi mạng, tạm dừng tab ẩn, cập nhật kết quả, dừng và kích hoạt lại.');
    } finally {
        socket?.close();
        browser.kill();
        server.close();
        if (path.dirname(userData) === os.tmpdir() && path.basename(userData).startsWith('viejob-ai-browser-')) {
            await sleep(700);
            try {
                fs.rmSync(userData, { recursive: true, maxRetries: 2, retryDelay: 200 });
            } catch {
                // Edge có thể vẫn đang đóng các tiến trình con.
            }
        }
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
