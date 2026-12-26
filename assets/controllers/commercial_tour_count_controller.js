import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['badge'];
    static values = {
        url: String,
        kind: { type: String, default: 'tours' },
        interval: { type: Number, default: 5000 },
    };

    connect() {
        this.connected = true;
        this.onVisibilityChange = () => {
            if (!document.hidden) void this.refresh();
        };
        document.addEventListener('visibilitychange', this.onVisibilityChange);
        this.timer = window.setInterval(() => {
            if (!document.hidden) void this.refresh();
        }, Math.max(1000, this.intervalValue));
        void this.refresh();
    }

    disconnect() {
        this.connected = false;
        window.clearInterval(this.timer);
        this.request?.abort();
        document.removeEventListener('visibilitychange', this.onVisibilityChange);
    }

    async refresh() {
        if (!this.connected || this.busy) return;
        this.busy = true;
        this.request = new AbortController();
        try {
            const response = await fetch(this.urlValue, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                signal: this.request.signal,
            });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) return;
            const payload = await response.json();
            const count = Number(payload.count);
            if (!this.connected || !Number.isSafeInteger(count) || count < 0) return;

            this.badgeTarget.textContent = String(count);
            this.element.setAttribute('aria-label', this.kindValue === 'orders'
                ? `Pointage des commandes, ${count} commande${count === 1 ? '' : 's'} à pointer`
                : `Mes tournées, ${count} tournée${count === 1 ? '' : 's'} ouverte${count === 1 ? '' : 's'}`);
        } catch (error) {
            if (error.name !== 'AbortError') {
                // Keep the last confirmed count visible while the network is unavailable.
            }
        } finally {
            this.busy = false;
        }
    }
}
