import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function environment(method = 'post', reply = 'success') {
    const requests = [], navigations = [];
    const form = { method, action: 'https://symboost.test/user/commande/new',
        values: { simType: '1', quantity: '2', step: '3', _draft: 'same-draft', ...(method === 'post' ? { _wizard: '1', _token: 'csrf-token', confirmed: '1' } : {}) },
        reportValidity: () => true };
    const source = readFileSync(new URL('../../assets/controllers/order_form_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.OrderController = class');
    const context = vm.createContext({ Controller: class {}, URL, URLSearchParams,
        window: { location: { href: 'https://symboost.test/', origin: 'https://symboost.test' } },
        FormData: class { constructor(form) { this.values = form.values; } get(key) { return this.values[key]; } *[Symbol.iterator]() { yield* Object.entries(this.values); } },
        fetch: async (url, options) => { requests.push({ url, options }); if (reply === 'network') throw new TypeError('Connection interrupted'); return { ok: reply === 'success', payload: { success: reply === 'success', message: 'Quota modifié.' } }; },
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
    assert.equal(url.searchParams.get('simType'), '1');
    assert.equal(url.searchParams.get('quantity'), '2');
    assert.equal(url.searchParams.get('_draft'), 'same-draft');
    assert.equal(url.searchParams.has('_token'), false);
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
    assert.equal(env.form.values.quantity, '2');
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
    for (const name of ['PreviewQuantity', 'PreviewCards', 'PreviewTotal', 'PreviewDetails', 'PreviewEmpty']) {
        env.controller[`has${name}Target`] = step > 1;
        const property = `${name[0].toLowerCase()}${name.slice(1)}Target`;
        if (step > 1) env.controller[property] = {};
        else Object.defineProperty(env.controller, property, {get() { throw new Error('A later-step target was requested'); }});
    }
    env.updatePreview = () => Object.getPrototypeOf(env.controller).update.call(env.controller);
    env.quantity = quantityInput;
    return env;
}

test('the first step updates selection and availability without later-step fields, even after going back', () => {
    const env = previewEnvironment(1, '2');
    env.updatePreview();
    assert.equal(env.controller.previewTypeTarget.textContent, 'Carte SIM 5');
    assert.equal(env.controller.availabilityTarget.textContent, '40 chapelets');
    assert.equal(env.controller.submitTarget.disabled, false);
});

test('the quantity estimate appears for valid input and hides again when the quantity is cleared or invalid', () => {
    const env = previewEnvironment(2);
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
    const env = previewEnvironment(3, '2');
    env.updatePreview();
    assert.equal(env.controller.availabilityTarget.textContent, '38 chapelets');
    assert.equal(env.controller.submitTarget.disabled, true);
    env.controller.confirmationTarget.checked = true;
    env.updatePreview();
    assert.equal(env.controller.submitTarget.disabled, false);
});
