import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['clientId', 'clientName', 'dialog', 'comment', 'recapDialog', 'recapContent'];
    openClient(event) {
        const { clientId, clientName } = event.currentTarget.dataset;
        if (!clientId) return;
        this.dialogTarget.querySelector('form').reset();
        this.commentTarget.required = false;
        this.clientIdTarget.value = clientId;
        this.clientNameTarget.textContent = clientName;
        this.dialogTarget.showModal();
    }
    reason(event) {
        this.commentTarget.required = event.target.value === 'autre';
    }
    cancel() { this.dialogTarget.close(); }
    async recap(event) {
        this.recapDialogTarget.showModal();
        this.recapContentTarget.textContent = 'Chargement du récapitulatif…';
        try {
            const response = await fetch(event.currentTarget.dataset.recapUrl, { credentials: 'same-origin', headers: { Accept: 'text/html' }, cache: 'no-store' });
            if (!response.ok || response.redirected) throw new Error();
            this.recapContentTarget.innerHTML = await response.text();
        } catch { this.recapContentTarget.textContent = 'Récapitulatif indisponible. Fermez puis réessayez.'; }
    }
    closeRecap() { this.recapDialogTarget.close(); }
}
