import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'icon', 'status', 'toggle'];
    static values = {
        confirmation: String,
        name: String,
    };

    connect() {
        this.inputTargets.forEach((input) => {
            input.readOnly = true;
            input.setAttribute('aria-readonly', 'true');
        });
        this.sync(false);
    }

    toggle() {
        const unlocked = !this.inputTargets.some((input) => input.readOnly);

        if (!unlocked && !window.confirm(this.confirmationValue)) {
            return;
        }

        this.inputTargets.forEach((input) => {
            input.readOnly = unlocked;
            input.setAttribute('aria-readonly', unlocked ? 'true' : 'false');
        });
        this.sync(!unlocked);

        if (!unlocked) {
            this.inputTargets[0]?.focus();
        }
    }

    sync(unlocked) {
        const name = this.hasNameValue ? this.nameValue : 'les informations';

        this.element.classList.toggle('is-unlocked', unlocked);
        this.toggleTarget.setAttribute('aria-pressed', unlocked ? 'true' : 'false');
        this.toggleTarget.setAttribute(
            'aria-label',
            unlocked ? `Verrouiller ${name}` : `Modifier ${name}`,
        );
        this.toggleTarget.setAttribute(
            'title',
            unlocked ? `Verrouiller ${name}` : `Modifier ${name}`,
        );
        this.iconTarget.className = unlocked ? 'bi bi-lock' : 'bi bi-pencil';
        this.statusTarget.textContent = unlocked
            ? 'Modification autorisée jusqu’à l’enregistrement'
            : 'Informations officielles verrouillées';
    }
}
