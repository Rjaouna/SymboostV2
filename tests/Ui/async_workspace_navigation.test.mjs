import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function environment() {
    const calls = [], notices = [], nodes = [], state = { confirm: true, fail: null };
    const back = { hidden: true, disabled: false }, title = {}, close = { focus() {} };
    const content = { scrollTop: 0, children: [], setAttribute() {}, removeAttribute() {}, replaceChildren(...children) { this.children = children; }, append(...children) { this.children.push(...children); } };
    const dialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; }, querySelector(selector) {
        return ({ '[data-entity-content]': content, '[data-entity-title]': title, '[data-sb-panel-close]': close, '[data-sb-panel-back]': back })[selector];
    } };
    const source = readFileSync(new URL('../../assets/lib/async_workspace.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export class AsyncWorkspace', 'globalThis.Workspace = class').replace('export function initializeAsyncWorkspace', 'function initializeAsyncWorkspace');
    const context = vm.createContext({ URL, AbortController, commercialSkeleton: () => null, renderErrorState() {}, window: { location: { href: 'https://symboost.test/stock/cartes/sim' } },
        document: { addEventListener() {}, getElementById: (id) => id === 'sb-entity-dialog' ? dialog : { focus() {} }, createElement(tag) {
            const node = { tag, listeners: {}, setAttribute() {}, addEventListener(name, callback) { this.listeners[name] = callback; } };
            nodes.push(node); return node;
        } }, disposeUi() {}, announce: (...args) => notices.push(args), confirmAction: async () => state.confirm,
        fetchHtml: async (url, options) => { calls.push({ url, options }); if (state.fail === url) throw new Error('Offline'); return { response: { url }, page: {} }; },
    });
    vm.runInContext(source, context);
    const workspace = new context.Workspace();
    workspace.isSessionTransition = () => false;
    workspace.renderPanel = () => { content.scrollTop = 0; };
    const goBack = () => workspace.click({ button: 0, preventDefault() {}, target: { closest: (selector) => selector === '[data-sb-panel-back]' ? back : null } });
    return { workspace, calls, state, notices, content, dialog, back, goBack };
}

test('AJAX response warnings keep their severity and message without the flash heading', () => {
    const env = environment();
    const flash = { dataset: { level: 'warning' }, classList: { contains: () => false }, textContent: 'À vérifier\nNotification non envoyée.',
        querySelector: () => ({ textContent: 'Notification non envoyée.' }) };
    env.workspace.announceResult({ querySelectorAll: () => [flash] }, 'Action effectuée.');
    assert.deepEqual(env.notices[0], ['Notification non envoyée.', false, 'warning']);
});

test('a confirmed local action refreshes both the tour panel and its originating list through GET only', async () => {
    const env = environment();
    env.workspace.panelUrl = '/tournee/'; env.workspace.originUrl = '/';
    env.workspace.refresh = async (url) => env.calls.push({url, options: {method:'GET'}});
    await env.workspace.refreshPanelAfterMutation();
    assert.deepEqual(env.calls.map(call=>call.url), ['/tournee/', '/']);
    assert.equal(env.calls.every(call=>!call.options?.method || call.options.method === 'GET'), true);
});

test('a failed panel refresh still updates the dashboard and never repeats the confirmed action', async () => {
    const env = environment(); env.workspace.panelUrl = '/tournee/'; env.workspace.originUrl = '/'; env.state.fail = '/tournee/';
    env.workspace.refresh = async (url) => env.calls.push({url, options:{method:'GET'}});
    await env.workspace.refreshPanelAfterMutation();
    assert.deepEqual(env.calls.map(call=>call.url), ['/tournee/', '/']);
    assert.equal(env.notices[0][2], 'warning');
});

test('a redirected tour list is reused instead of requesting the same list twice', async () => {
    const env = environment(); env.workspace.panelUrl = 'https://symboost.test/tournee/'; env.workspace.originUrl = '/';
    env.workspace.refresh = async (url, scope) => env.calls.push({url, scope});
    await env.workspace.refreshPanelAfterMutation({response:{url:'https://symboost.test/tournee/'}, page:{}}, 'tour-management');
    assert.deepEqual(env.calls, [{url:'/', scope:'tour-management'}]);
});

test('following related details returns through fresh GETs and restores each scroll position', async () => {
    const env = environment();
    await env.workspace.open('/stock/cartes/sim');
    env.content.scrollTop = 125;
    await env.workspace.open('/sim/type/5');
    env.content.scrollTop = 390;
    await env.workspace.open('/quota/2');
    assert.equal(env.back.hidden, false);
    await env.goBack();
    assert.equal(env.calls.at(-1).url, '/sim/type/5');
    assert.equal(env.content.scrollTop, 390);
    await env.goBack();
    assert.equal(env.calls.at(-1).url, '/stock/cartes/sim');
    assert.equal(env.content.scrollTop, 125);
    assert.equal(env.back.hidden, true);
    assert.equal(env.calls.every(({ options }) => options.method === undefined), true);
});

test('dirty or currently saving forms cannot be left through the history button', async () => {
    const env = environment();
    await env.workspace.open('/sim/type/5');
    await env.workspace.open('/sim/type/5/edit');
    env.workspace.dirty = true;
    env.state.confirm = false;
    await env.goBack();
    assert.equal(env.calls.length, 2);
    assert.equal(env.workspace.panelHistory.length, 1);
    env.workspace.dirty = false;
    env.workspace.panelBusy = true;
    await env.goBack();
    assert.equal(env.calls.length, 2);
    assert.match(env.notices.at(-1)[0], /en cours/);
});

test('a failed detail or failed return keeps the previous destination available without resending a write', async () => {
    const env = environment();
    await env.workspace.open('/stock/cartes/sim');
    await env.workspace.open('/sim/type/5');
    env.state.fail = '/quota/2';
    await env.workspace.open('/quota/2');
    assert.equal(env.workspace.panelHistory.at(-1).url, '/sim/type/5');
    env.state.fail = '/sim/type/5';
    await env.goBack();
    assert.equal(env.workspace.panelHistory.at(-1).url, '/sim/type/5');
    env.state.fail = null;
    await env.goBack();
    assert.equal(env.workspace.loadedPanelUrl, '/sim/type/5');
    assert.equal(env.workspace.panelHistory.length, 1);
    assert.equal(env.calls.every(({ options }) => options.method === undefined), true);
});

test('reloading the same detail does not duplicate history and closing starts a new path', async () => {
    const env = environment();
    await env.workspace.open('/sim/type/5');
    await env.workspace.open('https://symboost.test/sim/type/5');
    assert.equal(env.workspace.panelHistory.length, 0);
    await env.workspace.open('/quota/2');
    await env.workspace.close();
    assert.equal(env.dialog.open, false);
    assert.equal(env.workspace.panelHistory.length, 0);
    await env.workspace.open('/commande/1');
    assert.equal(env.back.hidden, true);
});

test('returning from a completed scan replaces the detail without duplicating the list', async () => {
    const env = environment();
    await env.workspace.open('/commercial/pointage');
    await env.workspace.open('/commercial/pointage/42');
    assert.equal(env.workspace.panelHistory.length, 1);
    await env.workspace.open('/commercial/pointage', null, { replace: true });
    assert.equal(env.workspace.panelHistory.length, 0);
    assert.equal(env.workspace.loadedPanelUrl, '/commercial/pointage');
    assert.equal(env.back.hidden, true);
});
