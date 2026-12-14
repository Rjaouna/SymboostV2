import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['form', 'results', 'feedback'];

    connect() {
        this.timer = null;
        this.requestController = null;
    }

    disconnect() {
        window.clearTimeout(this.timer);
        this.requestController?.abort();
    }

    schedule(event) {
        if (!['q', 'status'].includes(event.target.name)) return;
        window.clearTimeout(this.timer);
        const delay = event.target.name === 'q' ? 300 : 0;
        this.timer = window.setTimeout(() => this.apply(), delay);
    }

    submit(event) {
        if (event.target !== this.formTarget) return;
        event.preventDefault();
        window.clearTimeout(this.timer);
        this.apply();
    }

    async apply() {
        this.requestController?.abort();
        const requestController = new AbortController();
        this.requestController = requestController;
        this.feedbackTarget.textContent = 'Mise à jour des résultats…';
        this.resultsTarget.setAttribute('aria-busy', 'true');

        const url = new URL(this.formTarget.action, window.location.origin);
        const parameters = new URLSearchParams(new FormData(this.formTarget));
        for (const [key, value] of [...parameters.entries()]) {
            if (value === '' || key === 'page') parameters.delete(key);
        }
        url.search = parameters.toString();

        try {
            const response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                signal: requestController.signal,
            });
            if (!response.ok) throw new Error('Tour history request failed');

            const html = await response.text();
            const document = new DOMParser().parseFromString(html, 'text/html');
            const replacement = document.querySelector('turbo-frame#tour-history-results');
            if (!replacement) throw new Error('Tour history response is incomplete');
            if (this.requestController !== requestController) return;

            this.resultsTarget.replaceChildren(...Array.from(replacement.childNodes, (node) => node.cloneNode(true)));
            this.resultsTarget.setAttribute('aria-busy', 'false');
            window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}`);
            this.feedbackTarget.textContent = replacement.querySelector('[data-tour-history-result-status]')?.textContent.trim() || 'Résultats mis à jour.';
            this.feedbackTarget.classList.add('visually-hidden');
        } catch (error) {
            if (error.name !== 'AbortError' && this.requestController === requestController) {
                this.feedbackTarget.textContent = 'Les résultats n’ont pas pu être actualisés. Réessayez.';
                this.feedbackTarget.classList.remove('visually-hidden');
            }
        } finally {
            if (this.requestController === requestController) {
                this.resultsTarget.setAttribute('aria-busy', 'false');
                this.requestController = null;
            }
        }
    }
}
