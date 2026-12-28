import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeConnectionStatus } from '../../assets/lib/connection_status.js';

const settle = () => new Promise((resolve) => setImmediate(resolve));

test('confirms failures without recursively probing and clears on recovery', async () => {
    const listeners = new Map();
    const timers = new Map();
    let timerId = 0;
    let requests = 0;
    const title = {}, description = {}, icon = {}, label = {};
    const retry = { setAttribute() {}, removeAttribute() {}, querySelector: () => label,
        addEventListener: (name, callback) => listeners.set(`retry:${name}`, callback) };
    const elements = { '[data-connection-title]': title, '[data-connection-description]': description,
        '[data-connection-icon]': icon, '[data-connection-retry]': retry };
    const banner = { hidden: true, dataset: { healthUrl: '/_health' }, querySelector: (key) => elements[key],
        removeAttribute(name) { if (name === 'data-state') delete this.dataset.state; } };
    const old = { window: globalThis.window, document: globalThis.document,
        navigator: Object.getOwnPropertyDescriptor(globalThis, 'navigator') };
    let healthy = false;
    globalThis.window = {
        addEventListener: (name, callback) => listeners.set(name, callback),
        setTimeout: (callback, delay) => { timers.set(++timerId, { callback, delay }); return timerId; },
        clearTimeout: (id) => timers.delete(id),
        fetch: async () => { requests++; if (!healthy) throw new TypeError('Failed to fetch'); return { ok: true }; },
    };
    globalThis.document = { hidden: false, getElementById: () => banner,
        addEventListener: (name, callback) => listeners.set(name, callback) };
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: { onLine: true } });
    const runTimer = (delay) => {
        const [id, timer] = [...timers].find(([, item]) => item.delay === delay) || [];
        assert.ok(timer, `expected ${delay}ms timer`);
        timers.delete(id); timer.callback();
    };
    try {
        initializeConnectionStatus();
        listeners.get('sb:transport-unavailable')();
        await settle();
        assert.equal(requests, 1);
        assert.equal(banner.hidden, true);
        runTimer(3000); await settle();
        assert.equal(requests, 2);
        assert.equal(banner.dataset.state, 'unavailable');
        healthy = true;
        runTimer(20000); await settle();
        assert.equal(requests, 3);
        assert.equal(banner.hidden, true);
        navigator.onLine = false;
        listeners.get('offline')();
        assert.equal(banner.dataset.state, 'offline');
    } finally {
        globalThis.window = old.window; globalThis.document = old.document;
        if (old.navigator) Object.defineProperty(globalThis, 'navigator', old.navigator);
        else delete globalThis.navigator;
    }
});
