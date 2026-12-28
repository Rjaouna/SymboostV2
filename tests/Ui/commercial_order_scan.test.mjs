import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function environment(payload) {
    const calls = [], timers = [], navigation = [];
    const source = readFileSync(new URL('../../assets/controllers/commercial_order_scan_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.Scan = class');
    const workspace = { dialog: { open: true }, content: { contains: () => true }, open: async (...args) => navigation.push(args) };
    const context = vm.createContext({ Controller: class {}, window: { __symBoostAsyncWorkspace: workspace },
        FormData: class {}, TypeError, setTimeout: (fn) => { timers.push(fn); return timers.length; }, clearTimeout() {},
        fetch: async (...args) => { calls.push(args); return { headers: { get: () => 'application/json' }, ok: true, json: async () => payload }; },
        document: { createElement: () => ({}) }, celebrateGift: () => () => {}, mutation() {},
    });
    vm.runInContext(source, context);
    const scan = new context.Scan();
    for (const name of ['code', 'submit', 'status', 'lines', 'done', 'form']) scan[name + 'Target'] = {
        hidden: false, value: 'code', replaceChildren() {}, removeAttribute() {}, before() {}, focus() {},
    };
    scan.element = {}; scan.listUrlValue = '/commercial/pointage'; scan.connect();
    return { scan, workspace, calls, timers, navigation };
}

test('only a confirmed complete scan celebrates and returns to the list', async () => {
    const env = environment({ complete: true, lines: [{ name: 'SIM', validated: 5, quantity: 5 }] });
    await env.scan.scan({ preventDefault() {}, currentTarget: { action: '/scan' } });
    assert.equal(env.scan.formTarget.hidden, true);
    assert.equal(env.workspace.panelBusy, false);
    assert.equal(env.timers.length, 1);
    env.timers[0]();
    await Promise.resolve();
    assert.equal(env.navigation[0][0], '/commercial/pointage');
    assert.equal(env.navigation[0][2].replace, true);
    assert.equal(env.calls.length, 1);
});

test('partial and malformed responses stay on the scan screen', async () => {
    for (const payload of [{ complete: false, lines: [] }, { complete: true }]) {
        const env = environment(payload);
        await env.scan.scan({ preventDefault() {}, currentTarget: { action: '/scan' } });
        assert.equal(env.scan.formTarget.hidden, false);
        assert.equal(env.timers.length, 0);
        assert.equal(env.navigation.length, 0);
    }
});
