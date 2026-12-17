import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['dialog', 'body', 'confirmation', 'confirmButton', 'closeButton', 'buttonLabel', 'cancelLabel', 'footerLabel', 'status', 'step', 'option', 'selectionCount', 'paymentWarning', 'paymentMessage'];
    static values = { url: String, previewUrl: String, enabled: Boolean };

    connect() {
        this.dialog = this.dialogTarget;
        this.selectionChanged();
    }

    disconnect() {
        this.beforeCache();
    }

    open(event) {
        if (this.busy || this.dialog.open) return;
        this.trigger = event?.currentTarget;
        this.resetPresentation();
        this.dialog.showModal();
        this.loadPaymentPreview();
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

    async loadPaymentPreview() {
        this.paymentBlocked = false;
        this.paymentWarningTarget.hidden = true;
        const request = Symbol();
        this.previewRequest = request;
        try {
            const response = await safeFetch(this.previewUrlValue, { headers: { Accept: 'application/json' } });
            const data = await parseJson(response);
            if (this.previewRequest !== request || !this.dialog.open || !response.ok || !data.success) return;
            this.paymentBlocked = data.pending > 0 || data.live > 0;
            this.paymentWarningTarget.hidden = !this.paymentBlocked;
            this.paymentMessageTarget.textContent = data.pending + ' paiement(s) en attente · ' + data.live + ' paiement(s) en mode réel. Les catégories qui les nécessitent restent bloquées.';
            this.updateConfirmationState();
        } catch {
            // The server still validates all payment constraints on submission.
        }
    }

    keepPayments() {
        if (!this.paymentBlocked) return;
        const options = new Map(this.optionTargets.map(option => [option.value, option]));
        const dependsOnPayments = (key, seen = new Set()) => {
            if (key === 'payments') return true;
            if (seen.has(key) || !options.has(key)) return false;
            seen.add(key);
            return JSON.parse(options.get(key).dataset.dependencies).some(child => dependsOnPayments(child, seen));
        };
        this.manualSelection = new Set([...this.manualSelection].filter(key => !dependsOnPayments(key)));
        this.selectionChanged();
        this.confirmationTarget.value = '';
        this.updateConfirmationState();
        this.setStatus('Sélection adaptée. Vérifiez les catégories restantes avant de confirmer.', '');
    }

    selectionChanged(event) {
        if (!this.manualSelection) {
            this.manualSelection = new Set(this.optionTargets.filter(option => option.checked).map(option => option.value));
        }
        if (event?.target?.value) {
            if (event.target.checked) this.manualSelection.add(event.target.value);
            else this.manualSelection.delete(event.target.value);
        }
        const options = new Map(this.optionTargets.map(option => [option.value, option]));
        const required = new Set();
        const visited = new Set();
        const visit = key => {
            if (visited.has(key)) return;
            visited.add(key);
            const option = options.get(key);
            if (!option) return;
            JSON.parse(option.dataset.dependencies).forEach(child => {
                required.add(child);
                visit(child);
            });
        };
        this.manualSelection.forEach(visit);
        this.optionTargets.forEach(option => {
            option.checked = visited.has(option.value);
            option.disabled = !this.enabledValue || required.has(option.value);
            option.closest('label').querySelector('[data-dependency-note]').hidden = !required.has(option.value);
        });
        const count = this.optionTargets.filter(option => option.checked).length;
        if (this.hasSelectionCountTarget) this.selectionCountTarget.textContent = count + (count > 1 ? ' sélectionnés' : ' sélectionné');
        this.updateConfirmationState();
    }

    selectAll() {
        this.manualSelection = new Set(this.optionTargets.map(option => option.value));
        this.selectionChanged();
    }

    selectNone() {
        this.manualSelection = new Set();
        this.selectionChanged();
    }
    updateConfirmationState() {
        this.confirmButtonTarget.disabled = !this.enabledValue || this.busy || this.done
            || (this.paymentBlocked && this.optionTargets.some(option => option.value === 'payments' && option.checked))
            || !this.optionTargets.some(option => option.checked) || this.confirmationTarget.value.trim().toUpperCase() !== 'VIDER';
    }

    async submit(event) {
        event.preventDefault();

        if (!this.enabledValue || this.busy || this.done || this.confirmationTarget.value.trim().toUpperCase() !== 'VIDER') {
            return;
        }

        // Capture the confirmation before disabling inputs during the request.
        const body = new FormData(event.currentTarget);
        body.delete('selections[]');
        this.optionTargets.filter(option => option.checked).forEach(option => body.append('selections[]', option.value));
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
        this.selectionChanged();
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
        this.selectionChanged();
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
