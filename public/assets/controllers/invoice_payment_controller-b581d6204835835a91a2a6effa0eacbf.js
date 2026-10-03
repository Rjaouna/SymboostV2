import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = { invoiceId: Number };

    async submit(event) {
        event.preventDefault();

        const form = this.element;
        const submitter = event.submitter || form.querySelector('[type="submit"]');
        submitter?.setAttribute('disabled', 'disabled');
        form.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await response.json();

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'La validation du paiement a échoué.');
            }

            const row = document.getElementById(`facture-row-${this.invoiceIdValue}`);
            const status = row?.querySelector('[data-invoice-payment-status]');
            status?.classList.remove('sb-status-warning');
            status?.classList.add('sb-status-success');
            if (status) {
                status.textContent = `Payé · ${payload.modePaiement}`;
            }
            const paymentDate = row?.querySelector('[data-invoice-payment-date]');
            if (paymentDate) {
                paymentDate.textContent = payload.paidAt ? `Réglée le ${payload.paidAt}` : 'Règlement enregistré';
            }
            row?.querySelector('[data-invoice-payment-trigger]')?.remove();
            window.bootstrap?.Modal.getInstance(form.closest('.modal'))?.hide();
            this.announce(payload.message);
        } catch (error) {
            this.announce(error.message || 'Une erreur est survenue.', true);
            submitter?.removeAttribute('disabled');
        } finally {
            form.removeAttribute('aria-busy');
        }
    }

    announce(message, isError = false) {
        document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message, isError } }));
    }
}
