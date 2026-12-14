import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'button', 'icon'];

    toggle() {
        const visible = this.inputTarget.type === 'password';
        this.inputTarget.type = visible ? 'text' : 'password';

        const label = visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe';
        this.buttonTarget.setAttribute('aria-label', label);
        this.buttonTarget.setAttribute('title', label);
        this.buttonTarget.setAttribute('aria-pressed', String(visible));
        this.iconTarget.className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
    }
}
