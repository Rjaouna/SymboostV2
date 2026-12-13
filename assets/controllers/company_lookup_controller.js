import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';

export default class extends Controller {
    static targets = ['siret', 'button', 'status'];
    static values = { url: String };

    async lookup(event) {
        event.preventDefault();

        const siret = this.siretTarget.value.replace(/\D/g, '');

        if (siret.length !== 14) {
            this.setStatus('Saisissez un SIRET à 14 chiffres.', true);
            this.siretTarget.focus();
            return;
        }

        this.buttonTarget.disabled = true;
        this.buttonTarget.setAttribute('aria-busy', 'true');
        this.setStatus('Recherche en cours.');

        try {
            const response = await safeFetch(`${this.urlValue}?siret=${encodeURIComponent(siret)}`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const body = await response.text();
            let payload = {};

            try {
                payload = body ? JSON.parse(body) : {};
            } catch {
                if (!response.ok) {
                    throw new Error('Les informations de l’entreprise ne sont pas disponibles pour le moment.');
                }

                throw new Error('La réponse de recherche est invalide.');
            }

            if (!response.ok) {
                throw new Error(payload.error || 'La recherche de l’entreprise a échoué.');
            }

            Object.entries(payload.fields || {}).forEach(([fieldName, value]) => {
                if (typeof value !== 'string' || value === '') {
                    return;
                }

                const field = this.element.closest('form')?.querySelector(`[name="syma_business_config[${fieldName}]"]`);
                if (!field) {
                    return;
                }

                field.value = value;
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.dispatchEvent(new Event('change', { bubbles: true }));
            });

            this.setStatus(`${payload.company} a été trouvé. Les informations légales ont été mises à jour.`);
        } catch (error) {
            this.setStatus(error.message || 'Une erreur est survenue pendant la recherche.', true);
        } finally {
            this.buttonTarget.disabled = false;
            this.buttonTarget.removeAttribute('aria-busy');
        }
    }

    reset() {
        this.statusTarget.textContent = '';
        this.statusTarget.classList.remove('is-error', 'is-success');
    }

    setStatus(message, isError = false) {
        this.statusTarget.textContent = isError ? userErrorMessage(message, 'La recherche n’a pas pu être terminée.') : message;
        this.statusTarget.classList.toggle('is-error', isError);
        this.statusTarget.classList.toggle('is-success', !isError);
    }
}
