// Shared lifecycle for HTML fragments and the existing JSON actions.
import { httpRequestError, safeFetch, userErrorMessage } from './error_state.js';

export function announce(message, isError = false, level = null) {
    const text = isError ? userErrorMessage(message) : message;
    document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message: text, isError, ...(level ? { level } : {}) } }));
}

export function mutation(detail = {}) {
    window.Turbo?.cache.clear();
    document.dispatchEvent(new CustomEvent('sb:mutation', { detail }));
}

export async function parseJson(response) {
    if (response.redirected || response.status === 401) {
        throw httpRequestError({ status: 401 }, null, 'Votre session a expiré.');
    }
    if (!response.headers.get('content-type')?.includes('application/json')) {
        if (!response.ok) throw httpRequestError(response);
        throw new Error('La réponse reçue est indisponible. Vérifiez le résultat avant de réessayer.');
    }
    let payload;
    try { payload = await response.json(); }
    catch { throw new Error('La réponse reçue est indisponible. Vérifiez le résultat avant de réessayer.'); }
    if (!response.ok && response.status !== 422) throw httpRequestError(response, payload);
    return payload;
}

export async function fetchHtml(url, options = {}) {
    const response = await safeFetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        ...options,
        // Do not advertise XMLHttpRequest: legacy controllers use it to select JSON.
        headers: { Accept: 'text/html', 'X-SB-Async': '1', ...options.headers },
    });
    if (new URL(response.url || url, window.location.href).origin !== window.location.origin) {
        throw new Error('La destination de la réponse est indisponible.');
    }
    if (!response.headers.get('content-type')?.includes('text/html')) {
        throw new Error('Le serveur n’a pas renvoyé l’écran attendu.');
    }
    const html = await response.text();
    const page = new DOMParser().parseFromString(html, 'text/html');
    if (!response.ok && response.status !== 422) throw httpRequestError(response);
    if (!page.getElementById('main-content')) throw new Error('L’écran reçu est indisponible.');
    return { response, html, page };
}

export function captureTables(root = document) {
    const states = [];
    const $ = window.jQuery;
    root.querySelectorAll('table').forEach((table, index) => {
        if (!$?.fn?.dataTable?.isDataTable(table)) return;
        const api = $(table).DataTable();
        states.push({ key: table.dataset.sbTableKey || table.id || `table-${index}`, search: api.search(), order: api.order(), page: api.page(), length: api.page.len() });
    });
    return states;
}

export function disposeUi(root) {
    const $ = window.jQuery;
    root.querySelectorAll('table').forEach((table) => {
        if ($?.fn?.dataTable?.isDataTable(table)) $(table).DataTable().destroy();
        delete table.dataset.sbTableInitialized;
    });
    root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => window.bootstrap?.Tooltip.getInstance(element)?.dispose());
    root.querySelectorAll('.modal').forEach((element) => {
        const modal = window.bootstrap?.Modal.getInstance(element);
        modal?.hide();
        modal?.dispose();
    });
}

export function initializeContent(root = document, tableStates = []) {
    // Fragment scripts are deliberately managed by Stimulus, not eval/innerHTML.
    document.dispatchEvent(new CustomEvent('sb:content-updated', { detail: { root } }));
    const $ = window.jQuery;
    root.querySelectorAll('table').forEach((table, index) => {
        const key = table.dataset.sbTableKey || table.id || `table-${index}`;
        const state = tableStates.find((item) => item.key === key);
        if (!state || !$?.fn?.dataTable?.isDataTable(table)) return;
        const api = $(table).DataTable();
        api.page.len(state.length).search(state.search).order(state.order).draw(false);
        api.page(Math.min(state.page, Math.max(0, api.page.info().pages - 1))).draw('page');
    });
}

let confirmationQueue = Promise.resolve();
export function confirmAction(message, confirmLabel = 'Confirmer') {
    const ask = () => new Promise((resolve) => {
        const dialog = document.getElementById('sb-confirm-dialog');
        if (!dialog?.showModal) { resolve(window.confirm(message)); return; }
        dialog.querySelector('[data-confirm-message]').textContent = message;
        dialog.querySelector('[data-confirm-accept]').textContent = confirmLabel;
        dialog.returnValue = 'cancel';
        dialog.addEventListener('close', () => resolve(dialog.returnValue === 'confirm'), { once: true });
        dialog.showModal();
        dialog.querySelector('[data-confirm-cancel]').focus();
    });
    const result = confirmationQueue.then(ask);
    confirmationQueue = result.catch(() => false);
    return result;
}

export function invalidateTableRow(row) {
    const $ = window.jQuery;
    const table = row?.closest('table');
    if (table && $?.fn?.dataTable?.isDataTable(table)) $(table).DataTable().row(row).invalidate('dom').draw(false);
}
