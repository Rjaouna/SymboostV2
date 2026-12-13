import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { announce, confirmAction, invalidateTableRow, mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['form', 'button', 'icon', 'label', 'status', 'token', 'feedback'];

    static values = {
        active: Boolean,
        activateUrl: String,
        deactivateUrl: String,
        activateToken: String,
        deactivateToken: String,
    };

    async submit(event) {
        event.preventDefault();

        if (this.buttonTarget.disabled) {
            return;
        }

        const activating = !this.activeValue;
        const confirmation = activating
            ? 'Activer ce compte et envoyer un mot de passe temporaire par e-mail ?'
            : 'Désactiver ce compte ? Le revendeur ne pourra plus se connecter.';

        this.setBusy(true);

        try {
            if (!await confirmAction(confirmation)) return;
            const response = await safeFetch(this.formTarget.action, {
                method: 'POST',
                body: new FormData(this.formTarget),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await parseJson(response);

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'La mise à jour du compte a échoué.');
            }

            this.updateState(payload.active);
            this.feedbackTarget.textContent = payload.message;
            announce(payload.message || 'Le compte a été mis à jour.');
            invalidateTableRow(this.element.closest('tr'));
            mutation({ account: true });
        } catch (error) {
            this.feedbackTarget.textContent = userErrorMessage(error, 'La mise à jour du compte a échoué.');
            announce(this.feedbackTarget.textContent, true);
        } finally {
            this.setBusy(false);
        }
    }

    updateState(active) {
        this.activeValue = active;
        this.formTarget.action = active ? this.deactivateUrlValue : this.activateUrlValue;
        this.tokenTarget.value = active ? this.deactivateTokenValue : this.activateTokenValue;

        this.buttonTarget.classList.toggle('btn-success', active);
        this.buttonTarget.classList.toggle('btn-danger', !active);
        this.buttonTarget.title = active ? 'Désactiver le compte' : 'Activer le compte et envoyer les accès';
        this.buttonTarget.setAttribute('aria-label', active ? 'Désactiver le compte' : 'Activer le compte');

        this.iconTarget.className = `bi ${active ? 'bi-unlock-fill' : 'bi-lock-fill'}`;
        this.labelTarget.textContent = active ? 'Désactiver le compte' : 'Activer le compte';

        if (this.statusTarget.classList.contains('sb-table-metric')) {
            this.statusTarget.classList.toggle('is-positive', active);
            this.statusTarget.classList.toggle('is-attention', !active);
            this.statusTarget.querySelector('i').className = `bi ${active ? 'bi-unlock' : 'bi-lock'}`;
            this.statusTarget.querySelector('strong').textContent = active ? 'Accès actif' : 'À activer';
            this.statusTarget.querySelector('small').textContent = active ? 'Compte utilisable' : 'Accès non envoyé';

            return;
        }

        this.statusTarget.classList.toggle('sb-status-success', active);
        this.statusTarget.classList.toggle('sb-status-warning', !active);
        this.statusTarget.replaceChildren(this.statusIcon(active), document.createTextNode(active ? 'Actif' : 'À activer'));
    }

    setBusy(isBusy) {
        this.buttonTarget.disabled = isBusy;
        this.formTarget.setAttribute('aria-busy', isBusy ? 'true' : 'false');
    }

    statusIcon(active) {
        const icon = document.createElement('i');
        icon.className = `bi ${active ? 'bi-unlock-fill' : 'bi-lock-fill'} me-1`;
        icon.setAttribute('aria-hidden', 'true');

        return icon;
    }
}
