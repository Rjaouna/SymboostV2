import { Controller } from '@hotwired/stimulus';
import { commercialSkeleton } from '../lib/commercial_skeleton.js';

export default class extends Controller {
    static targets = ['form', 'input', 'results', 'status', 'clear'];
    static values = { minimumLength: { type: Number, default: 1 } };

    connect() {
        this.timer = null;
        this.requestController = null;
        this.updateClearButton();
    }

    disconnect() {
        window.clearTimeout(this.timer);
        window.clearTimeout(this.skeletonTimer);
        this.requestController?.abort();
    }

    search(event) {
        if (event.target !== this.inputTarget) return;

        window.clearTimeout(this.timer);
        this.updateClearButton();
        const query = this.inputTarget.value.trim();

        if (query.length < this.minimumLengthValue) {
            this.requestController?.abort();
            if (query === '' && this.minimumLengthValue === 1) {
                this.loadResults({ allowEmpty: true });
            } else {
                this.resultsTarget.replaceChildren();
                this.resultsTarget.dataset.resultTotal = '0';
                this.resultsTarget.setAttribute('aria-busy', 'false');
                this.setStatus('');
                this.updateHistory();
            }
            return;
        }

        this.setStatus('Recherche en cours…');
        this.timer = window.setTimeout(() => this.loadResults(), 250);
    }

    submit(event) {
        if (event.target !== this.formTarget) return;
        event.preventDefault();
        window.clearTimeout(this.timer);
        this.loadResults({ allowEmpty: this.minimumLengthValue === 1 });
    }

    clear(event) {
        if (!event.target.closest('[data-commercial-client-search-target~="clear"]')) return;
        event.preventDefault();
        this.requestController?.abort();
        this.inputTarget.value = '';
        this.resultsTarget.replaceChildren();
        this.resultsTarget.dataset.resultTotal = '0';
        this.resultsTarget.setAttribute('aria-busy', 'false');
        this.setStatus(this.minimumLengthValue > 1 ? '' : 'Actualisation de la liste…');
        this.updateClearButton();
        this.updateHistory();
        this.inputTarget.focus();
        if (this.minimumLengthValue === 1) this.loadResults({ allowEmpty: true });
    }

    async loadResults({ allowEmpty = false } = {}) {
        const query = this.inputTarget.value.trim();
        if (query.length < (allowEmpty ? 0 : this.minimumLengthValue)) return;

        this.requestController?.abort();
        const requestController = new AbortController();
        this.requestController = requestController;
        this.resultsTarget.setAttribute('aria-busy', 'true');
        window.clearTimeout(this.skeletonTimer);
        if (!this.resultsTarget.children.length) {
            this.skeletonTimer = window.setTimeout(() => {
                if (this.requestController !== requestController) return;
                const skeleton = commercialSkeleton('list');
                if (skeleton) this.resultsTarget.replaceChildren(skeleton);
            }, 180);
        }
        this.updateClearButton();

        const url = new URL(this.formTarget.action, window.location.origin);
        url.search = new URLSearchParams(new FormData(this.formTarget)).toString();

        try {
            const response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                signal: requestController.signal,
            });
            if (!response.ok) throw new Error('Search request failed');

            const html = await response.text();
            const document = new DOMParser().parseFromString(html, 'text/html');
            const frame = document.querySelector('turbo-frame#commercial-clients');
            const remoteResults = frame?.querySelector('[data-commercial-client-search-target="results"]');
            const remoteStatus = frame?.querySelector('[data-commercial-client-search-target="status"]');
            if (!remoteResults || !remoteStatus) throw new Error('Search response is incomplete');
            if (this.requestController !== requestController || this.inputTarget.value.trim() !== query) return;

            this.resultsTarget.replaceChildren(...Array.from(remoteResults.childNodes, (node) => node.cloneNode(true)));
            this.resultsTarget.dataset.resultTotal = remoteResults.dataset.resultTotal || '0';
            this.setStatus(remoteStatus.textContent.trim());
            this.updateHistory(url);
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.setStatus('La recherche est momentanément indisponible. Réessayez.');
            }
        } finally {
            if (this.requestController === requestController) {
                window.clearTimeout(this.skeletonTimer);
                this.resultsTarget.querySelector('.sb-skeleton-status')?.remove();
                this.resultsTarget.setAttribute('aria-busy', 'false');
                this.requestController = null;
            }
        }
    }

    updateClearButton() {
        this.clearTarget.hidden = this.inputTarget.value.trim() === '';
    }

    setStatus(message) {
        this.statusTarget.textContent = message;
        this.statusTarget.hidden = message.trim() === '';
    }

    updateHistory(url = null) {
        // A panel has its own URL history. Keep the underlying page unchanged.
        if (this.element.closest('dialog[open]')) return;
        const nextUrl = url || new URL(this.formTarget.action, window.location.origin);
        if (!url) nextUrl.search = new URLSearchParams(new FormData(this.formTarget)).toString();
        window.history.replaceState(window.history.state, '', `${nextUrl.pathname}${nextUrl.search}`);
    }
}
