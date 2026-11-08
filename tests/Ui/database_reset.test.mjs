import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import {test} from 'node:test';

function environment(enabled) {
    let requests = 0, openings = 0;
    const source = readFileSync(new URL('../../assets/controllers/database_reset_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.DatabaseReset = class');
    const context = vm.createContext({Controller: class {}, fetch: () => {++requests; throw new Error('Unexpected request');}});
    vm.runInContext(source, context);
    const controller = new context.DatabaseReset();
    controller.enabledValue = enabled;
    controller.confirmationTarget = {value: ''};
    controller.confirmButtonTarget = {classList: {toggle() {}}, setAttribute() {}};
    controller.statusTarget = {};
    controller.stepTargets = [];
    controller.modalElement = {show: () => {++openings;}};
    return {controller, requests: () => requests, openings: () => openings};
}

test('opening maintenance details never sends a reset request', () => {
    const env = environment(true);
    env.controller.open();
    assert.equal(env.openings(), 1);
    assert.equal(env.requests(), 0);
    assert.equal(env.controller.confirmButtonTarget.disabled, true);
});

test('a disabled production reset remains locked even if the confirmation button is manipulated', async () => {
    const env = environment(false);
    env.controller.confirmationTarget.value = 'VIDER';
    env.controller.updateConfirmationState();
    assert.equal(env.controller.confirmButtonTarget.disabled, true);
    env.controller.confirmButtonTarget.disabled = false;
    await env.controller.submit({preventDefault() {}});
    assert.equal(env.requests(), 0);
    env.controller.resetPresentation();
    assert.equal(env.controller.confirmationTarget.disabled, true);
});

test('an enabled reset still needs the exact confirmation word and locks during submission', () => {
    const env = environment(true);
    for (const value of ['', 'RESET', 'VIDE']) {
        env.controller.confirmationTarget.value = value;
        env.controller.updateConfirmationState();
        assert.equal(env.controller.confirmButtonTarget.disabled, true);
    }
    env.controller.confirmationTarget.value = 'vider';
    env.controller.updateConfirmationState();
    assert.equal(env.controller.confirmButtonTarget.disabled, false);
    env.controller.setBusy(true);
    assert.equal(env.controller.confirmButtonTarget.disabled, true);
});

test('campaign updates and history deletions have accurate result counts', () => {
    const env = environment(true);
    const message = {};
    const step = {dataset: {databaseResetStepKey: 'gift_campaigns'}, classList: {add() {}}, querySelector: () => message};
    env.controller.stepTargets = [step];
    env.controller.markStep({key: 'gift_campaigns', updated: 2});
    assert.equal(message.textContent, '2 éléments traités');
    step.dataset.databaseResetStepKey = 'gift_history';
    env.controller.markStep({key: 'gift_history', deleted: 1});
    assert.equal(message.textContent, '1 supprimé');
});
