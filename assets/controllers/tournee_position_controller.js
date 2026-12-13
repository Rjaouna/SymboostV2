import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { fetchHtml, initializeContent, mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['button', 'status', 'clients'];
    static values = { url: String, refreshUrl: String, token: String };

    disconnect() { this.refreshController?.abort(); }

    async locate() {
        if (this.busy) return;
        if (!navigator.geolocation) { this.feedback('La géolocalisation n’est pas disponible.', true); return; }
        this.busy = true;
        this.buttonTarget.disabled = true;
        this.element.setAttribute('aria-busy', 'true');
        this.feedback('Détection de votre position…');
        try {
            const position = await new Promise((resolve, reject) => navigator.geolocation.getCurrentPosition(resolve, reject, { enableHighAccuracy: true, timeout: 10000 }));
            if (!this.element.isConnected) return;
            const response = await safeFetch(this.urlValue, {
                method: 'POST', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': this.tokenValue },
                body: JSON.stringify({ latitude: position.coords.latitude, longitude: position.coords.longitude }),
            });
            const payload = await parseJson(response);
            if (!response.ok || !payload.success) throw new Error(payload.message || 'La position n’a pas pu être enregistrée.');
            this.refreshController = new AbortController();
            const result = await fetchHtml(this.refreshUrlValue, { signal: this.refreshController.signal });
            const clients = result.page.querySelector('[data-tournee-position-target="clients"]');
            if (!clients) throw new Error('Position enregistrée. Le parcours n’a pas pu être actualisé.');
            this.clientsTarget.replaceChildren(...clients.childNodes);
            initializeContent(this.clientsTarget);
            this.feedback('Position enregistrée. Les distances et l’ordre des clients sont à jour.');
            mutation({ position: true });
        } catch (error) {
            if (error.name === 'AbortError') return;
            const messages = { 1: 'Autorisation de géolocalisation refusée.', 2: 'Position actuellement indisponible.', 3: 'La détection de position a expiré.' };
            this.feedback(messages[error.code] || error.message || 'La position n’a pas pu être déterminée.', true);
        } finally {
            this.busy = false;
            this.buttonTarget.disabled = false;
            this.element.removeAttribute('aria-busy');
        }
    }

    feedback(message, error = false) {
        this.statusTarget.textContent = error ? userErrorMessage(message, 'La position n’a pas pu être enregistrée.') : message;
        this.statusTarget.className = `sb-scan-feedback mb-4 ${error ? 'is-error' : ''}`;
    }
}
