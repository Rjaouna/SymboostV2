import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

const snapshot = (name = 'Starter', totalRemaining = 80) => ({ assigned: true, name, discountPercentage: '20.00', state: totalRemaining ? 'available' : 'exhausted', totalRemaining,
    rows: [1, 2, 3, 4].map((id) => ({ id, name: `Type ${id}`, image: '/assets/sim.svg', configured: true, bonusAvailable: 0, reason: '', limit: 20, used: 20 - totalRemaining / 4, remaining: totalRemaining / 4 })) });

function environment() {
    const requests = [], timers = new Map(), listeners = new Map();
    const document = { visibilityState: 'visible', addEventListener: (key, fn) => listeners.set(key, fn), removeEventListener: (key) => listeners.delete(key) };
    const navigator = { onLine: true };
    const context = vm.createContext({ Controller: class {}, Intl, AbortController, document, navigator,
        window: { setInterval: (fn) => { timers.set('poll', fn); return 'poll'; }, clearInterval: (id) => timers.delete(id),
            setTimeout: () => 'timeout', clearTimeout() {}, addEventListener: (key, fn) => listeners.set(key, fn), removeEventListener: (key) => listeners.delete(key) },
        fetch: (url, options) => new Promise((resolve, reject) => requests.push({ url, options, resolve, reject })),
        parseJson: (response) => response.payload,
    });
    vm.runInContext(readFileSync(new URL('../../assets/controllers/reseller_quota_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.Quota = class'), context);
    const controller = new context.Quota();
    controller.urlValue = '/api/user/quota';
    controller.refreshIntervalValue = 15000;
    for (const target of ['name', 'remaining']) controller[`${target}Targets`] = [{}, {}, {}];
    for (const target of ['unit', 'notice', 'announcement', 'rows', 'simRemaining', 'used', 'limit', 'discount']) controller[`${target}Targets`] = [{}];
    controller.badgeTargets = [0, 1].map(() => ({ dataset: {}, attributes: {}, isConnected: true, focused: false,
        setAttribute(key, value) { this.attributes[key] = value; }, focus() { this.focused = true; } }));
    controller.hasDialogTarget = true;
    controller.dialogTarget = { open: false, dataset: {}, calls: 0, showModal() { this.calls++; this.open = true; }, close() { this.open = false; } };
    controller.closeTarget = { focused: false, focus() { this.focused = true; } };
    const card = () => {
        const children = {};
        return { dataset: {}, children, querySelector: (key) => children[key] ||= {setAttribute() {}}, cloneNode: card };
    };
    controller.cardTemplateTarget = {content: {firstElementChild: card()}};
    controller.cardsTarget = {children: [], replaceChildren(...children) { this.children = children; }};
    const reply = async (index, payload = snapshot()) => { requests[index].resolve({ ok: true, payload }); await new Promise(setImmediate); };
    return { controller, requests, timers, listeners, document, navigator, reply };
}

test('one poller updates both badges and the full-screen quota dialog without a reload', async () => {
    const env = environment();
    env.controller.connect();
    assert.equal(env.requests[0].options.cache, 'no-store');
    assert.equal(env.requests[0].options.credentials, 'same-origin');
    await env.reply(0);
    assert.deepEqual(env.controller.nameTargets.map((node) => node.textContent), ['Starter', 'Starter', 'Starter']);
    env.timers.get('poll')();
    await env.reply(1, snapshot('Premium', 40));
    assert.deepEqual(env.controller.nameTargets.map((node) => node.textContent), ['Premium', 'Premium', 'Premium']);
    assert.deepEqual(env.controller.remainingTargets.map((node) => node.textContent), ['40', '40', '40']);
    assert.equal(env.controller.simRemainingTargets[0].textContent, '200');
    assert.equal(env.controller.usedTargets[0].textContent, '40');
    assert.equal(env.controller.limitTargets[0].textContent, '80');
    assert.equal(env.controller.cardsTarget.children[0].children['[data-quota-remaining]'].textContent, '10');
    assert.match(env.controller.announcementTargets[0].textContent, /Premium, 40 chapelets/);
});

test('mixed formats use a weighted SIM balance and reject corrupt formats on refresh', async () => {
    const env = environment();
    env.controller.connect();
    const data = snapshot();
    data.rows[0].cardsPerBundle = 10;
    await env.reply(0, data);
    assert.equal(env.controller.simRemainingTargets[0].textContent, '500');
    assert.match(env.controller.cardsTarget.children[0].children['[data-quota-format]'].textContent, /10 cartes SIM/);
    env.timers.get('poll')();
    await env.reply(1, {...data, rows: data.rows.map(row => ({...row, cardsPerBundle: 0}))});
    assert.equal(env.controller.simRemainingTargets[0].textContent, '500');
});

test('hidden or offline pages do not poll, returning to the page refreshes immediately', async () => {
    const env = environment();
    env.document.visibilityState = 'hidden';
    env.controller.connect();
    env.timers.get('poll')();
    assert.equal(env.requests.length, 0);
    env.document.visibilityState = 'visible';
    env.listeners.get('visibilitychange')();
    await env.reply(0);
    env.navigator.onLine = false;
    env.timers.get('poll')();
    assert.equal(env.requests.length, 1);
    env.navigator.onLine = true;
    env.listeners.get('online')();
    assert.equal(env.requests.length, 2);
});

test('a newly created type appears in the open quota modal on the next read', async () => {
    const env = environment();
    env.controller.connect();
    await env.reply(0);
    const data = snapshot();
    data.rows.push({id: 25, name: 'Forfait nouveau 25', image: '/assets/custom.webp', configured: true, bonusAvailable: 0, reason: '', limit: 3, used: 0, remaining: 3});
    data.totalRemaining += 3;
    env.timers.get('poll')();
    await env.reply(1, data);
    assert.equal(env.controller.cardsTarget.children.length, 5);
    assert.equal(env.controller.cardsTarget.children[4].children['[data-quota-name]'].textContent, 'Forfait nouveau 25');
    assert.equal(env.controller.cardsTarget.children[4].children['img'].src, '/assets/custom.webp');
    assert.equal(env.controller.remainingTargets[0].textContent, '83');
});

test('a completed order during a request queues one fresh authoritative balance', async () => {
    const env = environment();
    env.controller.connect();
    env.listeners.get('sb:mutation')();
    env.listeners.get('sb:mutation')();
    assert.equal(env.requests.length, 1);
    await env.reply(0);
    assert.equal(env.requests.length, 2);
    await env.reply(1, snapshot('Starter', 76));
    assert.equal(env.controller.remainingTargets[0].textContent, '76');
});

test('failed or malformed responses keep the last valid quota and recover on the next poll', async () => {
    const env = environment();
    env.controller.connect();
    await env.reply(0);
    env.timers.get('poll')();
    env.requests[1].reject(new TypeError('Network interrupted'));
    await new Promise(setImmediate);
    assert.equal(env.controller.remainingTargets[0].textContent, '80');
    env.timers.get('poll')();
    await env.reply(2, { name: 'Broken', totalRemaining: 0 });
    assert.equal(env.controller.nameTargets[0].textContent, 'Starter');
    env.timers.get('poll')();
    await env.reply(3, snapshot('Premium'));
    assert.equal(env.controller.nameTargets[0].textContent, 'Premium');
});

test('Turbo disconnect aborts requests and removes all listeners and timers', async () => {
    const env = environment();
    env.controller.connect();
    env.controller.disconnect();
    assert.equal(env.requests[0].options.signal.aborted, true);
    assert.equal(env.listeners.size, 0);
    assert.equal(env.timers.size, 0);
    await env.reply(0);
    assert.equal(env.controller.nameTargets[0].textContent, undefined);
});

test('a response from a previous connection cannot overwrite a newer quota', async () => {
    const env = environment();
    env.controller.connect();
    env.controller.disconnect();
    env.controller.connect();
    await env.reply(1, snapshot('Premium'));
    await env.reply(0, snapshot('Old quota'));
    assert.equal(env.controller.nameTargets[0].textContent, 'Premium');
});

test('unassigned and exhausted quotas have distinct messages and safe text rendering', () => {
    const env = environment();
    env.controller.render(snapshot('<img onerror=alert(1)>', 0));
    assert.equal(env.controller.nameTargets[0].textContent, '<img onerror=alert(1)>');
    assert.equal(env.controller.badgeTargets[0].dataset.state, 'exhausted');
    assert.match(env.controller.noticeTargets[0].textContent, /épuisé/);
    env.controller.render({ ...snapshot(), assigned: false, name: 'Non attribué', state: 'unassigned', totalRemaining: 0 });
    assert.equal(env.controller.remainingTargets[0].textContent, '—');
    assert.equal(env.controller.rowsTargets[0].hidden, true);
    assert.match(env.controller.noticeTargets[0].textContent, /attribuer un quota/);
});

test('opening the quota uses a dedicated modal, focuses its close button and ignores double clicks', () => {
    const env = environment();
    const badge = env.controller.badgeTargets[1];
    const event = { currentTarget: badge, preventDefault() {} };
    env.controller.open(event);
    env.controller.open(event);
    assert.equal(env.controller.dialogTarget.calls, 1);
    assert.equal(env.controller.dialogTarget.open, true);
    assert.equal(env.controller.closeTarget.focused, true);
    assert.equal(badge.attributes['aria-expanded'], 'true');
});

test('Escape dismisses only the quota modal and returns focus to its originating badge', () => {
    const env = environment();
    const badge = env.controller.badgeTargets[1];
    env.controller.open({ currentTarget: badge, preventDefault() {} });
    let prevented = false;
    env.controller.dismiss({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(env.controller.dialogTarget.open, false);
    assert.equal(badge.focused, true);
    assert.equal(badge.attributes['aria-expanded'], 'false');
});

test('Turbo caching closes the quota modal without returning focus to an obsolete badge', () => {
    const env = environment();
    env.controller.connect();
    const badge = env.controller.badgeTargets[0];
    env.controller.open({ currentTarget: badge, preventDefault() {} });
    env.listeners.get('turbo:before-cache')();
    assert.equal(env.controller.dialogTarget.open, false);
    assert.equal(badge.focused, false);
    assert.equal(badge.attributes['aria-expanded'], 'false');
});
