const DB_NAME = 'symboost-monitoring';
const STORE = 'pending-events';
const MAX_PENDING = 200;
const EVENT_TTL_MS = 7 * 24 * 60 * 60 * 1000;
const INTERRUPTION_KEY = 'symboost-monitoring-interruption';
const COLLECT_URL = document.querySelector('[data-monitoring-collect-url]')?.dataset.monitoringCollectUrl;
let databasePromise;
let syncInProgress = false;

function uuid() {
    if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const random = Math.random() * 16 | 0;
        return (char === 'x' ? random : (random & 0x3 | 0x8)).toString(16);
    });
}

function openDatabase() {
    if (!('indexedDB' in window)) return Promise.resolve(null);
    databasePromise ||= new Promise((resolve) => {
        const request = indexedDB.open(DB_NAME, 1);
        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains(STORE)) db.createObjectStore(STORE, { keyPath: 'id' });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => resolve(null);
        request.onblocked = () => resolve(null);
    });
    return databasePromise;
}

async function transaction(mode, operation) {
    const db = await openDatabase();
    if (!db) return null;
    return new Promise((resolve) => {
        let output = null;
        const tx = db.transaction(STORE, mode);
        const store = tx.objectStore(STORE);
        try { output = operation(store); } catch { resolve(null); return; }
        tx.oncomplete = () => resolve(output?.result ?? output ?? null);
        tx.onerror = () => resolve(null);
        tx.onabort = () => resolve(null);
    });
}

async function pruneAndSave(entry) {
    const db = await openDatabase();
    if (!db) return;
    await new Promise((resolve) => {
        const tx = db.transaction(STORE, 'readwrite');
        const store = tx.objectStore(STORE);
        const all = store.getAll();
        all.onsuccess = () => {
            const now = Date.now();
            const existing = (all.result || []).filter((item) => now - Date.parse(item.occurredAt) < EVENT_TTL_MS);
            existing.sort((a, b) => Date.parse(a.occurredAt) - Date.parse(b.occurredAt));
            for (const item of all.result || []) if (!existing.includes(item)) store.delete(item.id);
            while (existing.length >= MAX_PENDING) store.delete(existing.shift().id);
            store.put(entry);
        };
        tx.oncomplete = resolve;
        tx.onerror = resolve;
        tx.onabort = resolve;
    });
}

async function pending() {
    return (await transaction('readonly', (store) => store.getAll())) || [];
}

async function remove(ids) {
    if (!ids.length) return;
    await transaction('readwrite', (store) => ids.forEach((id) => store.delete(id)));
}

function makeEvent(code, metadata = {}) {
    if (!metadata.pagePath && typeof window !== 'undefined') metadata = { ...metadata, pagePath: window.location.pathname.slice(0, 300) };
    const correlationId = metadata.correlationId || document.querySelector('meta[name="sb-correlation-id"]')?.content;
    return {
        id: uuid(),
        occurredAt: new Date().toISOString(),
        code,
        correlationId: /^[a-f0-9-]{36}$/i.test(correlationId || '') ? correlationId : null,
        metadata,
    };
}

function initializeXhrMonitor() {
    const prototype = window.XMLHttpRequest?.prototype;
    if (!prototype || prototype.__sbMonitoringInitialized) return;
    prototype.__sbMonitoringInitialized = true;
    const originalOpen = prototype.open;
    const originalSend = prototype.send;

    prototype.open = function (method, url, ...rest) {
        this.__sbMonitorStartedAt = performance.now();
        this.__sbMonitorMethod = String(method || 'GET').toUpperCase();
        this.__sbMonitorReported = false;
        this.__sbMonitorAborted = false;
        try { this.__sbMonitorSameOrigin = new URL(String(url), window.location.href).origin === window.location.origin; }
        catch { this.__sbMonitorSameOrigin = false; }
        if (!this.__sbMonitorListenersBound) {
            this.__sbMonitorListenersBound = true;
            this.addEventListener('abort', () => { this.__sbMonitorAborted = true; });
            this.addEventListener('timeout', () => {
                if (this.__sbMonitorReported) return;
                this.__sbMonitorReported = true;
                void recordFrontendEvent('request_timeout', { status: Number(this.status) || null, durationMs: Math.round(performance.now() - this.__sbMonitorStartedAt) });
            });
            this.addEventListener('loadend', () => {
                if (this.__sbMonitorReported || this.__sbMonitorAborted) return;
                const durationMs = Math.round(performance.now() - this.__sbMonitorStartedAt);
                if (this.status >= 500) {
                    this.__sbMonitorReported = true;
                    void recordFrontendEvent('http_5xx', { status: this.status, durationMs });
                } else if (this.status === 0) {
                    this.__sbMonitorReported = true;
                    void recordFrontendEvent(navigator.onLine ? 'fetch_failed' : 'offline_request_failed', { durationMs, offline: !navigator.onLine });
                }
            });
        }
        return originalOpen.call(this, method, url, ...rest);
    };

    prototype.send = function (...args) {
        if (this.__sbMonitorSameOrigin) {
            const correlationId = document.querySelector('meta[name="sb-correlation-id"]')?.content;
            if (/^[a-f0-9-]{36}$/i.test(correlationId || '')) {
                try { this.setRequestHeader('X-Correlation-ID', correlationId); } catch { /* The request may already be sent or headers locked. */ }
            }
        }
        return originalSend.apply(this, args);
    };
}

export async function recordFrontendEvent(code, metadata = {}) {
    if (!COLLECT_URL) return;
    await pruneAndSave(makeEvent(code, metadata));
    if (navigator.onLine) void synchronize();
}

export async function synchronize() {
    if (syncInProgress || !COLLECT_URL || !navigator.onLine) return;
    syncInProgress = true;
    try {
        const health = await fetch('/_health', { method: 'GET', cache: 'no-store', credentials: 'same-origin' });
        if (!health.ok) return;
        let interruption = null;
        try {
            interruption = JSON.parse(localStorage.getItem(INTERRUPTION_KEY) || 'null');
        } catch { /* Local storage may be disabled by the browser. */ }
        if (interruption && typeof interruption.occurredAt === 'string') {
            const disconnectedAt = Date.parse(interruption.occurredAt);
            const restoredAt = typeof interruption.onlineAt === 'string' ? Date.parse(interruption.onlineAt) : Date.now();
            if (Number.isFinite(disconnectedAt) && Number.isFinite(restoredAt) && restoredAt - disconnectedAt <= EVENT_TTL_MS && restoredAt >= disconnectedAt) {
                const downtimeDurationMs = Math.max(0, restoredAt - disconnectedAt);
                const restoredEvent = makeEvent('network_restored', {
                    pagePath: typeof interruption.pagePath === 'string' ? interruption.pagePath : window.location.pathname.slice(0, 300),
                    downtimeDurationMs,
                });
                restoredEvent.occurredAt = new Date(restoredAt).toISOString();
                await pruneAndSave(restoredEvent);
            }
            try { localStorage.removeItem(INTERRUPTION_KEY); } catch { /* A missing marker only affects diagnostics. */ }
        }
        let batch = await pending();
        const now = Date.now();
        batch = batch.filter((item) => now - Date.parse(item.occurredAt) < EVENT_TTL_MS);
        for (let offset = 0; offset < batch.length; offset += 20) {
            const chunk = batch.slice(offset, offset + 20);
            const response = await fetch(COLLECT_URL, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                keepalive: true,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify(chunk),
            });
            if (!response.ok) break;
            const receipt = await response.json().catch(() => null);
            if (receipt?.success !== true) break;
            if (!Array.isArray(receipt.acceptedIds)) break;
            await remove(receipt.acceptedIds.filter((id) => typeof id === 'string'));
        }
    } catch {
        // Keep queued entries until the server confirms receipt.
    } finally {
        syncInProgress = false;
    }
}

export function initializeFrontendMonitor() {
    if (!COLLECT_URL || window.__sbFrontendMonitorInitialized) return;
    window.__sbFrontendMonitorInitialized = true;
    initializeXhrMonitor();

    window.addEventListener('error', (event) => {
        if (event instanceof ErrorEvent) {
            const error = event.error;
            void recordFrontendEvent('js_unhandled_error', {
                exceptionName: error?.name || 'Error',
                file: event.filename ? event.filename.split(/[\\/]/).pop() : '',
                line: Number(event.lineno) || null,
            });
            return;
        }
        const target = event.target;
        if (target instanceof Element && target !== document.documentElement) {
            void recordFrontendEvent('resource_load_failed', { resourceType: target.tagName.toLowerCase() });
        }
    }, true);

    window.addEventListener('unhandledrejection', (event) => {
        void recordFrontendEvent('js_unhandled_rejection', { exceptionName: event.reason?.name || typeof event.reason });
    });

    window.addEventListener('offline', () => {
        const interruption = { occurredAt: new Date().toISOString(), pagePath: window.location.pathname.slice(0, 300) };
        try {
            if (!localStorage.getItem(INTERRUPTION_KEY)) localStorage.setItem(INTERRUPTION_KEY, JSON.stringify(interruption));
        } catch { /* The event queue below remains best-effort without local storage. */ }
        void recordFrontendEvent('network_interrupted', { pagePath: interruption.pagePath });
    });
    window.addEventListener('online', () => {
        // The server is probed before a recovery event is written or queued items are sent.
        try {
            const interruption = JSON.parse(localStorage.getItem(INTERRUPTION_KEY) || 'null');
            if (interruption && typeof interruption.occurredAt === 'string') {
                interruption.onlineAt = new Date().toISOString();
                localStorage.setItem(INTERRUPTION_KEY, JSON.stringify(interruption));
            }
        } catch { /* The recovery timestamp remains best-effort without local storage. */ }
        window.setTimeout(() => void synchronize(), 0);
    });
    window.addEventListener('sb:monitoring-event', (event) => {
        const detail = event.detail || {};
        if (typeof detail.code === 'string') void recordFrontendEvent(detail.code, detail.metadata || {});
    });

    const recordPage = () => {
        const path = `${window.location.pathname}`.slice(0, 300);
        void recordFrontendEvent('page_view', { pagePath: path });
    };
    document.addEventListener('turbo:load', recordPage);
    document.addEventListener('turbo:fetch-request-error', (event) => {
        const status = Number(event.detail?.fetchResponse?.status) || null;
        void recordFrontendEvent(status && status >= 500 ? 'http_5xx' : 'fetch_failed', { status });
    });
    if (document.readyState !== 'loading') recordPage();
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) void synchronize();
    });
    if (navigator.onLine) window.setTimeout(() => void synchronize(), 1500);
}
