import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['dialog', 'body', 'confirmation', 'confirmButton', 'closeButton', 'buttonLabel', 'cancelLabel', 'footerLabel', 'status', 'step'];
    static values = { url: String, enabled: Boolean };

    connect() {
        this.dialog = this.dialogTarget;
        this.updateConfirmationState();
    }

    disconnect() {
        this.beforeCache();
    }

    open(event) {
        if (this.busy || this.dialog.open) return;
        this.trigger = event?.currentTarget;
        this.resetPresentation();
        this.dialog.showModal();
        this.bodyTarget.scrollTop = 0;
        this.closeButtonTargets[0].focus({ preventScroll: true });
    }

    close() {
        if (!this.busy) this.dialog.close();
    }

    cancel(event) {
        // Escape must only dismiss this dialog, including inside the edit panel.
        event.preventDefault();
        event.stopPropagation();
        this.close();
    }

    restoreFocus() {
        if (this.trigger?.isConnected) this.trigger.focus({ preventScroll: true });
        this.trigger = null;
    }

    beforeCache() {
        this.trigger = null;
        if (this.dialog?.open) this.dialog.close();
    }

    updateConfirmationState() {
        this.confirmButtonTarget.disabled = !this.enabledValue || this.busy || this.done
            || this.confirmationTarget.value.trim().toUpperCase() !== 'VIDER';
    }

    async submit(event) {
        event.preventDefault();

        if (!this.enabledValue || this.busy || this.done || this.confirmationTarget.value.trim().toUpperCase() !== 'VIDER') {
            return;
        }

        // Capture the confirmation before disabling inputs during the request.
        const body = new FormData(event.currentTarget);
        this.setBusy(true);
        this.setStatus('Suppression en cours… Patientez jusqu’à la confirmation du résultat.', 'is-running');

        try {
            const response = await safeFetch(this.urlValue, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body,
            });
            const payload = await parseJson(response);

            if (!response.ok || !payload.success) {
                if (payload.failedStep) this.markFailedStep(payload.failedStep);
                throw new Error(payload.message || 'La remise à zéro a échoué.');
            }

            payload.steps.forEach((step) => this.markStep(step));
            this.done = true;
            this.setStatus(payload.message, 'is-success');
        } catch (error) {
            this.setStatus(userErrorMessage(error, 'La remise à zéro n’a pas pu être confirmée. Vérifiez le résultat avant de réessayer.'), 'is-error');
        } finally {
            this.setBusy(false);
        }
    }

    resetPresentation() {
        this.done = false;
        this.confirmationTarget.value = '';
        this.element.querySelectorAll('details').forEach((details) => { details.open = false; });
        this.stepTargets.forEach((step) => {
            step.classList.remove('is-complete', 'is-failed');
            step.querySelector('[data-database-reset-step-result]').textContent = 'En attente';
        });
        this.setStatus('', '');
        this.setBusy(false);
    }

    markFailedStep(key) {
        const step = this.stepTargets.find((item) => item.dataset.databaseResetStepKey === key);
        if (!step) return;
        step.classList.add('is-failed');
        step.querySelector('[data-database-reset-step-result]').textContent = 'Échec';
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
        this.busy = isBusy;
        this.confirmationTarget.disabled = !this.enabledValue || isBusy || this.done;
        this.closeButtonTargets.forEach((button) => { button.disabled = isBusy; });
        this.updateConfirmationState();
        this.confirmButtonTarget.classList.toggle('is-loading', isBusy);
        this.confirmButtonTarget.setAttribute('aria-busy', String(isBusy));
        this.buttonLabelTarget.textContent = isBusy ? 'Suppression en cours…' : this.done ? 'Données supprimées' : 'Supprimer les données';
        this.cancelLabelTarget.textContent = this.done ? 'Fermer' : 'Annuler';
        this.footerLabelTarget.textContent = isBusy ? 'Suppression en cours' : this.done ? 'Opération terminée' : 'Confirmation requise';
    }

    setStatus(message, state) {
        this.statusTarget.textContent = message;
        this.statusTarget.className = `sb-reset-status ${state}`.trim();
        this.statusTarget.hidden = !message;
        if (message && this.dialog.open) this.statusTarget.scrollIntoView({ block: 'nearest' });
    }
}
