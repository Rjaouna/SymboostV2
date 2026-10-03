import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['password', 'toggle'];

    connect() {
        this.resetSubmittingState = this.resetSubmittingState.bind(this);
        document.addEventListener('turbo:before-cache', this.resetSubmittingState);
    }

    disconnect() {
        document.removeEventListener('turbo:before-cache', this.resetSubmittingState);
    }

    togglePassword() {
        if (!this.hasPasswordTarget) {
            return;
        }

        const isHidden = this.passwordTarget.type === 'password';
        this.passwordTarget.type = isHidden ? 'text' : 'password';

        if (this.hasToggleTarget) {
            this.toggleTarget.setAttribute('aria-label', isHidden ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
            this.toggleTarget.setAttribute('aria-pressed', String(isHidden));
            const icon = this.toggleTarget.querySelector('i');
            icon?.classList.toggle('bi-eye', !isHidden);
            icon?.classList.toggle('bi-eye-slash', isHidden);
        }

        this.passwordTarget.focus({ preventScroll: true });
    }

    resetSubmittingState() {
        this.element.querySelectorAll('[data-loading-label]').forEach((button) => {
            button.disabled = false;
        });
    }
}
