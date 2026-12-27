import { spawn } from 'node:child_process';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const chrome = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const profile = await mkdtemp(join(tmpdir(), 'symboost-qr-test-'));
const browser = spawn(chrome, ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
    '--remote-debugging-port=18766', '--user-data-dir=' + profile, 'about:blank'], { windowsHide: true, stdio: 'ignore' });
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;
try {
    let pages;
    for (let i = 0; i < 80; i++) {
        try { pages = await (await fetch('http://127.0.0.1:18766/json/list')).json(); break; }
        catch { await wait(100); }
    }
    if (!pages?.[0]) throw new Error('Chrome indisponible');
    socket = new WebSocket(pages[0].webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    let id = 0;
    const pending = new Map();
    const assetErrors = [];
    socket.onmessage = ({ data }) => {
        const message = JSON.parse(data);
        if (message.id) {
            const callback = pending.get(message.id);
            if (callback) { pending.delete(message.id); callback(message); }
        } else if (message.method === 'Network.responseReceived' && message.params.response.status >= 400) {
            assetErrors.push(message.params.response.url + ' (' + message.params.response.status + ')');
        } else if (['Runtime.exceptionThrown', 'Log.entryAdded', 'Network.loadingFailed'].includes(message.method)) {
            console.log(message.method, JSON.stringify(message.params).slice(0, 1000));
        }
    };
    const send = (method, params = {}) => new Promise(resolve => {
        const key = ++id;
        pending.set(key, resolve);
        socket.send(JSON.stringify({ id: key, method, params }));
    });
    await send('Runtime.enable');
    await send('Log.enable');
    await send('Network.enable');
    await send('Page.enable');
    await send('Page.navigate', { url: 'http://127.0.0.1:18765/?compiled=1' });
    let state;
    for (let i = 0; i < 150; i++) {
        await wait(100);
        const response = await send('Runtime.evaluate', { expression: "document.querySelector('#test-result')?.textContent", returnByValue: true });
        state = response.result?.result?.value;
        if (state && state !== 'pending') break;
    }
    console.log('Browser result:', state);
    if (assetErrors.length) console.error('HTTP errors:', assetErrors);
    if (!state?.startsWith('PASS:') || assetErrors.length) process.exitCode = 1;
    await send('Page.navigate', { url: 'http://127.0.0.1:18765/?compiled=1&scan=1' });
    state = null;
    for (let i = 0; i < 100; i++) {
        await wait(100);
        const response = await send('Runtime.evaluate', { expression: "document.querySelector('#test-result')?.textContent", returnByValue: true });
        state = response.result?.result?.value;
        if (state && state !== 'pending') break;
    }
    console.log('Scan result:', state);
    if (!state?.startsWith('PASS:') || assetErrors.length) process.exitCode = 1;
} finally {
    socket?.close();
    browser.kill();
    await wait(500);
    await rm(profile, { recursive: true, force: true, maxRetries: 5 }).catch(() => {});
}
