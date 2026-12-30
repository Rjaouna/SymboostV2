import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['client', 'clientId', 'clientName', 'dialog', 'comment', 'recapDialog', 'recapContent'];
    open() {
        const option = this.clientTarget.selectedOptions[0];
        if (!option?.value) { this.clientTarget.reportValidity(); this.clientTarget.focus(); return; }
        this.clientIdTarget.value = option.value;
        this.clientNameTarget.textContent = option.textContent;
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
