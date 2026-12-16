import { Controller } from '@hotwired/stimulus';
import { disposeUi, initializeContent } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['snapshot', 'refresh'];
    static values = {
        url: String,
        interval: { type: Number, default: 5000 },
    };

    connect() {
        this.connected = true;
        this.lastSnapshot = this.normalizeMarkup(this.snapshotTarget.innerHTML);
        this.onVisibilityChange = () => {
            if (!document.hidden) void this.refresh();
        };
        this.onFocusOut = () => queueMicrotask(() => {
            if (this.connected && !this.snapshotTarget.contains(document.activeElement) && this.pendingSnapshot) {
                this.replaceSnapshot(this.pendingSnapshot);
                this.pendingSnapshot = null;
            }
        });
        document.addEventListener('visibilitychange', this.onVisibilityChange);
        this.element.addEventListener('focusout', this.onFocusOut);
        this.timer = window.setInterval(() => {
            if (!document.hidden) void this.refresh();
        }, Math.max(1000, this.intervalValue));
    }

    disconnect() {
        this.connected = false;
        window.clearInterval(this.timer);
        this.request?.abort();
        document.removeEventListener('visibilitychange', this.onVisibilityChange);
        this.element.removeEventListener('focusout', this.onFocusOut);
    }

    async refresh(event) {
        event?.preventDefault();
        if (!this.connected || this.busy) return;
        this.busy = true;
        if (this.hasRefreshTarget) {
            this.refreshTarget.disabled = true;
            this.refreshTarget.setAttribute('aria-busy', 'true');
        }
        this.snapshotTarget.setAttribute('aria-busy', 'true');
        this.request = new AbortController();
        try {
            const response = await fetch(this.urlValue, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-SB-Async': '1' },
                signal: this.request.signal,
            });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) return;
            const payload = await response.json();
            if (!this.connected || typeof payload.snapshot !== 'string') return;
            const nextSnapshot = this.normalizeMarkup(payload.snapshot);

            if (nextSnapshot !== this.lastSnapshot) {
                if (this.snapshotTarget.contains(document.activeElement)) this.pendingSnapshot = nextSnapshot;
                else this.replaceSnapshot(nextSnapshot);
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                // Preserve the current list and retry on the next polling interval.
            }
        } finally {
            this.busy = false;
            if (this.connected) {
                this.refreshTarget.disabled = false;
                this.refreshTarget.removeAttribute('aria-busy');
                this.snapshotTarget.setAttribute('aria-busy', 'false');
            }
        }
    }

    replaceSnapshot(markup) {
        disposeUi(this.snapshotTarget);
        this.snapshotTarget.innerHTML = markup;
        this.lastSnapshot = this.normalizeMarkup(markup);
        initializeContent(this.snapshotTarget);
    }

    normalizeMarkup(markup) {
        const template = document.createElement('template');
        template.innerHTML = markup.trim();
        return template.innerHTML.trim();
    }
}
