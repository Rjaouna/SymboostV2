import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['button', 'label', 'loading', 'error', 'result', 'qr', 'download'];
    static values = { url: String };

    connect() {
        this.onHidden = () => this.reset();
        this.element.addEventListener('hidden.bs.modal', this.onHidden);
    }

    disconnect() {
        this.element.removeEventListener('hidden.bs.modal', this.onHidden);
        this.reset();
    }

    reset() {
        this.request?.abort();
        this.request = null;
        if (!this.hasResultTarget) return;
        this.resultTarget.hidden = true;
        this.loadingTarget.hidden = true;
        this.errorTarget.hidden = true;
        this.qrTarget.removeAttribute('src');
        this.downloadTarget.removeAttribute('href');
        this.buttonTarget.disabled = false;
        this.labelTarget.textContent = 'Générer le QR code';
    }

    async generate(event) {
        event?.preventDefault();
        if (!this.hasResultTarget || this.request) return;
        const request = this.request = new AbortController();
        this.buttonTarget.disabled = true;
        this.loadingTarget.hidden = false;
        this.errorTarget.hidden = true;
        this.resultTarget.hidden = true;
        try {
            const url = new URL(this.urlValue, window.location.origin);
            url.searchParams.set('metadata', '1');
            const response = await fetch(url, {
                credentials: 'same-origin', cache: 'no-store', signal: request.signal,
                headers: { Accept: 'application/json' },
            });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('QR unavailable');
            const { imageUrl } = await response.json();
            const image = new URL(imageUrl, window.location.origin);
            if (!imageUrl || image.origin !== window.location.origin) throw new Error('Invalid QR URL');
            // Preload the image before revealing the result. A failed image request
            // must show an error instead of leaving an empty panel.
            await new Promise((resolve, reject) => {
                const preload = new Image();
                const abort = () => { preload.src = ''; reject(new Error('Aborted')); };
                request.signal.addEventListener('abort', abort, { once: true });
                preload.onload = () => { request.signal.removeEventListener('abort', abort); resolve(); };
                preload.onerror = () => { request.signal.removeEventListener('abort', abort); reject(new Error('Image unavailable')); };
                preload.src = image.href;
            });
            if (request.signal.aborted) return;
            this.qrTarget.src = image.href;
            this.downloadTarget.href = image.href;
            this.resultTarget.hidden = false;
            this.labelTarget.textContent = 'Renouveler le QR code';
        } catch {
            if (!request.signal.aborted) this.errorTarget.hidden = false;
        } finally {
            if (this.request === request) {
                this.request = null;
                this.loadingTarget.hidden = true;
                this.buttonTarget.disabled = false;
            }
        }
    }
}
