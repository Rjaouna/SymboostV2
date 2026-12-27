import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['list', 'count'];
    static values = { url: String };

    connect() {
        this.visibility = () => { if (!document.hidden) void this.refresh(); };
        document.addEventListener('visibilitychange', this.visibility);
        this.timer = window.setInterval(this.visibility, 10000);
    }

    disconnect() {
        window.clearInterval(this.timer);
        document.removeEventListener('visibilitychange', this.visibility);
        this.request?.abort();
    }

    async refresh() {
        if (this.request) return;
        const request = this.request = new AbortController();
        try {
            const response = await fetch(this.urlValue, { credentials: 'same-origin', cache: 'no-store', signal: request.signal });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) return;
            const { html, count } = await response.json();
            if (!request.signal.aborted && this.hasCountTarget && Number.isSafeInteger(count)) this.countTarget.textContent = count + (count === 1 ? ' tournée' : ' tournées');
            if (!request.signal.aborted && typeof html === 'string' && this.hasListTarget && this.listTarget.innerHTML !== html) this.listTarget.innerHTML = html;
        } catch { /* Keep the last confirmed list while offline. */ }
        finally { if (this.request === request) this.request = null; }
    }
}
