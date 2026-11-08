import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import {test} from 'node:test';

function environment(enabled, respond = () => { throw new Error('Unexpected request'); }) {
    let requests = 0, openings = 0, closings = 0, focuses = 0;
    const bodies = [];
    const source = readFileSync(new URL('../../assets/controllers/database_reset_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.DatabaseReset = class');
    const context = vm.createContext({
        Controller: class {},
        FormData: class { constructor(form) { this.confirmation = form?.confirmation.disabled ? null : form?.confirmation.value; } },
        fetch: (url, options) => { ++requests; bodies.push(options.body); return respond(); },
        parseJson: response => response.json(),
    });
    vm.runInContext(source, context);
    const controller = new context.DatabaseReset();
    controller.enabledValue = enabled;
    controller.confirmationTarget = {value: ''};
    controller.confirmButtonTarget = {classList: {toggle() {}}, setAttribute() {}};
    controller.statusTarget = {scrollIntoView() {}};
    controller.stepTargets = [];
    controller.closeButtonTargets = [{focus() { ++focuses; }}];
    controller.buttonLabelTarget = {};
    controller.bodyTarget = {scrollTop: 100};
    controller.cancelLabelTarget = {};
    controller.footerLabelTarget = {};
    controller.element = {querySelectorAll: () => []};
    controller.dialogTarget = {
        open: false,
        showModal() { this.open = true; ++openings; },
        close() { this.open = false; ++closings; controller.restoreFocus(); },
    };
    controller.connect();
    return {controller, bodies, requests: () => requests, openings: () => openings, closings: () => closings, focuses: () => focuses};
}

test('opening maintenance details never sends a reset request', () => {
    const env = environment(true);
    env.controller.open();
    assert.equal(env.openings(), 1);
    assert.equal(env.requests(), 0);
    assert.equal(env.controller.confirmButtonTarget.disabled, true);
    assert.equal(env.focuses(), 1);
    assert.equal(env.controller.statusTarget.hidden, true);
    assert.equal(env.controller.bodyTarget.scrollTop, 0);
});

test('closing returns focus to the opener, while cache cleanup never steals focus', () => {
    const env = environment(true);
    let restored = 0;
    const trigger = {isConnected: true, focus() { ++restored; }};
    env.controller.open({currentTarget: trigger});
    env.controller.close();
    assert.equal(restored, 1);
    env.controller.open({currentTarget: trigger});
    env.controller.beforeCache();
    assert.equal(env.controller.dialog.open, false);
    assert.equal(restored, 1);
    env.controller.open({currentTarget: trigger});
    env.controller.disconnect();
    assert.equal(env.controller.dialog.open, false);
    assert.equal(restored, 1);
});

test('Escape only closes the maintenance dialog and cannot dismiss a running request', () => {
    const env = environment(true);
    let prevented = 0, stopped = 0;
    const event = {preventDefault() { ++prevented; }, stopPropagation() { ++stopped; }};
    env.controller.open();
    env.controller.setBusy(true);
    env.controller.cancel(event);
    env.controller.close();
    assert.equal(env.controller.dialog.open, true);
    assert.equal(env.controller.closeButtonTargets[0].disabled, true);
    env.controller.setBusy(false);
    env.controller.cancel(event);
    assert.equal(env.controller.dialog.open, false);
    assert.equal(env.closings(), 1);
    assert.equal(prevented, 2);
    assert.equal(stopped, 2);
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

test('confirmation is sent once, captured before locking, and a successful reset cannot be resubmitted', async () => {
    let finish;
    const env = environment(true, () => new Promise(resolve => { finish = resolve; }));
    env.controller.open();
    env.controller.confirmationTarget.value = 'VIDER';
    const event = {preventDefault() {}, currentTarget: {confirmation: env.controller.confirmationTarget}};
    const pending = env.controller.submit(event);
    assert.equal(env.bodies[0].confirmation, 'VIDER');
    assert.equal(env.controller.confirmationTarget.disabled, true);
    await env.controller.submit(event);
    assert.equal(env.requests(), 1);
    finish({ok: true, json: async () => ({success: true, message: 'Données supprimées.', steps: []})});
    await pending;
    assert.equal(env.controller.statusTarget.textContent, 'Données supprimées.');
    assert.equal(env.controller.buttonLabelTarget.textContent, 'Données supprimées');
    assert.equal(env.controller.cancelLabelTarget.textContent, 'Fermer');
    assert.equal(env.controller.confirmButtonTarget.disabled, true);
    assert.equal(env.controller.closeButtonTargets[0].disabled, false);
    await env.controller.submit(event);
    assert.equal(env.requests(), 1);
});

test('a server rejection is displayed next to confirmation and unlocks dismissal', async () => {
    const env = environment(true, async () => ({ok: false, json: async () => ({success: false, message: 'Aucune donnée supprimée.'})}));
    env.controller.open();
    env.controller.confirmationTarget.value = 'VIDER';
    await env.controller.submit({preventDefault() {}, currentTarget: {confirmation: env.controller.confirmationTarget}});
    assert.equal(env.controller.statusTarget.textContent, 'Aucune donnée supprimée.');
    assert.equal(env.controller.statusTarget.hidden, false);
    assert.equal(env.controller.statusTarget.className, 'sb-reset-status is-error');
    assert.equal(env.controller.closeButtonTargets[0].disabled, false);
    assert.equal(env.controller.confirmationTarget.disabled, false);
});

test('campaign deletions and invoice unlinking have accurate result counts', () => {
    const env = environment(true);
    const message = {};
    const step = {dataset: {databaseResetStepKey: 'gift_campaigns'}, classList: {add() {}}, querySelector: () => message};
    env.controller.stepTargets = [step];
    env.controller.markStep({key: 'gift_campaigns', deleted: 2});
    assert.equal(message.textContent, '2 supprimés');
    step.dataset.databaseResetStepKey = 'invoice_links';
    env.controller.markStep({key: 'invoice_links', updated: 1});
    assert.equal(message.textContent, '1 élément traité');
});
