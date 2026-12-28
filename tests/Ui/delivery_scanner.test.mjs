import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';
import { userErrorMessage } from '../../assets/lib/error_state.js';

function node(tagName) {
    const element = { tagName, children: [], attributes: {}, className: '', textContent: '',
        append(...children) { this.children.push(...children); },
        replaceChildren(...children) { this.children = children; },
        setAttribute(name, value) { this.attributes[name] = value; } };
    element.classList = { add: (value) => { element.className += ` ${value}`; } };
    return element;
}
const descendants = (element) => [element, ...element.children.flatMap(descendants)];

test('type names in live sales link to the real catalog record only when the server enables it', () => {
    const env = environment();
    env.controller.typeUrlTemplateValue = '/sim/type/__id__';
    const sale = { id: 1, numero: 'FIELD-1', typeCarte: '<Carte>', typeId: 7, qte: 5, total: '12.35', status: 'validee', date: '11/12/2026' };
    const card = env.controller.createOrder(sale, 12.35);
    const link = descendants(card).find((element) => element.tagName === 'a');
    assert.equal(link.href, '/sim/type/7');
    assert.equal(link.textContent, '<Carte>');
    assert.equal(link.title, 'Voir le type de carte');
    env.controller.typeUrlTemplateValue = '';
    assert.equal(descendants(env.controller.createOrder(sale, 12.35)).some((element) => element.tagName === 'a'), false);
});

test('completed visit stops polling and rejects further scans without a forbidden refresh', async () => {
    const env = environment();
    env.controller.invoiceCompleted({ detail: { visitCompleted: true } });
    env.controller.invoiceBusy({ detail: { busy: false } });
    await env.controller.refreshOrders();
    await env.controller.processScan();
    env.controller.handleVisibilityChange();
    assert.equal(env.calls.length, 0);
    assert.equal(env.controller.inputTarget.disabled, true);
    assert.equal(env.controller.invoiceButtonTarget.disabled, true);
    assert.equal(env.controller.pollTimer, null);
    assert.match(env.controller.feedbackTarget.textContent, /Visite terminée/);
});

test('partial invoicing keeps the scanner available and refreshes the remaining sales', async () => {
    const env = environment();
    env.controller.invoiceCompleted({ detail: { visitCompleted: false } });
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.equal(env.calls.length, 1);
    assert.equal(env.controller.visitCompleted, false);
    assert.equal(env.controller.inputTarget.disabled, false);
});

function environment({ network = false, confirm = true, readPayload = [], writePayload = { success: 'Enregistré.' } } = {}) {
    const calls = [], mutations = [], listeners = new Map(), celebrations = [];
    const source = readFileSync(new URL('../../assets/controllers/delivery_scanner_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.Scanner = class');
    const workspace = { dialog: { open: true }, content: { contains: () => true }, dirty: true };
    const context = vm.createContext({ Controller: class {}, AbortController, Intl, CustomEvent, Headers, userErrorMessage,
        safeFetch: (...args) => context.fetch(...args), confirmAction: async () => confirm,
        document: { hidden: false, createElement: node, addEventListener: (name, fn) => listeners.set(name, fn), removeEventListener: (name) => listeners.delete(name) },
        window: { __symBoostAsyncWorkspace: workspace, setInterval: () => 1, clearInterval() {} },
        mutation: (payload) => mutations.push(payload), parseJson: async (response) => response.payload,
        celebrateGift: () => { celebrations.push(true); return () => {}; },
        fetch: async (url, options) => {
            calls.push({ url, options });
            if (network) throw new TypeError('Disconnected');
            return { ok: true, payload: options.method === 'POST' ? writePayload : readPayload };
        },
    });
    vm.runInContext(source, context);
    const controller = new context.Scanner();
    controller.element = { setAttribute() {}, dispatchEvent(event) { calls.push({ event }); } };
    controller.inputTarget = { value: '02GBA000000001', disabled: false, focus() {} };
    controller.invoiceButtonTarget = { disabled: false };
    controller.feedbackTarget = node('div');
    controller.clientIdValue = '2';
    controller.tokenValue = 'csrf-for-client-2';
    controller.codeFormatsValue = [{ prefix: '02GBA', digits: 9 }];
    controller.initialOrdersValue = [];
    controller.renderOrders = () => {};
    controller.renderLoadError = () => {};
    controller.connect();
    return { controller, calls, workspace, mutations, listeners, celebrations };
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
    assert.equal(writes[0].options.headers.get('X-CSRF-TOKEN'), 'csrf-for-client-2');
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
    assert.match(env.controller.feedbackTarget.textContent, /Vérifiez la liste des ventes/);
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

test('only a server-confirmed offered scan triggers the shared gift celebration', async () => {
    const env = environment({ writePayload: { success: 'Chapelet offert !', gift: { orderNumber: 'CDE_000001' } } });
    await env.controller.processScan();
    assert.equal(env.celebrations.length, 1);
    assert.match(env.controller.feedbackTarget.textContent, /Chapelet offert/);
    await env.controller.refreshOrders();
    assert.equal(env.celebrations.length, 1);
});

test('paid scans and lost responses do not celebrate a gift', async () => {
    for (const options of [{}, { network: true }]) {
        const env = environment(options);
        await env.controller.processScan();
        assert.equal(env.celebrations.length, 0);
    }
});

const tourTariff = { version: 1, totalCents: 800, tiers: [
    { from: 4, to: 5, quantity: 2, unitPriceCents: 100 },
    { from: 6, to: 8, quantity: 3, unitPriceCents: 200 },
], catalogueQuantity: 0, catalogueUnitPriceCents: 300 };

test('a confirmed tour tariff shows exact tier prices and never triggers confetti', async () => {
    const env = environment({ writePayload: { success: 'Enregistré.', tariff: { ...tourTariff, orderNumber: 'FIELD-2' } } });
    await env.controller.processScan();
    const nodes = descendants(env.controller.feedbackTarget);
    assert.match(env.controller.feedbackTarget.className, /is-tariff/);
    assert.ok(nodes.some((item) => item.textContent === 'Tarif de tournée appliqué'));
    assert.ok(nodes.some((item) => item.textContent === 'Cartes 4 à 5 · tarif de tournée'));
    assert.ok(nodes.some((item) => /2,00.*HT \/ SIM/.test(item.textContent)));
    assert.equal(env.celebrations.length, 0);
    await env.controller.refreshOrders();
    assert.equal(env.celebrations.length, 0);
});

test('reloaded sales keep their frozen tariff breakdown without replaying the scan effect', () => {
    const env = environment();
    const card = env.controller.createOrder({ numero: 'FIELD-2', tariff: tourTariff }, 8);
    assert.match(card.className, /is-field-tariff/);
    assert.ok(descendants(card).some((item) => item.tagName === 'details'));
    assert.equal(env.celebrations.length, 0);
    assert.doesNotMatch(env.controller.feedbackTarget.className, /is-tariff/);
});

test('catalogue, invalid metadata, network failures and gifts do not display a tariff notice', async () => {
    for (const options of [{}, { network: true }, { writePayload: { tariff: { version: 1, tiers: [] } } },
        { writePayload: { gift: { orderNumber: 'GIFT-1' }, tariff: tourTariff } }]) {
        const env = environment(options);
        await env.controller.processScan();
        assert.doesNotMatch(env.controller.feedbackTarget.className, /is-tariff/);
    }
    const env = environment();
    const gift = env.controller.createOrder({ offered: true, tariff: tourTariff }, 0);
    assert.doesNotMatch(gift.className, /is-field-tariff/);
});

test('a mixed tier and catalogue scan shows the catalogue portion explicitly', () => {
    const env = environment();
    const list = env.controller.tariffBreakdown({ ...tourTariff, catalogueQuantity: 3 });
    assert.ok(descendants(list).some((item) => item.textContent === 'Tarif catalogue'));
    assert.ok(descendants(list).some((item) => /3,00.*HT \/ SIM/.test(item.textContent)));
});

test('the same confirmed gift is never celebrated twice on a repeated response', async () => {
    const env = environment({ writePayload: { gift: { orderNumber: 'CDE_000001' } } });
    await env.controller.processScan();
    env.controller.inputTarget.value = '02GBA000000002';
    await env.controller.processScan();
    assert.equal(env.celebrations.length, 1);
});

test('offered sales show the gift next to their reference, a struck price and zero due', () => {
    const { controller } = environment();
    const gift = controller.createOrder({ numero: 'CDE_000001', offered: true, referenceCents: 10000, qte: 10 }, 0);
    const elements = descendants(gift);
    assert.match(gift.className, /is-field-gift/);
    assert.equal(elements.filter((element) => element.tagName === 'del').length, 1);
    assert.match(elements.find((element) => element.tagName === 'del').textContent, /100,00/);
    assert.equal(elements.some((element) => element.attributes['aria-label'] === 'Chapelet offert'), true);
    assert.equal(elements.some((element) => element.tagName === 'strong' && /0,00/.test(element.textContent)), true);
    const paid = descendants(controller.createOrder({ numero: 'CDE_000002', offered: false, referenceCents: 10000, qte: 10 }, 100));
    assert.equal(paid.some((element) => element.tagName === 'del' || element.attributes['aria-label'] === 'Chapelet offert'), false);
});
