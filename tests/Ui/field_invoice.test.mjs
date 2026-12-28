import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';
import { parseJson } from '../../assets/lib/async_ui.js';
import { userErrorMessage } from '../../assets/lib/error_state.js';

const quote = { client: 'Boutique test', code: 'C001', orderIds: [3], quantity: 5, lines: [], htCents: 1235, vatCents: 247, totalCents: 1482, fingerprint: 'a'.repeat(64) };
const attempt = () => ({ quote: { ...quote }, body: { operationId: randomUUID(), orderIds: [3], fingerprint: quote.fingerprint, deliveryConfirmed: true, paymentMethod: 'Espèces', paymentReceived: true } });
const result = (id) => ({ completed: true, visitCompleted: true, tourId: 1, operationId: id, invoiceId: 7, invoiceUrl: '/commercial/factures/7' });
const json = (data, status = 200) => new Response(JSON.stringify(data), { status, headers: { 'Content-Type': 'application/json' } });

function environment({ transport, saved, storageFailure = false, autoConnect = true } = {}) {
    const calls = [], navigations = [], events = [], mutations = [], storage = new Map();
    const key = 'symboost.field-invoice.4.2';
    if (saved) storage.set(key, JSON.stringify(saved));
    const source = readFileSync(new URL('../../assets/controllers/field_invoice_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.Invoicing = class');
    const inputs = [];
    const context = vm.createContext({ Controller: class {}, AbortController, Intl, URLSearchParams, CustomEvent, setTimeout, clearTimeout, queueMicrotask,
        userErrorMessage, safeFetch: (...args) => context.fetch(...args),
        crypto: { randomUUID }, parseJson, mutation: (data) => mutations.push(data),
        localStorage: { getItem: (name) => storage.get(name) || null, setItem: (name, value) => { if (storageFailure) throw new Error('Storage disabled'); storage.set(name, value); }, removeItem: (name) => storage.delete(name) },
        window: { __symBoostAsyncWorkspace: { open: async (url) => navigations.push(url) } },
        fetch: async (url, options) => { calls.push({ url, options }); return transport ? transport(url, options) : json({ quote }); },
    });
    vm.runInContext(source, context);
    const controller = new context.Invoicing();
    const target = () => ({ hidden: false, disabled: false, checked: false, textContent: '', classList: { toggle() {} }, setAttribute() {}, toggleAttribute() {} });
    for (const name of ['review', 'payment', 'feedback', 'consent', 'submitButton', 'backButton', 'verifyButton', 'closeButton', 'connection', 'stepOne', 'stepTwo']) controller[`${name}Target`] = target();
    controller.dialogTarget = { open: false, showModal() { this.open = true; }, close() { this.open = false; }, querySelectorAll: () => inputs, querySelector: () => null, setAttribute() {} };
    controller.element = { dataset: { deliveryOrderIds: '[3]' }, dispatchEvent: (event) => events.push(event) };
    controller.clientIdValue = '2'; controller.userIdValue = '4'; controller.tokenValue = 'csrf';
    controller.renderQuote = () => {};
    controller.selection = () => ({ paymentMethod: 'Espèces', paymentReceived: true });
    if (autoConnect) controller.connect();
    return { controller, calls, navigations, events, mutations, storage, key };
}

async function ready(env) { await env.controller.open(); env.controller.consentTarget.checked = true; env.controller.setStep(2); }
const submit = (env) => env.controller.submit({ preventDefault() {} });

test('opening checks the server but issues no invoice, and review requires consent', async () => {
    const env = environment();
    await env.controller.open();
    assert.equal(env.calls.length, 1);
    assert.match(env.calls[0].url, /facturation\?orders%5B%5D=3/);
    assert.equal(env.calls[0].options.cache, 'no-store');
    assert.equal(env.controller.submitButtonTarget.disabled, true);
    await submit(env);
    assert.equal(env.controller.step, 1);
    env.controller.consentTarget.checked = true;
    await submit(env);
    assert.equal(env.controller.step, 2);
    assert.equal(env.calls.length, 1);
});

test('a failed last connectivity check sends no mutation', async () => {
    let reads = 0;
    const env = environment({ transport: () => { if (++reads > 1) throw new TypeError('Offline'); return json({ quote }); } });
    await ready(env);
    await submit(env);
    assert.equal(env.calls.filter((call) => call.options.method === 'POST').length, 0);
    assert.equal(env.storage.size, 0);
    assert.equal(env.controller.working, false);
});

test('a changed server quote returns to review and never invoices the old amount', async () => {
    let reads = 0;
    const env = environment({ transport: () => json({ quote: ++reads === 1 ? quote : { ...quote, fingerprint: 'b'.repeat(64), totalCents: 2400 } }) });
    await ready(env);
    await submit(env);
    assert.equal(env.controller.step, 1);
    assert.equal(env.controller.consentTarget.checked, false);
    assert.equal(env.calls.filter((call) => call.options.method === 'POST').length, 0);
});

test('final validation persists its reference before a CSRF protected write', async () => {
    let env;
    env = environment({ transport: (url, options) => {
        if (options.method !== 'POST') return json({ quote });
        const body = JSON.parse(options.body);
        assert.equal(JSON.parse(env.storage.get(env.key)).body.operationId, body.operationId);
        assert.equal(options.headers['X-CSRF-TOKEN'], 'csrf');
        assert.equal(body.deliveryConfirmed, true);
        assert.equal(body.paymentMethod, 'Espèces');
        assert.equal('totalCents' in body, false);
        return json(result(body.operationId));
    } });
    await ready(env);
    await submit(env);
    assert.equal(env.calls.length, 3);
    assert.equal(env.mutations.length, 1);
    assert.equal(env.events.some((event) => event.type === 'field-invoice:completed'), true);
    assert.equal(env.events.find((event) => event.type === 'field-invoice:completed').detail.visitCompleted, true);
    assert.deepEqual(env.navigations, ['/commercial/factures/7']);
    assert.equal(env.storage.size, 0);
});

test('double-clicking the final action sends one mutation', async () => {
    const env = environment({ transport: (url, options) => options.method === 'POST' ? json(result(JSON.parse(options.body).operationId)) : json({ quote }) });
    await ready(env);
    await Promise.all([submit(env), submit(env)]);
    assert.equal(env.calls.filter((call) => call.options.method === 'POST').length, 1);
});

test('a lost response preserves the reference and manual verification only reads', async () => {
    let pending;
    const env = environment({ transport: (url, options) => {
        if (options.method === 'POST') { pending = JSON.parse(options.body); throw new TypeError('Response lost'); }
        return json(url.includes('/facturation?') ? { quote } : result(pending.operationId));
    } });
    await ready(env);
    await submit(env);
    assert.equal(env.storage.size, 1);
    assert.equal(env.controller.verifyButtonTarget.hidden, false);
    assert.equal(env.controller.backButtonTarget.disabled, true);
    await env.controller.verify();
    assert.equal(env.calls.filter((call) => call.options.method === 'POST').length, 1);
    assert.equal(env.storage.size, 0);
    assert.deepEqual(env.navigations, ['/commercial/factures/7']);
});

test('reloading an uncertain attempt only looks up the original receipt', async () => {
    const saved = attempt();
    const env = environment({ saved, transport: () => json(result(saved.body.operationId)) });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(env.calls.length, 1);
    assert.equal(env.calls[0].options.method, undefined);
    assert.match(env.calls[0].url, new RegExp(saved.body.operationId));
    assert.deepEqual(env.navigations, ['/commercial/factures/7']);
});

test('a manual retry reads first and sends exactly the same reference and payment', async () => {
    const saved = attempt();
    const env = environment({ saved, autoConnect: false, transport: (url, options) => options.method === 'POST'
        ? json(result(saved.body.operationId)) : json(url.includes('?') ? { quote } : { completed: false }) });
    env.controller.connected = true; env.controller.reads = new Set();
    await env.controller.open();
    await submit(env);
    const writes = env.calls.filter((call) => call.options.method === 'POST');
    assert.equal(writes.length, 1);
    assert.deepEqual(JSON.parse(writes[0].options.body), saved.body);
    assert.equal(env.calls[1].options.method, undefined);
});

test('failed receipt lookup does not permit a blind retry', async () => {
    const saved = attempt();
    const env = environment({ saved, autoConnect: false, transport: () => { throw new TypeError('Offline'); } });
    env.controller.connected = true; env.controller.reads = new Set();
    await env.controller.open();
    await submit(env);
    assert.equal(env.calls.filter((call) => call.options.method === 'POST').length, 0);
    assert.equal(env.storage.size, 1);
});

test('disabled browser storage blocks the write before it can become untraceable', async () => {
    const env = environment({ storageFailure: true });
    await ready(env);
    await submit(env);
    assert.equal(env.calls.filter((call) => call.options.method === 'POST').length, 0);
    assert.match(env.controller.feedbackTarget.textContent, /référence de validation/);
});

test('an expired session cannot pass preflight or create an invoice', async () => {
    let reads = 0;
    const env = environment({ transport: () => ++reads === 1 ? json({ quote }) : json({}, 401) });
    await ready(env);
    await submit(env);
    assert.equal(env.calls.filter((call) => call.options.method === 'POST').length, 0);
    assert.match(env.controller.feedbackTarget.textContent, /session a expiré|Veuillez vous reconnecter/);
});

test('an incomplete success response cannot erase the reference or open an unrelated page', async () => {
    const env = environment({ transport: (url, options) => options.method === 'POST' ? json({ completed: true }) : json({ quote }) });
    await ready(env);
    await submit(env);
    assert.equal(env.storage.size, 1);
    assert.equal(env.navigations.length, 0);
    assert.equal(env.controller.verifyButtonTarget.hidden, false);
});
