import { Controller } from '@hotwired/stimulus';
import { userErrorMessage } from '../lib/error_state.js';
import { disposeUi, fetchHtml, initializeContent } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['content', 'refresh', 'feedback'];
    static values = { url: String };
    connect() {
        this.connected = true;
        this.onMutation = (event) => {
            if (!['delivery-scan', 'delivery-validation'].includes(event.detail?.source)) return;
            if (document.hidden) this.stale = true;
            else void this.refresh();
        };
        this.onVisibility = () => { if (!document.hidden && this.stale) void this.refresh(); };
        document.addEventListener('sb:mutation', this.onMutation);
        document.addEventListener('visibilitychange', this.onVisibility);
    }
    disconnect() {
        this.connected = false;
        this.request?.abort();
        document.removeEventListener('sb:mutation', this.onMutation);
        document.removeEventListener('visibilitychange', this.onVisibility);
    }
    async refresh() {
        if (this.busy) { this.stale = true; return; }
        this.busy = true;
        this.stale = false;
        this.refreshTarget.disabled = true;
        this.refreshTarget.setAttribute('aria-busy', 'true');
        this.contentTarget.setAttribute('aria-busy', 'true');
        this.request = new AbortController();
        try {
            const { page } = await fetchHtml(this.urlValue, { signal: this.request.signal });
            if (!this.connected) return;
            const region = page.querySelector('[data-sb-refresh-region="commercial-home"]');
            if (!region) throw new Error('Votre espace n’a pas pu être actualisé. Vérifiez votre connexion.');
            disposeUi(this.contentTarget);
            this.contentTarget.replaceChildren(...region.childNodes);
            initializeContent(this.contentTarget);
            this.feedbackTarget.textContent = 'Votre activité est à jour.';
            this.feedbackTarget.classList.remove('is-error');
        } catch (error) {
            if (error.name === 'AbortError' || !this.connected) return;
            this.feedbackTarget.textContent = userErrorMessage(error, 'Votre espace n’a pas pu être actualisé.');
            this.feedbackTarget.classList.add('is-error');
        } finally {
            this.busy = false;
            if (this.connected) {
                this.refreshTarget.disabled = false;
                this.refreshTarget.removeAttribute('aria-busy');
                this.contentTarget.removeAttribute('aria-busy');
                if (this.stale && !document.hidden) void this.refresh();
            }
        }
    }
}
