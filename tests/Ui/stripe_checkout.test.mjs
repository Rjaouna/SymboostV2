import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import {test} from 'node:test';

function environment(payload = {status: 'pending', clientSecret: 'cs_test_offline_secret_offline', publishableKey: 'pk_test_offline'}) {
    const requests = [], redirects = [], mounted = [], initializations = [];
    let destroyed = 0;
    const checkout = {mount: target => mounted.push(target), destroy: () => destroyed++};
    const sdk = {createEmbeddedCheckoutPage: async options => {initializations.push(options); return checkout;}};
    const window = {location: {href: 'https://symboost.test/paiement/offline', origin: 'https://symboost.test', replace: value => redirects.push(value)}, Stripe: () => sdk};
    const context = vm.createContext({Controller: class {}, URL, URLSearchParams, AbortController, window,
        getComputedStyle: () => ({getPropertyValue: () => ''}),
        document: {addEventListener() {}, removeEventListener() {}},
        fetch: async (url, options) => {requests.push({url, options}); return {ok: true, json: async () => payload};},
    });
    const source = readFileSync(new URL('../../assets/controllers/stripe_checkout_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.Checkout = class');
    const themeSource = readFileSync(new URL('../../assets/lib/chart_theme.js', import.meta.url), 'utf8').replace(/^export /gm, '');
    vm.runInContext(themeSource, context);
    vm.runInContext(source, context);
    const controller = new context.Checkout();
    controller.connected = true;
    controller.element = {setAttribute() {}, removeAttribute() {}};
    controller.mountTarget = {hidden: true, replaceChildren() {}};
    controller.loadingTarget = {}; controller.messageTarget = {}; controller.errorTarget = {}; controller.retryTarget = {};
    controller.hasPayTarget = true; controller.payTarget = {hidden: true, disabled: true};
    controller.payLabelTarget = {textContent: 'Payer 10,00 €'}; controller.paymentErrorTarget = {hidden: true};
    controller.sessionUrlValue = '/paiement/offline/session'; controller.returnUrlValue = '/paiement/offline'; controller.tokenValue = 'csrf-offline';
    return {controller, requests, redirects, mounted, initializations, sdk, checkout, context, get destroyed() {return destroyed;}};
}

test('the form mounts once with the owned session and CSRF, without leaving the site', async () => {
    const env = environment();
    await Promise.all([env.controller.start(), env.controller.start()]);
    assert.equal(env.requests.length, 1);
    assert.equal(env.requests[0].options.method, 'POST');
    assert.equal(env.requests[0].options.body.get('_token'), 'csrf-offline');
    assert.equal(env.requests[0].options.cache, 'no-store');
    assert.equal(await env.initializations[0].fetchClientSecret(), 'cs_test_offline_secret_offline');
    assert.equal(env.mounted.length, 1);
    assert.equal(env.controller.loadingTarget.hidden, true);
    assert.deepEqual(env.redirects, []);
});

test('completion destroys the frame and returns only to the server verification page', async () => {
    const env = environment();
    await env.controller.start();
    env.initializations[0].onComplete();
    assert.equal(env.destroyed, 1);
    assert.deepEqual(env.redirects, ['https://symboost.test/paiement/offline']);
    assert.match(env.controller.messageTarget.textContent, /Vérification/);
});

test('asynchronous confirmation holds the page without remounting or claiming payment', async () => {
    const env = environment({status: 'processing'});
    await env.controller.start();
    assert.equal(env.mounted.length, 0);
    assert.deepEqual(env.redirects, []);
    assert.match(env.controller.messageTarget.textContent, /en cours de confirmation/);
});

test('disconnect during initialization destroys the late instance and never mounts it', async () => {
    const env = environment();
    let finish;
    env.sdk.createEmbeddedCheckoutPage = () => new Promise(resolve => {finish = resolve;});
    const pending = env.controller.start();
    await new Promise(setImmediate);
    env.controller.disconnect();
    finish(env.checkout);
    await pending;
    assert.equal(env.mounted.length, 0);
    assert.equal(env.destroyed, 1);
    assert.equal(env.requests[0].options.signal.aborted, true);
});

test('an initialization error leaves a retry action without automatically creating a new payment', async () => {
    const env = environment();
    env.sdk.createEmbeddedCheckoutPage = async () => {throw new Error('SDK unavailable');};
    await env.controller.start();
    assert.equal(env.controller.errorTarget.hidden, false);
    assert.equal(env.controller.retryTarget.hidden, false);
    assert.equal(env.requests.length, 1);
    env.sdk.createEmbeddedCheckoutPage = async () => env.checkout;
    await env.controller.start();
    assert.equal(env.mounted.length, 1);
    assert.equal(env.requests.length, 2);
});

test('an external session endpoint is rejected before credentials or CSRF can be transmitted', async () => {
    const env = environment();
    env.controller.sessionUrlValue = 'https://attacker.test/session';
    await env.controller.start();
    assert.equal(env.requests.length, 0);
    assert.equal(env.controller.errorTarget.hidden, false);
    assert.deepEqual(env.redirects, []);
});

test('an already paid session returns to the server without reopening its form', async () => {
    const env = environment({status: 'paid'});
    await env.controller.start();
    assert.equal(env.mounted.length, 0);
    assert.deepEqual(env.redirects, ['https://symboost.test/paiement/offline']);
});

function elementsEnvironment(overrides = {}) {
    const env = environment({status: 'pending', integration: 'elements', clientSecret: 'cs_test_offline_secret_offline',
        publishableKey: 'pk_test_offline', amountCents: 1000, currency: 'eur', customerEmail: 'revendeur@example.test'});
    const handlers = {}, confirmations = [], settings = [];
    let update;
    let session = {currency: 'eur', minorUnitsAmountDivisor: 100, total: {total: {minorUnitsAmount: 1000, amount: '10,00 €'}},
        canConfirm: false, status: {type: 'open'}, ...overrides};
    const actions = {getSession: () => session, confirm: async options => {
        if (Object.hasOwn(options, 'email')) throw new Error('You cannot update the email because customer_email is already set on the Checkout Session.');
        if (Object.hasOwn(options, 'returnUrl')) throw new Error('You cannot provide returnUrl to confirm() when return_url was already provided when creating the Checkout Session.');
        confirmations.push(options); return {type: 'success'};
    }};
    const element = {on: (event, handler) => {handlers[event] = handler;}, mount: target => {env.checkout.mount(target); handlers.ready();}, destroy: () => env.checkout.destroy()};
    const sdk = {loadActions: async () => ({type: 'success', actions}), on: (event, handler) => {update = handler;},
        createPaymentElement: options => {settings.push(options); return element;}};
    env.sdk.initCheckoutElementsSdk = options => {
        if (options.defaultValues && Object.hasOwn(options.defaultValues, 'email')) throw new Error('You cannot update the email because customer_email is already set on the Checkout Session.');
        settings.push(options); return sdk;
    };
    return {...env, get destroyed() {return env.destroyed;}, actions, settings, confirmations,
        change: changes => {session = {...session, ...changes}; update(session);}};
}

test('the compact form mounts card fields only and keeps email and order summary outside the iframe', async () => {
    const env = elementsEnvironment();
    await env.controller.start();
    assert.equal(env.initializations.length, 0);
    assert.equal(env.controller.errorTarget.hidden, true);
    assert.equal(env.settings[0].defaultValues, undefined);
    assert.equal(env.settings[1].fields.billingDetails.email, 'never');
    assert.deepEqual({...env.settings[1].wallets}, {applePay: 'never', googlePay: 'never', link: 'never'});
    assert.equal(env.controller.payTarget.hidden, false);
    assert.equal(env.controller.payTarget.disabled, true);
    assert.equal(env.controller.payLabelTarget.textContent, 'Payer 10,00 €');
    env.change({canConfirm: true});
    assert.equal(env.controller.payTarget.disabled, false);
});

test('one click confirms once without overriding the server email or callback, then verifies on the server', async () => {
    const env = elementsEnvironment({canConfirm: true});
    await env.controller.start();
    const event = {preventDefault() {}};
    await Promise.all([env.controller.pay(event), env.controller.pay(event)]);
    assert.equal(env.confirmations.length, 1);
    assert.equal(Object.hasOwn(env.confirmations[0], 'email'), false);
    assert.equal(Object.hasOwn(env.confirmations[0], 'returnUrl'), false);
    assert.equal(env.confirmations[0].redirect, 'if_required');
    assert.deepEqual(env.redirects, ['https://symboost.test/paiement/offline']);
    assert.equal(env.destroyed, 1);
});

test('a refused card retains the form and displays the Stripe message without submitting again', async () => {
    const env = elementsEnvironment({canConfirm: true});
    env.actions.confirm = async () => ({type: 'error', error: {message: 'Votre carte a été refusée.'}});
    await env.controller.start();
    await env.controller.pay({preventDefault() {}});
    assert.equal(env.controller.paymentErrorTarget.hidden, false);
    assert.equal(env.controller.paymentErrorTarget.textContent, 'Votre carte a été refusée.');
    assert.equal(env.controller.payTarget.disabled, false);
    assert.equal(env.destroyed, 0);
    assert.equal(env.requests.length, 1);
    assert.deepEqual(env.redirects, []);
});

test('an uncertain confirmation requires server verification and is never retried automatically', async () => {
    const env = elementsEnvironment({canConfirm: true});
    let calls = 0;
    env.actions.confirm = async () => {calls++; throw new Error('Network interrupted');};
    await env.controller.start();
    await env.controller.pay({preventDefault() {}});
    await env.controller.pay({preventDefault() {}});
    assert.equal(calls, 1);
    assert.equal(env.controller.payTarget.disabled, true);
    assert.match(env.controller.paymentErrorTarget.textContent, /Vérifier le paiement/);
    assert.deepEqual(env.redirects, []);
});

test('a Stripe total or currency that differs from the server quote cannot be confirmed', async () => {
    for (const value of [{total: {total: {minorUnitsAmount: 1001, amount: '10,01 €'}}}, {currency: 'usd'}, {minorUnitsAmountDivisor: 1}]) {
        const env = elementsEnvironment({canConfirm: true, ...value});
        await env.controller.start();
        await env.controller.pay({preventDefault() {}});
        assert.equal(env.confirmations.length, 0);
        assert.equal(env.controller.payTarget.disabled, true);
        assert.match(env.controller.paymentErrorTarget.textContent, /montant/);
    }
});

test('disconnect destroys card fields and late session events cannot affect the next page', async () => {
    const env = elementsEnvironment({canConfirm: true});
    await env.controller.start();
    env.controller.disconnect();
    env.change({status: {type: 'complete'}});
    assert.equal(env.destroyed, 1);
    assert.equal(env.controller.payTarget.disabled, true);
    assert.deepEqual(env.redirects, []);
});
