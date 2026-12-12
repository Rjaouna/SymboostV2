import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'icon', 'status', 'toggle'];
    static values = {
        confirmation: String,
    };

    connect() {
        this.inputTarget.readOnly = true;
        this.sync(false);
    }

    toggle() {
        if (this.inputTarget.readOnly) {
            const message = this.hasConfirmationValue
                ? this.confirmationValue
                : 'Ce champ est sensible. Confirmez-vous sa modification ?';

            if (!window.confirm(message)) {
                return;
            }

            this.inputTarget.readOnly = false;
            this.sync(true);
            this.inputTarget.focus();
            this.inputTarget.select();

            return;
        }

        this.inputTarget.readOnly = true;
        this.sync(false);
    }

    sync(unlocked) {
        this.element.classList.toggle('is-unlocked', unlocked);
        this.toggleTarget.setAttribute('aria-pressed', unlocked ? 'true' : 'false');
        this.toggleTarget.setAttribute(
            'aria-label',
            unlocked ? 'Verrouiller le code client' : 'Modifier le code client',
        );
        this.toggleTarget.setAttribute(
            'title',
            unlocked ? 'Verrouiller le code client' : 'Modifier le code client',
        );
        this.iconTarget.className = unlocked ? 'bi bi-lock' : 'bi bi-pencil';
        this.statusTarget.textContent = unlocked
            ? 'Modification autorisée jusqu’à l’enregistrement'
            : 'Champ sensible verrouillé';
    }
}
