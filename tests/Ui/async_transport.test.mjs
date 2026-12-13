import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fetchHtml, parseJson } from '../../assets/lib/async_ui.js';
import { AppRequestError, errorPresentation, safeFetch, userErrorMessage } from '../../assets/lib/error_state.js';

function environment(response) {
    const originals = { window: globalThis.window, DOMParser: globalThis.DOMParser, fetch: globalThis.fetch };
    globalThis.window = {
        location: { href: 'https://symboost.test/zone/', origin: 'https://symboost.test' },
        setTimeout: globalThis.setTimeout.bind(globalThis),
        clearTimeout: globalThis.clearTimeout.bind(globalThis),
        dispatchEvent: () => true,
    };
    globalThis.DOMParser = class {
        parseFromString(html) { return { html, getElementById: (id) => id === 'main-content' && html.includes('id="main-content"') ? {} : null }; }
    };
    const requests = [];
    globalThis.fetch = async (...args) => { requests.push(args); return typeof response === 'function' ? response(...args) : response; };
    globalThis.window.fetch = globalThis.fetch;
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
    try { await assert.rejects(fetchHtml('/zone/new'), /indisponible/); }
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
        await assert.rejects(fetchHtml('/zone/new', { method: 'POST', body: new FormData() }), /Vérifiez son statut avant de la répéter/);
        assert.equal(env.requests.length, 1);
    } finally { env.restore(); }
});

test('JSON actions reject a successful HTTP response redirected to the login screen', async () => {
    const response = new Response('<form>Connexion</form>', { headers: { 'Content-Type': 'text/html' } });
    Object.defineProperty(response, 'redirected', { value: true });
    await assert.rejects(parseJson(response), /Veuillez vous reconnecter/);
});

test('JSON actions reject unexpected response types and preserve form validation responses', async () => {
    await assert.rejects(parseJson(new Response('Proxy error', { headers: { 'Content-Type': 'text/plain' } })), /Vérifiez le résultat avant de réessayer/);
    const validation = await parseJson(new Response('{"success":false,"message":"Renseignez le numéro de SIRET."}', { status: 422, headers: { 'Content-Type': 'application/json' } }));
    assert.equal(validation.message, 'Renseignez le numéro de SIRET.');
    await assert.rejects(parseJson(new Response('{"success":false,"message":"Jeton expiré"}', { status: 403, headers: { 'Content-Type': 'application/json' } })), (error) => error.code === 'FORBIDDEN');
});

test('technical exceptions are replaced with a human message while field validation stays useful', () => {
    assert.equal(userErrorMessage('Doctrine\\DBAL\\Exception\\ConnectionException in app.php:42'), 'Une difficulté temporaire est survenue');
    assert.equal(userErrorMessage('Error fetch'), 'Connexion interrompue');
    assert.equal(userErrorMessage('Veuillez renseigner une adresse valide.'), 'Veuillez renseigner une adresse valide.');
    assert.equal(errorPresentation({ status: 503 }).title, 'Service momentanément indisponible');
    assert.equal(errorPresentation({ status: 408 }).title, 'Le serveur met du temps à répondre');
    assert.equal(errorPresentation({ code: 'OFFLINE' }).title, 'Connexion interrompue');
});

test('network failures are normalized without exposing browser diagnostics', async () => {
    const env = environment(() => { throw new TypeError('Failed to fetch'); });
    try {
        await assert.rejects(safeFetch('/zone/list'), (error) => error.code === 'NETWORK'
            && error.message === 'Connexion interrompue' && !/fetch/i.test(error.message));
    } finally { env.restore(); }
});

test('HTTP 500 and 503 reads return normalized errors without exposing status details', async () => {
    for (const status of [500, 503]) {
        const env = environment(new Response('Internal Server Error', { status }));
        try {
            await assert.rejects(safeFetch('/zone/list'), (error) => error instanceof AppRequestError
                && error.status === status && error.code === 'SERVER'
                && !/500|503|Internal Server Error/.test(error.message));
        } finally { env.restore(); }
    }
});

test('a failed write response is uncertain and cannot be retried automatically', async () => {
    const env = environment(new Response('Internal Server Error', { status: 503 }));
    try {
        await assert.rejects(safeFetch('/zone/save', { method: 'POST' }), (error) => error.code === 'SERVER'
            && error.ambiguous && !error.retryable && /Vérifiez son statut/.test(error.message));
        assert.equal(env.requests.length, 1);
    } finally { env.restore(); }
});

test('an expired JSON session is distinguished from a forbidden permission', async () => {
    const expired = environment(new Response('{"message":"Le jeton CSRF du formulaire a expiré."}', { status: 403, headers: { 'Content-Type': 'application/json' } }));
    try { await assert.rejects(safeFetch('/zone/save', { headers: { Accept: 'application/json' } }), (error) => error.code === 'SESSION'); }
    finally { expired.restore(); }

    const forbidden = environment(new Response('{"message":"Accès interdit."}', { status: 403, headers: { 'Content-Type': 'application/json' } }));
    try { await assert.rejects(safeFetch('/zone/save', { headers: { Accept: 'application/json' } }), (error) => error.code === 'FORBIDDEN'); }
    finally { forbidden.restore(); }
});

test('timeout on a write reports an uncertain result and never sends it twice', async () => {
    const env = environment((_input, options) => new Promise((_resolve, reject) => {
        options.signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')), { once: true });
    }));
    try {
        await assert.rejects(safeFetch('/zone/save', { method: 'POST', timeoutMs: 1 }), (error) => error.code === 'TIMEOUT'
            && error.ambiguous && !error.retryable && /Vérifiez son statut/.test(error.message));
        assert.equal(env.requests.length, 1);
    } finally { env.restore(); }
});
