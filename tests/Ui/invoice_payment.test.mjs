import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

// Run the actual Stimulus methods with small DOM/API adapters. This verifies the
// contract between payment rendering and the independently implemented filters.
function controller(file, adapters) {
    const source = readFileSync(new URL(`../../assets/controllers/${file}`, import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '')
        .replace('export default class', 'globalThis.ControllerUnderTest = class');
    const context = vm.createContext({ Controller: class {}, ...adapters });
    vm.runInContext(source, context, { filename: file });
    return new context.ControllerUnderTest();
}

function environment(success = true) {
    const attributes = new Map();
    const button = { setAttribute: (key, value) => attributes.set(key, value), removeAttribute: (key) => attributes.delete(key) };
    const classes = new Set(['sb-status-warning']);
    const status = { classList: { remove: (name) => classes.delete(name), add: (name) => classes.add(name) }, textContent: 'En attente' };
    const date = { textContent: 'En attente de règlement' };
    const trigger = { removed: false, remove() { this.removed = true; } };
    const table = {};
    const row = { dataset: { invoicePayment: 'pending', invoiceDocument: 'invoice' }, querySelector: (selector) => ({ '[data-invoice-payment-status]': status, '[data-invoice-payment-date]': date, '[data-invoice-payment-trigger]': trigger })[selector] };
    const form = { action: '/facture/42/update-paiement', querySelector: () => button, closest: () => ({}), setAttribute: (key, value) => attributes.set(key, value), removeAttribute: (key) => attributes.delete(key) };
    const events = [];
    let requests = 0;
    let invalidated = false;
    const adapters = {
        document: { getElementById: () => row, dispatchEvent: (event) => events.push(event) },
        window: { bootstrap: { Modal: { getInstance: () => ({ hide() {} }) } } },
        FormData: class { constructor(value) { assert.equal(value, form); } },
        CustomEvent: class { constructor(type, options) { this.type = type; this.detail = options?.detail; } },
        fetch: async () => { requests++; return { ok: success, json: async () => ({ success, message: success ? 'Paiement confirmé.' : 'Jeton expiré.', modePaiement: 'Carte', paidAt: '14/10/2026' }) }; },
        parseJson: (response) => response.json(),
        invalidateTableRow: (value) => { assert.equal(value, row); invalidated = true; },
        mutation: (detail) => events.push({ type: 'mutation', detail }),
    };
    const payment = controller('invoice_payment_controller.js', adapters);
    payment.element = form;
    payment.invoiceIdValue = 42;
    const workspace = controller('invoice_workspace_controller.js', adapters);
    workspace.element = { querySelector: () => table };
    workspace.invoiceTarget = workspace.creditTarget = workspace.pendingTarget = { checked: true };
    workspace.paidTarget = { checked: false };
    return { payment, workspace, row, status, date, trigger, table, events, attributes, button, requests: () => requests, invalidated: () => invalidated };
}

test('a paid invoice immediately leaves the pending filter and enters the paid filter', async () => {
    const env = environment();
    const settings = { nTable: env.table, aoData: [{ nTr: env.row }] };
    assert.equal(env.workspace.matches(settings, 0), true);
    await env.payment.submit({ preventDefault() {}, submitter: env.button });
    assert.equal(env.row.dataset.invoicePayment, 'paid');
    assert.equal(env.workspace.matches(settings, 0), false);
    env.workspace.paidTarget.checked = true;
    assert.equal(env.workspace.matches(settings, 0), true);
    assert.match(env.status.textContent, /Payé/);
    assert.match(env.date.textContent, /14\/10\/2026/);
    assert.equal(env.trigger.removed, true);
    assert.equal(env.invalidated(), true);
    assert.equal(env.events.some((event) => event.type === 'sb:invoice-paid'), true);
    assert.equal(env.attributes.has('disabled'), false);
});

test('double submission records one payment request', async () => {
    const env = environment();
    const event = { preventDefault() {}, submitter: env.button };
    await Promise.all([env.payment.submit(event), env.payment.submit(event)]);
    assert.equal(env.requests(), 1);
});

test('a rejected payment keeps the old status and allows a deliberate retry', async () => {
    const env = environment(false);
    await env.payment.submit({ preventDefault() {}, submitter: env.button });
    assert.equal(env.row.dataset.invoicePayment, 'pending');
    assert.equal(env.status.textContent, 'En attente');
    assert.equal(env.trigger.removed, false);
    assert.equal(env.attributes.has('disabled'), false);
    assert.equal(env.events.some((event) => event.type === 'sb:ajax-feedback' && event.detail.isError), true);
});
