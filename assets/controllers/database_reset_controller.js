import { Controller } from '@hotwired/stimulus';
import { parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['confirmation', 'confirmButton', 'status', 'step'];
    static values = { url: String, enabled: Boolean };

    connect() {
        this.modal = this.element.querySelector('.modal');
        this.modalElement = this.modal && window.bootstrap?.Modal
            ? window.bootstrap.Modal.getOrCreateInstance(this.modal)
            : null;
        this.updateConfirmationState();
    }

    open() {
        this.resetPresentation();
        this.modalElement?.show();
    }

    updateConfirmationState() {
        this.confirmButtonTarget.disabled = !this.enabledValue || this.confirmationTarget.value.trim().toUpperCase() !== 'VIDER';
    }

    async submit(event) {
        event.preventDefault();

        if (!this.enabledValue || this.confirmButtonTarget.disabled) {
            return;
        }

        this.setBusy(true);
        this.setStatus('Nettoyage transactionnel en cours. La base sera conservée intacte si une étape échoue.', 'is-running');

        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: new FormData(event.currentTarget),
            });
            const payload = await parseJson(response);

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'La remise à zéro a échoué.');
            }

            payload.steps.forEach((step) => this.markStep(step));
            this.setStatus(payload.message, 'is-success');
            this.confirmationTarget.disabled = true;
        } catch (error) {
            this.setStatus(error.message || 'Une erreur système est survenue.', 'is-error');
            this.setBusy(false);
        }
    }

    resetPresentation() {
        this.confirmationTarget.value = '';
        this.confirmationTarget.disabled = !this.enabledValue;
        this.stepTargets.forEach((step) => {
            step.classList.remove('is-complete');
            step.querySelector('[data-database-reset-step-result]').textContent = 'En attente';
        });
        this.setStatus('Les éléments ci-dessous seront traités dans une seule transaction.', '');
        this.setBusy(false);
    }

    markStep(result) {
        const step = this.stepTargets.find((item) => item.dataset.databaseResetStepKey === result.key);

        if (!step) {
            return;
        }

        step.classList.add('is-complete');
        step.querySelector('[data-database-reset-step-result]').textContent = result.updated !== undefined
            ? `${result.updated} élément${result.updated > 1 ? 's' : ''} traité${result.updated > 1 ? 's' : ''}`
            : `${result.deleted} supprimé${result.deleted > 1 ? 's' : ''}`;
    }

    setBusy(isBusy) {
        this.confirmButtonTarget.disabled = !this.enabledValue || isBusy || this.confirmationTarget.value.trim().toUpperCase() !== 'VIDER';
        this.confirmButtonTarget.classList.toggle('is-loading', isBusy);
        this.confirmButtonTarget.setAttribute('aria-busy', String(isBusy));
    }

    setStatus(message, state) {
        this.statusTarget.textContent = message;
        this.statusTarget.className = `sb-reset-status ${state}`.trim();
    }
}
