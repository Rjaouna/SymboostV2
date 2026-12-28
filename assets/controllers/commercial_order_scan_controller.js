import { Controller } from '@hotwired/stimulus';
import { celebrateGift } from '../lib/gift_celebration.js';
import { mutation } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['code', 'submit', 'status', 'lines', 'done', 'form'];
    static values = { listUrl: String };

    connect() { this.disconnected = false; }

    disconnect() {
        clearTimeout(this.returnTimer);
        this.celebration?.();
        if (this.workspace) this.workspace.panelBusy = false;
        this.disconnected = true;
    }

    async back(event) {
        event?.preventDefault();
        if (this.busy) return;
        clearTimeout(this.returnTimer);
        const url = this.listUrlValue;
        const workspace = window.__symBoostAsyncWorkspace;
        if (workspace?.dialog?.open && workspace.content?.contains(this.element)) {
            await workspace.open(url, null, { replace: true });
        } else if (window.Turbo) window.Turbo.visit(url, { action: 'replace' });
        else window.location.replace(url);
    }

    async scan(event) {
        event.preventDefault();
        if (this.busy) return;
        this.busy = true;
        const workspace = window.__symBoostAsyncWorkspace;
        this.workspace = workspace?.dialog?.open && workspace.content?.contains(this.element) ? workspace : null;
        if (this.workspace) this.workspace.panelBusy = true;
        this.submitTarget.disabled = true;
        this.statusTarget.textContent = 'Enregistrement…';
        const form = event.currentTarget;
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: new FormData(form), credentials: 'same-origin',
                redirect: 'manual',
                headers: {Accept: 'application/json'},
            });
            if (response.type === 'opaqueredirect' || response.status === 401) {
                throw new Error('Session expirée. Reconnectez-vous puis rouvrez la commande.');
            }
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Résultat du pointage non confirmé. Vérifiez la commande avant de rescanner.');
            }
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Le scan a échoué.');
            if (!Array.isArray(data.lines) || typeof data.complete !== 'boolean') {
                throw new Error('Résultat du pointage non confirmé. Vérifiez la commande avant de rescanner.');
            }
            this.linesTarget.replaceChildren(...data.lines.map(line => {
                const row = document.createElement('div');
                row.textContent = line.name + ' · ' + line.validated + ' / ' + line.quantity + ' SIM';
                return row;
            }));
            this.statusTarget.textContent = data.complete ? 'Commande entièrement pointée.' : 'Chapelet enregistré.';
            this.codeTarget.value = '';
            if (data.complete) {
                this.codeTarget.disabled = true;
                this.doneTarget.hidden = false;
                this.formTarget.hidden = true;
                this.formTarget.removeAttribute('data-sb-dirty');
                this.statusTarget.textContent = 'Commande entièrement pointée. Retour à la liste…';
                // Keep the live status outside the hidden form during the celebration.
                this.doneTarget.before(this.statusTarget);
                mutation({ source: 'commercial-order-picking' });
                this.celebration = celebrateGift(this.element);
                this.returnTimer = setTimeout(() => { if (!this.disconnected) void this.back(); }, 1400);
            } else this.codeTarget.focus();
            this.complete = data.complete;
        } catch (error) {
            this.statusTarget.textContent = error instanceof TypeError
                ? 'Résultat du pointage non confirmé. Vérifiez la commande avant de rescanner.'
                : error.message || 'Connexion interrompue. Vérifiez la commande avant de rescanner.';
        } finally {
            this.busy = false;
            if (this.workspace) this.workspace.panelBusy = false;
            this.workspace = null;
            this.submitTarget.disabled = !!this.complete;
        }
    }
}
