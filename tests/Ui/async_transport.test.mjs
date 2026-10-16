import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fetchHtml, parseJson } from '../../assets/lib/async_ui.js';

function environment(response) {
    const originals = { window: globalThis.window, DOMParser: globalThis.DOMParser, fetch: globalThis.fetch };
    globalThis.window = { location: { href: 'https://symboost.test/zone/', origin: 'https://symboost.test' } };
    globalThis.DOMParser = class {
        parseFromString(html) { return { html, getElementById: (id) => id === 'main-content' && html.includes('id="main-content"') ? {} : null }; }
    };
    const requests = [];
    globalThis.fetch = async (...args) => { requests.push(args); return typeof response === 'function' ? response(...args) : response; };
    return { requests, restore() { Object.assign(globalThis, originals); } };
}

function htmlResponse(status = 200, url = 'https://symboost.test/zone/new') {
    const response = new Response('<main id="main-content">Formulaire Symfony</main>', { status, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
    Object.defineProperty(response, 'url', { value: url });
    return response;
}

test('HTML enhancement preserves cookies and form body without selecting legacy JSON endpoints', async () => {
    const env = environment(htmlResponse());
    try {
        const body = new FormData();
        body.append('_token', 'csrf-test');
        await fetchHtml('/zone/new', { method: 'POST', body });
        assert.equal(env.requests.length, 1);
        const options = env.requests[0][1];
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.cache, 'no-store');
        assert.equal(options.body.get('_token'), 'csrf-test');
        assert.equal(options.headers['X-Requested-With'], undefined);
        assert.equal(options.headers['X-SB-Async'], '1');
    } finally { env.restore(); }
});

test('422 validation responses remain available for inline field errors', async () => {
    const env = environment(htmlResponse(422));
    try {
        const result = await fetchHtml('/zone/new');
        assert.equal(result.response.status, 422);
        assert.match(result.page.html, /Formulaire Symfony/);
    } finally { env.restore(); }
});

test('a forbidden response cannot be presented as a successful save', async () => {
    const env = environment(htmlResponse(403));
    try { await assert.rejects(fetchHtml('/zone/new'), (error) => error.status === 403); }
    finally { env.restore(); }
});

test('unexpected JSON and incomplete HTML leave the existing screen intact', async () => {
    const env = environment(new Response('{"success":true}', { headers: { 'Content-Type': 'application/json' } }));
    try { await assert.rejects(fetchHtml('/zone/new'), /écran attendu/); }
    finally { env.restore(); }
    const incomplete = environment(new Response('<p>Erreur proxy</p>', { headers: { 'Content-Type': 'text/html' } }));
    try { await assert.rejects(fetchHtml('/zone/new'), /incomplet/); }
    finally { incomplete.restore(); }
});

test('cross-origin redirect responses are rejected', async () => {
    const env = environment(htmlResponse(200, 'https://other.test/login'));
    try { await assert.rejects(fetchHtml('/zone/new'), /destination/); }
    finally { env.restore(); }
});

test('an uncertain mutation is sent once and never retried automatically', async () => {
    const env = environment(() => { throw new TypeError('Network interrupted'); });
    try {
        await assert.rejects(fetchHtml('/zone/new', { method: 'POST', body: new FormData() }), /Network interrupted/);
        assert.equal(env.requests.length, 1);
    } finally { env.restore(); }
});

test('JSON actions reject a successful HTTP response redirected to the login screen', async () => {
    const response = new Response('<form>Connexion</form>', { headers: { 'Content-Type': 'text/html' } });
    Object.defineProperty(response, 'redirected', { value: true });
    await assert.rejects(parseJson(response), /session a expiré/);
});

test('JSON actions reject unexpected response types and preserve server error payloads', async () => {
    await assert.rejects(parseJson(new Response('Proxy error', { headers: { 'Content-Type': 'text/plain' } })), /confirmer la demande/);
    const payload = await parseJson(new Response('{"success":false,"message":"Jeton expiré"}', { status: 403, headers: { 'Content-Type': 'application/json' } }));
    assert.equal(payload.success, false);
    assert.equal(payload.message, 'Jeton expiré');
});
