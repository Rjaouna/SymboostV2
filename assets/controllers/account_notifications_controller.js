import { Controller } from '@hotwired/stimulus';
import { safeFetch } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static values = { url: String };
    connect() {
        this.refreshBound = () => { if (document.visibilityState === 'visible') void this.refresh(); };
        document.addEventListener('sb:mutation', this.refreshBound);
        document.addEventListener('visibilitychange', this.refreshBound);
        this.timer = window.setInterval(this.refreshBound, 30000);
        void this.refresh();
    }
    disconnect() {
        window.clearInterval(this.timer);
        this.requestController?.abort();
        document.removeEventListener('sb:mutation', this.refreshBound);
        document.removeEventListener('visibilitychange', this.refreshBound);
    }
    async refresh() {
        if (this.busy) return;
        this.busy = true;
        this.requestController = new AbortController();
        try {
            const response = await safeFetch(this.urlValue, { cache: 'no-store', headers: { Accept: 'application/json' }, signal: this.requestController.signal });
            if (!response.ok) return;
            const payload = await parseJson(response);
            const count = Number(payload.count || 0);
            const label = `${count} compte${count > 1 ? 's' : ''} à valider`;
            this.element.classList.toggle('d-none', count < 1);
            this.element.dataset.bsTitle = label;
            this.element.setAttribute('aria-label', label);
            window.bootstrap?.Tooltip.getInstance(this.element)?.setContent({ '.tooltip-inner': label });
        } catch (error) {
            if (error.name !== 'AbortError') this.element.dataset.refreshUnavailable = 'true';
        } finally { this.busy = false; }
    }
}
