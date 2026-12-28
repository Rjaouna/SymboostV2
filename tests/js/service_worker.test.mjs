import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

test('only public static files are intercepted', () => {
    const handlers = {};
    const self = { location: { origin: 'https://example.test' }, addEventListener: (name, fn) => { handlers[name] = fn; } };
    const caches = { match: async () => undefined };
    vm.runInNewContext(readFileSync(new URL('../../public/service-worker.js', import.meta.url), 'utf8'), { self, URL, caches, fetch: async () => ({}) });
    const intercepted = (url, method = 'GET', mode = 'cors') => {
        let result = false;
        handlers.fetch({ request: { url, method, mode }, respondWith() { result = true; } });
        return result;
    };
    assert.equal(intercepted('https://example.test/_health'), false);
    assert.equal(intercepted('https://example.test/api/users/count/no-code-client'), false);
    assert.equal(intercepted('https://example.test/manifest.json'), true);
    assert.equal(intercepted('https://example.test/manifest.json?x=1'), false);
    assert.equal(intercepted('https://other.test/manifest.json'), false);
    assert.equal(intercepted('https://example.test/manifest.json', 'POST'), false);
});
