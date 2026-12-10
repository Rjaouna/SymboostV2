import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function environment({ dialog = true, failure = false } = {}) {
    const appended = [], configurations = [], bursts = [];
    let removed = 0, reset = 0, finish;
    const host = { append: (canvas) => appended.push({ host: 'dialog', canvas }) };
    const canvas = { style: {}, setAttribute() {}, remove() { removed++; } };
    const renderer = (options) => { bursts.push(options); return new Promise((resolve) => { finish = resolve; }); };
    renderer.reset = () => { reset++; };
    const source = readFileSync(new URL('../../assets/lib/gift_celebration.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export function celebrateGift', 'function celebrateGift');
    const context = vm.createContext({ Promise, document: { createElement: () => canvas, body: { append: (canvas) => appended.push({ host: 'body', canvas }) } },
        confetti: { create: (canvas, options) => { configurations.push(options); if (failure) throw new Error('Canvas unavailable'); return renderer; } } });
    vm.runInContext(source, context);
    return { celebrate: () => context.celebrateGift({ closest: () => dialog ? host : null }), appended, configurations, bursts,
        finish: () => finish(), counts: () => ({ removed, reset }) };
}

test('gift confetti belongs to the active dialog top layer and respects reduced motion', async () => {
    const env = environment();
    const dispose = env.celebrate();
    assert.equal(env.appended[0].host, 'dialog');
    assert.equal(env.bursts[0].disableForReducedMotion, true);
    assert.equal(env.bursts[0].particleCount, 65);
    assert.equal(env.configurations[0].useWorker, false);
    dispose();
    env.finish();
    await Promise.resolve();
    assert.deepEqual(env.counts(), { removed: 1, reset: 1 });
});

test('direct pages use the body and discard their canvas after the celebration', async () => {
    const env = environment({ dialog: false });
    env.celebrate();
    assert.equal(env.appended[0].host, 'body');
    env.finish();
    await Promise.resolve();
    assert.deepEqual(env.counts(), { removed: 1, reset: 1 });
});

test('a visual rendering failure cannot turn a recorded gift into a failed sale', () => {
    const env = environment({ failure: true });
    assert.doesNotThrow(() => env.celebrate());
    assert.deepEqual(env.counts(), { removed: 1, reset: 0 });
});
