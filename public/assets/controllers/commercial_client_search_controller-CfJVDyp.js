import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['form', 'input', 'results', 'status', 'clear'];

    connect() {
        this.timer = null;
        this.requestController = null;
        this.updateClearButton();
    }

    disconnect() {
        window.clearTimeout(this.timer);
        this.requestController?.abort();
    }

    search(event) {
        if (event.target !== this.inputTarget) return;

        window.clearTimeout(this.timer);
        this.updateClearButton();
        const query = this.inputTarget.value.trim();

        if (query.length < 2) {
            this.requestController?.abort();
            this.resultsTarget.replaceChildren();
            this.resultsTarget.dataset.resultTotal = '0';
            this.resultsTarget.setAttribute('aria-busy', 'false');
            this.statusTarget.textContent = 'Saisissez au moins 2 caractères pour lancer la recherche.';
            this.updateHistory();
            return;
        }

        this.statusTarget.textContent = 'Recherche en cours…';
        this.timer = window.setTimeout(() => this.loadResults(), 250);
    }

    submit(event) {
        if (event.target !== this.formTarget) return;
        event.preventDefault();
        window.clearTimeout(this.timer);
        this.loadResults();
    }

    clear(event) {
        if (!event.target.closest('[data-commercial-client-search-target~="clear"]')) return;
        event.preventDefault();
        this.requestController?.abort();
        this.inputTarget.value = '';
        this.resultsTarget.replaceChildren();
        this.resultsTarget.dataset.resultTotal = '0';
        this.resultsTarget.setAttribute('aria-busy', 'false');
        this.statusTarget.textContent = 'Saisissez au moins 2 caractères pour lancer la recherche.';
        this.updateClearButton();
        this.updateHistory();
        this.inputTarget.focus();
    }

    async loadResults() {
        const query = this.inputTarget.value.trim();
        if (query.length < 2) return;

        this.requestController?.abort();
        const requestController = new AbortController();
        this.requestController = requestController;
        this.resultsTarget.setAttribute('aria-busy', 'true');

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

            this.resultsTarget.replaceChildren(...Array.from(remoteResults.childNodes, (node) => node.cloneNode(true)));
            this.resultsTarget.dataset.resultTotal = remoteResults.dataset.resultTotal || '0';
            this.statusTarget.textContent = remoteStatus.textContent.trim();
            this.updateHistory(url);
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.statusTarget.textContent = 'La recherche est momentanément indisponible. Réessayez.';
            }
        } finally {
            if (this.requestController === requestController) {
                this.resultsTarget.setAttribute('aria-busy', 'false');
                this.requestController = null;
            }
        }
    }

    updateClearButton() {
        this.clearTarget.hidden = this.inputTarget.value.trim() === '';
    }

    updateHistory(url = null) {
        const nextUrl = url || new URL(this.formTarget.action, window.location.origin);
        if (!url) nextUrl.search = new URLSearchParams(new FormData(this.formTarget)).toString();
        window.history.replaceState(window.history.state, '', `${nextUrl.pathname}${nextUrl.search}`);
    }
}
