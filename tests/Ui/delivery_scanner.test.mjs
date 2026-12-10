import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function environment({ network = false, confirm = true, readPayload = [] } = {}) {
    const calls = [], mutations = [], listeners = new Map();
    const source = readFileSync(new URL('../../assets/controllers/delivery_scanner_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.Scanner = class');
    const workspace = { dialog: { open: true }, content: { contains: () => true }, dirty: true };
    const context = vm.createContext({ Controller: class {}, AbortController, Intl, CustomEvent, confirmAction: async () => confirm,
        document: { hidden: false, addEventListener: (name, fn) => listeners.set(name, fn), removeEventListener: (name) => listeners.delete(name) },
        window: { __symBoostAsyncWorkspace: workspace, setInterval: () => 1, clearInterval() {} },
        mutation: (payload) => mutations.push(payload), parseJson: async (response) => response.payload,
        fetch: async (url, options) => {
            calls.push({ url, options });
            if (network) throw new TypeError('Disconnected');
            return { ok: true, payload: options.method === 'POST' ? { success: 'Enregistré.' } : readPayload };
        },
    });
    vm.runInContext(source, context);
    const controller = new context.Scanner();
    controller.element = { setAttribute() {}, dispatchEvent(event) { calls.push({ event }); } };
    controller.inputTarget = { value: '02GBA000000001', disabled: false, focus() {} };
    controller.invoiceButtonTarget = { disabled: false };
    controller.feedbackTarget = { textContent: '', className: '' };
    controller.clientIdValue = '2';
    controller.tokenValue = 'csrf-for-client-2';
    controller.codeFormatsValue = [{ prefix: '02GBA', digits: 9 }];
    controller.initialOrdersValue = [];
    controller.renderOrders = () => {};
    controller.renderLoadError = () => {};
    controller.connect();
    return { controller, calls, workspace, mutations, listeners };
}

test('delivery initially uses server-rendered sales without a duplicate read', () => {
    const env = environment();
    assert.equal(env.calls.length, 0);
    assert.equal(env.listeners.has('visibilitychange'), true);
    env.controller.disconnect();
    assert.equal(env.listeners.size, 0);
});

test('two simultaneous scans send one CSRF-protected mutation and release the modal', async () => {
    const env = environment();
    await Promise.all([env.controller.processScan(), env.controller.processScan()]);
    const writes = env.calls.filter(({ options }) => options.method === 'POST');
    assert.equal(writes.length, 1);
    assert.equal(writes[0].options.headers['X-CSRF-TOKEN'], 'csrf-for-client-2');
    assert.equal(writes[0].options.signal, undefined);
    assert.equal(env.mutations.length, 1);
    assert.equal(env.workspace.panelBusy, false);
    assert.equal(env.controller.invoiceButtonTarget.disabled, false);
    assert.equal(env.controller.inputTarget.value, '');
});

test('an uncertain scan preserves the code and never retries the write', async () => {
    const env = environment({ network: true });
    await env.controller.processScan();
    assert.equal(env.calls.length, 1);
    assert.equal(env.controller.inputTarget.value, '02GBA000000001');
    assert.match(env.controller.feedbackTarget.textContent, /Vérifiez les ventes/);
    assert.equal(env.controller.busy, false);
    assert.equal(env.workspace.panelBusy, false);
});

test('opening the invoice workflow never validates delivery directly', async () => {
    const env = environment();
    env.controller.element.dispatchEvent = (event) => env.calls.push({ event });
    await env.controller.validateDelivery();
    assert.equal(env.calls.length, 1);
    assert.equal(env.calls[0].event.type, 'delivery:invoice');
    assert.equal(env.controller.busy, false);
    assert.equal(env.controller.inputTarget.disabled, false);
});

test('incomplete chapelet codes cannot be submitted', async () => {
    const env = environment();
    env.controller.inputTarget.value = '02GBA123';
    await env.controller.processScan();
    assert.equal(env.calls.length, 0);
    assert.match(env.controller.feedbackTarget.textContent, /3\/9/);
});

test('one read refreshes sales and the server-calculated delivery recap together', async () => {
    const env = environment({ readPayload: { sales: [{ qte: 5 }], summaryHtml: '<section>5 SIM restantes</section>' } });
    let sales, recap;
    env.controller.renderOrders = (value) => { sales = value; };
    env.controller.renderSummary = (value) => { recap = value; };
    await env.controller.refreshOrders();
    assert.equal(env.calls.length, 1);
    assert.match(env.calls[0].url, /\?deliverySummary=1$/);
    assert.equal(sales[0].qte, 5);
    assert.equal(recap, '<section>5 SIM restantes</section>');
});
