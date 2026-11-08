import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {webcrypto} from 'node:crypto';
import vm from 'node:vm';
import {test} from 'node:test';

function environment({clipboardFails = false} = {}) {
    const copied = [], changes = [];
    const source = readFileSync(new URL('../../assets/controllers/password_tools_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export function', 'function').replace('export default class', 'globalThis.PasswordTools = class');
    const context = vm.createContext({Controller: class {}, Uint32Array, Event,
        window: {crypto: webcrypto}, navigator: {clipboard: {writeText: async value => {if (clipboardFails) throw new Error('Denied'); copied.push(value);}}}});
    vm.runInContext(source, context);
    const controller = new context.PasswordTools();
    for (const field of ['password', 'confirmation']) controller[`${field}Target`] = {value: '', type: 'password', dispatchEvent: event => changes.push(event.type)};
    controller.element = {getAttribute: () => null};
    controller.copyTarget = {};
    controller.statusTarget = {};
    controller.visibilityIconTarget = {};
    const attributes = {};
    controller.toggleTarget = {setAttribute: (name, value) => {attributes[name] = value;}};
    return {context, controller, copied, changes, attributes};
}

test('generated passwords use cryptographic randomness, cover all character groups and fill both fields without submitting', () => {
    const {controller, changes} = environment();
    const samples = new Set();
    for (let index = 0; index < 100; ++index) {
        controller.generate();
        const value = controller.passwordTarget.value;
        assert.equal(value.length, 24);
        assert.match(value, /[A-Z]/);
        assert.match(value, /[a-z]/);
        assert.match(value, /[2-9]/);
        assert.match(value, /[!@#$%&*+\-=?]/);
        assert.equal(controller.confirmationTarget.value, value);
        assert.equal(controller.copyTarget.disabled, false);
        samples.add(value);
    }
    assert.equal(samples.size, 100);
    assert.equal(changes.length, 200);
    assert.ok(changes.every(type => type === 'input'));
});

test('copying is explicit, copies the current field and reports clipboard failure honestly', async () => {
    const env = environment();
    env.controller.generate();
    assert.equal(env.copied.length, 0);
    await env.controller.copy();
    assert.deepEqual(env.copied, [env.controller.passwordTarget.value]);
    assert.equal(env.controller.statusTarget.textContent, 'Mot de passe copié.');
    const denied = environment({clipboardFails: true});
    denied.controller.generate();
    await denied.controller.copy();
    assert.match(denied.controller.statusTarget.textContent, /Copie non autorisée/);
});

test('empty fields disable copying and reveal controls mask both password fields again', () => {
    const {controller, attributes} = environment();
    controller.connect();
    assert.equal(controller.copyTarget.disabled, true);
    controller.toggle();
    assert.equal(controller.passwordTarget.type, 'text');
    assert.equal(controller.confirmationTarget.type, 'text');
    assert.equal(attributes['aria-pressed'], 'true');
    controller.toggle();
    assert.equal(controller.passwordTarget.type, 'password');
    assert.equal(controller.confirmationTarget.type, 'password');
    assert.equal(attributes['aria-pressed'], 'false');
});

test('generation never replaces a password during submission and fails safely without Web Crypto', () => {
    const {controller, context} = environment();
    controller.passwordTarget.value = 'unchanged';
    controller.element.getAttribute = () => 'true';
    controller.generate();
    assert.equal(controller.passwordTarget.value, 'unchanged');
    controller.element.getAttribute = () => null;
    context.window.crypto = undefined;
    controller.generate();
    assert.equal(controller.passwordTarget.value, 'unchanged');
    assert.match(controller.statusTarget.textContent, /génération est indisponible/);
});
