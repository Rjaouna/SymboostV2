import { Controller } from '@hotwired/stimulus';
import { safeFetch } from '../lib/error_state.js';
import { invalidateTableRow, mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static values = { invoiceId: Number };

    async submit(event) {
        event.preventDefault();
        if (this.busy) return;
        this.busy = true;

        const form = this.element;
        const submitter = event.submitter || form.querySelector('[type="submit"]');
        submitter?.setAttribute('disabled', 'disabled');
        form.setAttribute('aria-busy', 'true');

        try {
            const response = await safeFetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await parseJson(response);

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'La validation du paiement a échoué.');
            }

            const row = document.getElementById(`facture-row-${this.invoiceIdValue}`);
            if (row) row.dataset.invoicePayment = 'paid';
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
            invalidateTableRow(row);
            document.dispatchEvent(new CustomEvent('sb:invoice-paid'));
            mutation({ invoiceId: this.invoiceIdValue });
            this.announce(payload.message);
        } catch (error) {
            this.announce(error.message || 'Une erreur est survenue.', true);
            submitter?.removeAttribute('disabled');
        } finally {
            this.busy = false;
            submitter?.removeAttribute('disabled');
            form.removeAttribute('aria-busy');
        }
    }

    announce(message, isError = false) {
        document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message, isError } }));
    }
}
