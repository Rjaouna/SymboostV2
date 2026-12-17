import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['content', 'error'];
    static values = { url: String };

    connect() {
        this.connected = true;
        this.lastHtml = this.contentTarget.innerHTML;
        this.onVisibilityChange = () => {
            if (document.hidden) this.request?.abort();
            else void this.refresh();
        };
        document.addEventListener('visibilitychange', this.onVisibilityChange);
        this.timer = window.setInterval(() => {
            if (!document.hidden) void this.refresh();
        }, 5000);
        void this.refresh();
    }

    disconnect() {
        this.connected = false;
        window.clearInterval(this.timer);
        this.request?.abort();
        document.removeEventListener('visibilitychange', this.onVisibilityChange);
    }

    async refresh() {
        if (!this.connected || document.hidden || this.request) return;
        const request = new AbortController();
        this.request = request;
        try {
            const response = await fetch(this.urlValue, {
                credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'application/json' }, signal: request.signal,
            });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Refresh failed');
            const payload = await response.json();
            if (typeof payload.html !== 'string') throw new Error('Invalid response');
            if (!this.connected || document.hidden) return;
            // Keep keyboard focus on links while the user is interacting with the card.
            if (!(this.contentTarget.contains(document.activeElement) && document.activeElement?.matches(':focus-visible')) && this.lastHtml !== payload.html) {
                this.contentTarget.innerHTML = payload.html;
                this.lastHtml = payload.html;
            }
            this.errorTarget.hidden = true;
        } catch (error) {
            if (error.name !== 'AbortError' && this.connected && !document.hidden) this.errorTarget.hidden = false;
        } finally {
            if (this.request === request) this.request = null;
        }
    }
}
