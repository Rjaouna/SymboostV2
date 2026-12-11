import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function environment(method = 'post', reply = 'success') {
    const requests = [], navigations = [];
    const form = { method, action: 'https://symboost.test/user/commande/new',
        values: { 'quantities[1]': '2', 'quantities[2]': '0', step: '2', _draft: 'same-draft', ...(method === 'post' ? { _wizard: '1', _token: 'csrf-token', confirmed: '1' } : {}) },
        reportValidity: () => true };
    const source = readFileSync(new URL('../../assets/controllers/order_form_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.OrderController = class');
    const context = vm.createContext({ Controller: class {}, URL, URLSearchParams,
        window: { location: { href: 'https://symboost.test/', origin: 'https://symboost.test', assign: (url) => navigations.push(url) } },
        FormData: class { constructor(form) { this.values = form.values; } get(key) { return this.values[key]; } *[Symbol.iterator]() { yield* Object.entries(this.values); } },
        fetch: async (url, options) => { requests.push({ url, options }); if (reply === 'network') throw new TypeError('Connection interrupted'); return { ok: reply === 'success' || typeof reply === 'object', payload: typeof reply === 'object' ? reply : { success: reply === 'success', message: 'Quota modifié.' } }; },
        parseJson: (response) => response.payload,
    });
    vm.runInContext(source, context);
    const controller = new context.OrderController();
    controller.formTarget = form;
    controller.element = { setAttribute() {}, removeAttribute() {} };
    controller.connected = false;
    controller.update = () => {};
    controller.navigate = async (url) => { navigations.push(url); };
    return { controller, form, requests, navigations, event: { preventDefault() {} } };
}

test('intermediate order steps navigate with GET and never create an order', async () => {
    const env = environment('get');
    await env.controller.submit(env.event);
    assert.equal(env.requests.length, 0);
    assert.equal(env.navigations.length, 1);
    const url = new URL(env.navigations[0]);
    assert.equal(url.searchParams.get('quantities[1]'), '2');
    assert.equal(url.searchParams.get('step'), '2');
    assert.equal(url.searchParams.get('_draft'), 'same-draft');
    assert.equal(url.searchParams.has('_token'), false);
});

test('shipping book links preserve the selected address and cart without confirmation or CSRF tokens', () => {
    const env = environment('post');
    env.controller.hasFormTarget = true;
    env.form.values.shippingAddress = '42';
    const links = [{ href: 'https://symboost.test/client/adresses-livraison/nouvelle' }, { href: 'https://symboost.test/client/adresses-livraison' }];
    env.controller.element.querySelector = () => ({ querySelectorAll: () => links });
    env.controller.updateShippingLinks();
    for (const link of links) {
        const back = new URL(new URL(link.href).searchParams.get('returnTo'), 'https://symboost.test');
        assert.equal(back.pathname, '/user/commande/new');
        assert.equal(back.searchParams.get('shippingAddress'), '42');
        assert.equal(back.searchParams.get('quantities[1]'), '2');
        assert.equal(back.searchParams.get('_draft'), 'same-draft');
        assert.equal(back.searchParams.get('step'), '1');
        assert.equal(back.searchParams.has('_token'), false);
        assert.equal(back.searchParams.has('confirmed'), false);
    }
});

test('a legacy hosted checkout redirects to Stripe once and keeps the same draft', async () => {
    const env = environment('post', {success: true, checkoutUrl: 'https://checkout.stripe.com/c/pay/cs_test_offline'});
    env.controller.connected = true;
    await Promise.all([env.controller.submit(env.event), env.controller.submit(env.event)]);
    assert.equal(env.requests.length, 1);
    assert.deepEqual(env.navigations, ['https://checkout.stripe.com/c/pay/cs_test_offline']);
    assert.equal(env.requests[0].options.body.get('_draft'), 'same-draft');
});

test('a new embedded checkout opens its local payment page once', async () => {
    const env = environment('post', {success: true, checkoutUrl: '/paiement/offline'});
    env.controller.connected = true;
    await Promise.all([env.controller.submit(env.event), env.controller.submit(env.event)]);
    assert.equal(env.requests.length, 1);
    assert.deepEqual(env.navigations, ['https://symboost.test/paiement/offline']);
});

test('an untrusted checkout redirect preserves the form and reports an error', async () => {
    const env = environment('post', {success: true, checkoutUrl: 'https://checkout.stripe.com.attacker.test/pay'});
    env.controller.connected = true;
    let message;
    env.controller.feedback = (text) => { message = text; };
    await env.controller.submit(env.event);
    assert.equal(env.navigations.length, 0);
    assert.match(message, /invalide/);
    assert.equal(env.controller.busy, false);
});

test('double final submission sends one confirmed request with CSRF and draft identity', async () => {
    const env = environment();
    await Promise.all([env.controller.submit(env.event), env.controller.submit(env.event)]);
    assert.equal(env.requests.length, 1);
    const options = env.requests[0].options;
    assert.equal(options.method, 'POST');
    assert.equal(options.body.get('_token'), 'csrf-token');
    assert.equal(options.body.get('_draft'), 'same-draft');
    assert.equal(options.body.get('confirmed'), '1');
    assert.equal(options.signal, undefined);
    assert.equal(env.controller.done, true);
});

test('a rejected confirmation preserves the selection and allows correction', async () => {
    const env = environment('post', 'rejected');
    await env.controller.submit(env.event);
    assert.equal(env.controller.done, undefined);
    assert.equal(env.controller.busy, false);
    assert.equal(env.form.values['quantities[1]'], '2');
    assert.equal(env.requests.length, 1);
});

test('an interrupted confirmation is never retried automatically', async () => {
    const env = environment('post', 'network');
    await env.controller.submit(env.event);
    assert.equal(env.requests.length, 1);
    assert.equal(env.form.values._draft, 'same-draft');
    assert.equal(env.controller.busy, false);
});

test('an invalid native form cannot advance or send a final request', async () => {
    const env = environment();
    env.form.reportValidity = () => false;
    await env.controller.submit(env.event);
    assert.equal(env.requests.length, 0);
    assert.equal(env.navigations.length, 0);
});

function previewEnvironment(step, quantity = '0') {
    const env = environment();
    const selected = {value: '1', selectedOptions: [{dataset: {name: 'Carte SIM 5', price: '5', remaining: '40'}}]};
    const quantityInput = {value: quantity};
    env.form.elements = {namedItem: name => name === 'simType' ? selected : quantityInput};
    const stepElement = {dataset: {step: String(step)}, querySelectorAll: () => []};
    env.controller.element.querySelector = () => stepElement;
    env.controller.hasFormTarget = true;
    env.controller.previewTypeTarget = {};
    env.controller.availabilityTarget = {};
    env.controller.submitTarget = {};
    env.controller.confirmationTarget = {checked: false};
    for (const name of ['PreviewQuantity', 'PreviewCards', 'PreviewTotal', 'PreviewTotalLabel', 'PreviewPricing', 'PreviewBaseTotal', 'PreviewDiscount', 'PreviewDiscountLabel', 'PreviewDetails', 'PreviewEmpty']) {
        env.controller[`has${name}Target`] = true;
        const property = `${name[0].toLowerCase()}${name.slice(1)}Target`;
        env.controller[property] = {};
    }
    env.updatePreview = () => Object.getPrototypeOf(env.controller).update.call(env.controller);
    env.quantity = quantityInput;
    return env;
}

function cartEnvironment(step, lines) {
    const env = previewEnvironment(step);
    env.controller.hasProductTarget = true;
    env.controller.productTargets = lines.map((line) => {
        const input = {value: String(line.quantity), max: '10', disabled: Boolean(line.disabled)};
        return {
            dataset: {id: line.id, name: line.name, denomination: line.denomination, price: '2.47', remaining: line.disabled ? '0' : '10',
                cardsPerBundle: String(line.cardsPerBundle ?? 5),
                ...(line.baseUnitPriceCents !== undefined ? {baseUnitPriceCents: String(line.baseUnitPriceCents)} : {}),
                ...(line.unitPriceCents !== undefined ? {unitPriceCents: String(line.unitPriceCents)} : {}),
                discountBasisPoints: String(line.discountBasisPoints ?? 0)},
            querySelector: selector => selector === '[data-order-quantity]' ? input : null,
        };
    });
    return env;
}

test('multiple products calculate a single estimate and preserve every quantity on back links', () => {
    const env = cartEnvironment(1, [
        {id: '1', name: 'SIM 5', denomination: '5', quantity: 2},
        {id: '2', name: 'SIM 10', denomination: '10', quantity: 3},
    ]);
    const link = {href: 'https://symboost.test/user/commande/new?step=1&_draft=draft&types%5B0%5D=99&quantities%5B99%5D=1'};
    env.controller.element.querySelector = () => ({dataset: {step: '1'}, querySelectorAll: selector => selector === 'a[data-order-step]' ? [link] : []});
    env.updatePreview();
    assert.equal(env.controller.previewQuantityTarget.textContent, '5');
    assert.equal(env.controller.previewCardsTarget.textContent, '25');
    assert.match(env.controller.previewTotalTarget.textContent, /61,75/);
    assert.equal(env.controller.submitTarget.disabled, false);
    const params = new URL(link.href).searchParams;
    assert.deepEqual(params.getAll('types[]'), ['1', '2']);
    assert.equal(params.get('quantities[1]'), '2');
    assert.equal(params.get('quantities[2]'), '3');
    assert.equal(params.has('quantities[99]'), false);
    assert.equal(params.get('_draft'), 'draft');
});

test('mixed formats weight SIM quantities and prices independently of bundle quotas', () => {
    const env = cartEnvironment(1, [
        {id: '1', name: 'Syma', quantity: 2, cardsPerBundle: 5, baseUnitPriceCents: 300, unitPriceCents: 240, discountBasisPoints: 2000},
        {id: '2', name: 'SFR', quantity: 3, cardsPerBundle: 10, baseUnitPriceCents: 200, unitPriceCents: 160, discountBasisPoints: 2000},
    ]);
    env.updatePreview();
    assert.equal(env.controller.previewQuantityTarget.textContent, '5');
    assert.equal(env.controller.previewCardsTarget.textContent, '40');
    assert.match(env.controller.previewBaseTotalTarget.textContent, /90,00/);
    assert.match(env.controller.previewDiscountTarget.textContent, /−18,00/);
    assert.match(env.controller.previewTotalTarget.textContent, /72,00/);
    for (const invalid of ['0', '-1', '1.5', '1001', 'bad']) {
        env.controller.productTargets[1].dataset.cardsPerBundle = invalid;
        env.updatePreview();
        assert.equal(env.controller.submitTarget.disabled, true);
        assert.equal(env.controller.previewDetailsTarget.hidden, true);
    }
});

test('similar names have independent quotas and an excessive quantity hides the estimate', () => {
    const env = cartEnvironment(1, [
        {id: '1', name: 'SIM 5', denomination: '5', quantity: 6},
        {id: '2', name: 'SIM alternative 5', denomination: '5', quantity: 6},
    ]);
    env.updatePreview();
    assert.equal(env.controller.submitTarget.disabled, false);
    assert.equal(env.controller.previewDetailsTarget.hidden, false);
    env.controller.productTargets[0].querySelector('[data-order-quantity]').value = '11';
    env.updatePreview();
    assert.equal(env.controller.submitTarget.disabled, true);
    assert.equal(env.controller.previewDetailsTarget.hidden, true);
});

test('the first step shows quantity and price estimates immediately', () => {
    const env = previewEnvironment(1, '2');
    env.updatePreview();
    assert.equal(env.controller.previewTypeTarget.textContent, 'Carte SIM 5');
    assert.equal(env.controller.availabilityTarget.textContent, '40 chapelets');
    assert.equal(env.controller.submitTarget.disabled, false);
});

test('the quantity estimate appears for valid input and hides again when the quantity is cleared or invalid', () => {
    const env = previewEnvironment(1);
    env.updatePreview();
    assert.equal(env.controller.previewDetailsTarget.hidden, true);
    assert.equal(env.controller.previewEmptyTarget.hidden, false);
    assert.equal(env.controller.previewTotalTarget.textContent, '');
    assert.equal(env.controller.submitTarget.disabled, true);
    env.quantity.value = '2';
    env.updatePreview();
    assert.equal(env.controller.previewDetailsTarget.hidden, false);
    assert.equal(env.controller.previewEmptyTarget.hidden, true);
    assert.equal(env.controller.previewQuantityTarget.textContent, '2');
    assert.equal(env.controller.previewCardsTarget.textContent, '10');
    assert.match(env.controller.previewTotalTarget.textContent, /50,00/);
    assert.equal(env.controller.submitTarget.disabled, false);
    for (const value of ['', '41', '1.5']) {
        env.quantity.value = value;
        env.updatePreview();
        assert.equal(env.controller.previewDetailsTarget.hidden, true);
        assert.equal(env.controller.previewTotalTarget.textContent, '');
        assert.equal(env.controller.submitTarget.disabled, true);
    }
});

test('the last step displays the remaining quota and still requires explicit confirmation', () => {
    const env = previewEnvironment(2, '2');
    env.updatePreview();
    assert.equal(env.controller.availabilityTarget.textContent, '38 chapelets');
    assert.equal(env.controller.submitTarget.disabled, true);
    env.controller.confirmationTarget.checked = true;
    env.updatePreview();
    assert.equal(env.controller.submitTarget.disabled, false);
});

test('zero quantities remove a product and unavailable types cannot join the cart', () => {
    const env = cartEnvironment(1, [
        {id: '1', name: 'SIM 5', denomination: '5', quantity: 2},
        {id: '2', name: 'SIM 10', denomination: '10', quantity: 0},
        {id: '3', name: 'SIM 15', denomination: '15', quantity: 1, disabled: true},
    ]);
    env.updatePreview();
    assert.equal(env.controller.previewTypeTarget.textContent, 'SIM 5');
    assert.equal(env.controller.previewQuantityTarget.textContent, '2');
    assert.equal(env.controller.submitTarget.disabled, false);
    env.controller.productTargets[0].querySelector('[data-order-quantity]').value = '0';
    env.updatePreview();
    assert.equal(env.controller.submitTarget.disabled, true);
    assert.equal(env.controller.previewDetailsTarget.hidden, true);
});

test('an empty catalogue selection never requests the confirmation screen', async () => {
    const env = environment('get');
    env.controller.hasProductTarget = true;
    env.controller.productTargets = [{dataset: {id: '1', name: 'SIM 5', denomination: '5', price: '2.47', remaining: '10'},
        querySelector: selector => selector === '[data-order-quantity]' ? {value: '0'} : null}];
    await env.controller.submit(env.event);
    assert.equal(env.navigations.length, 0);
    assert.equal(env.requests.length, 0);
});

test('the preview separates catalogue price, quota savings and net total for a mixed cart', () => {
    const env = cartEnvironment(1, [
        {id: '1', name: 'SIM 25', quantity: 2, baseUnitPriceCents: 300, unitPriceCents: 240, discountBasisPoints: 2000},
        {id: '2', name: 'SIM 35', quantity: 1, baseUnitPriceCents: 700, unitPriceCents: 560, discountBasisPoints: 2000},
    ]);
    env.updatePreview();
    assert.equal(env.controller.previewPricingTarget.hidden, false);
    assert.match(env.controller.previewBaseTotalTarget.textContent, /65,00/);
    assert.match(env.controller.previewDiscountTarget.textContent, /−13,00/);
    assert.match(env.controller.previewTotalTarget.textContent, /52,00/);
    assert.equal(env.controller.previewDiscountLabelTarget.textContent, 'Remise quota (−20 %)');
    assert.equal(env.controller.previewTotalLabelTarget.textContent, 'Total TTC après remise');
    env.controller.productTargets[0].querySelector('[data-order-quantity]').value = '1';
    env.updatePreview();
    assert.match(env.controller.previewBaseTotalTarget.textContent, /50,00/);
    assert.match(env.controller.previewDiscountTarget.textContent, /−10,00/);
    assert.match(env.controller.previewTotalTarget.textContent, /40,00/);
    for (const row of env.controller.productTargets) row.querySelector('[data-order-quantity]').value = '0';
    env.updatePreview();
    assert.equal(env.controller.previewPricingTarget.hidden, true);
    assert.equal(env.controller.previewBaseTotalTarget.textContent, '');
    assert.equal(env.controller.previewDiscountTarget.textContent, '');
});

test('free catalogue prices can advance and confirm without a positive total', () => {
    for (const step of [1, 2]) {
        const env = cartEnvironment(step, [{id: '1', name: 'Carte gratuite', quantity: 2, baseUnitPriceCents: 0, unitPriceCents: 0}]);
        env.controller.confirmationTarget.checked = true;
        env.updatePreview();
        assert.equal(env.controller.submitTarget.disabled, false);
        assert.match(env.controller.previewTotalTarget.textContent, /0,00/);
        assert.equal(env.controller.previewCardsTarget.textContent, '10');
    }
});

test('displayed savings use the rounded net unit price, including a full discount', () => {
    const env = cartEnvironment(2, [{id: '1', name: 'SIM', quantity: 3, baseUnitPriceCents: 247, unitPriceCents: 198, discountBasisPoints: 2000}]);
    env.updatePreview();
    assert.match(env.controller.previewBaseTotalTarget.textContent, /37,05/);
    assert.match(env.controller.previewDiscountTarget.textContent, /−7,35/);
    assert.match(env.controller.previewTotalTarget.textContent, /29,70/);
    env.controller.productTargets[0].dataset.unitPriceCents = '0';
    env.controller.productTargets[0].dataset.discountBasisPoints = '10000';
    env.updatePreview();
    assert.match(env.controller.previewDiscountTarget.textContent, /−37,05/);
    assert.match(env.controller.previewTotalTarget.textContent, /0,00/);
    assert.equal(env.controller.previewPricingTarget.hidden, false);
});

test('an undiscounted or invalid cart never displays a misleading savings block', () => {
    const env = cartEnvironment(1, [{id: '1', name: 'SIM', quantity: 1}]);
    env.updatePreview();
    assert.equal(env.controller.previewPricingTarget.hidden, true);
    assert.equal(env.controller.previewTotalLabelTarget.textContent, 'Total TTC');
    env.controller.productTargets[0].dataset.discountBasisPoints = '2000';
    env.controller.productTargets[0].querySelector('[data-order-quantity]').value = '11';
    env.updatePreview();
    assert.equal(env.controller.previewPricingTarget.hidden, true);
    assert.equal(env.controller.previewTotalTarget.textContent, '');
});
