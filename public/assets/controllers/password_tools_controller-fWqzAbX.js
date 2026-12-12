import { Controller } from '@hotwired/stimulus';

// Rejection sampling keeps every choice uniform; passwords stay in the form only.
export function securePassword(crypto) {
    const groups = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#$%&*+-=?'];
    const alphabet = groups.join('');
    const random = (max) => {
        const values = new Uint32Array(1);
        const limit = Math.floor(0x100000000 / max) * max;
        do { crypto.getRandomValues(values); } while (values[0] >= limit);
        return values[0] % max;
    };
    const characters = groups.map((group) => group[random(group.length)]);
    while (characters.length < 24) characters.push(alphabet[random(alphabet.length)]);
    for (let index = characters.length - 1; index > 0; --index) {
        const other = random(index + 1);
        [characters[index], characters[other]] = [characters[other], characters[index]];
    }
    return characters.join('');
}

export default class extends Controller {
    static targets = ['password', 'confirmation', 'copy', 'toggle', 'visibilityIcon', 'status'];

    connect() { this.changed(); }

    generate() {
        if (this.element.getAttribute('aria-busy') === 'true') return;
        try {
            const value = securePassword(window.crypto);
            this.passwordTarget.value = value;
            this.confirmationTarget.value = value;
            this.passwordTarget.dispatchEvent(new Event('input', {bubbles: true}));
            this.confirmationTarget.dispatchEvent(new Event('input', {bubbles: true}));
            this.changed();
            this.statusTarget.textContent = 'Mot de passe généré. Copiez-le avant de valider.';
        } catch {
            this.statusTarget.textContent = 'La génération est indisponible. Saisissez votre mot de passe.';
        }
    }

    changed() {
        this.copyTarget.disabled = !this.passwordTarget.value;
        this.statusTarget.textContent = '';
    }

    async copy() {
        const value = this.passwordTarget.value;
        if (!value) return;
        try {
            await navigator.clipboard.writeText(value);
            this.statusTarget.textContent = 'Mot de passe copié.';
        } catch {
            this.statusTarget.textContent = 'Copie non autorisée. Affichez le mot de passe pour le copier manuellement.';
        }
    }

    toggle() {
        const show = this.passwordTarget.type === 'password';
        this.passwordTarget.type = show ? 'text' : 'password';
        this.confirmationTarget.type = show ? 'text' : 'password';
        const label = show ? 'Masquer le mot de passe' : 'Afficher le mot de passe';
        this.toggleTarget.setAttribute('aria-label', label);
        this.toggleTarget.setAttribute('title', label);
        this.toggleTarget.setAttribute('aria-pressed', String(show));
        this.visibilityIconTarget.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    }
}
