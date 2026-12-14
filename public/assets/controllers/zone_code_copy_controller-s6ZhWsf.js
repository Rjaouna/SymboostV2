import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = { value: String };
    static targets = ['icon', 'status'];

    async copy() {
        const code = this.valueValue.trim();
        if (!code) return;

        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(code);
            } else {
                const field = document.createElement('textarea');
                field.value = code;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                const copied = document.execCommand('copy');
                field.remove();
                if (!copied) throw new Error('Clipboard unavailable');
            }

            this.statusTarget.textContent = 'Code copié.';
            this.element.closest('details')?.removeAttribute('open');
            this.iconTarget.classList.remove('bi-copy');
            this.iconTarget.classList.add('bi-check2');
            window.setTimeout(() => {
                if (this.element.isConnected) {
                    this.iconTarget.classList.remove('bi-check2');
                    this.iconTarget.classList.add('bi-copy');
                    this.statusTarget.textContent = '';
                }
            }, 1800);
        } catch {
            this.statusTarget.textContent = 'Copie impossible dans ce navigateur.';
        }
    }
}
