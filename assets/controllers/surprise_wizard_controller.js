import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';
import Swup from 'swup';
import { visit } from '@hotwired/turbo';

export default class extends Controller {
    static targets = ['form', 'feedback', 'resellers', 'confirmation', 'activation'];

    connect() {
        this.swup = new Swup({
            containers: ['#surprise-step'],
            linkSelector: 'a[data-surprise-step]',
            animationSelector: '.transition-surprise',
            animationScope: 'containers',
            cache: false,
            animateHistoryBrowsing: true,
        });
        this.swup.hooks.on('page:view', () => {
            this.confirm();
            this.element.querySelector('.sb-surprise-step-title')?.focus({ preventScroll: true });
        });
        this.confirm();
    }

    disconnect() { this.swup?.destroy(); }

    async save(event) {
        event.preventDefault();
        if (this.busy) return;
        const form = this.formTarget;
        const stay = event.submitter?.value === 'save';
        const buttons = [...form.querySelectorAll('button[type="submit"]')];
        this.busy = true;
        buttons.forEach((button) => { button.disabled = true; });
        this.feedbackTarget.classList.remove('is-error', 'is-success');
        this.feedbackTarget.textContent = 'Enregistrement…';
        try {
            const response = await safeFetch(form.action, {
                method: 'POST', body: new FormData(form),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Votre session a expiré. Actualisez la page.');
            const result = await parseJson(response);
            if (!response.ok || !result.success) throw new Error(result.message || 'Enregistrement impossible.');
            if (form.dataset.activation === 'true') {
                visit(result.url);
            } else if (stay && result.currentUrl === window.location.pathname) {
                form.elements.revision.value = result.revision;
                this.feedbackTarget.textContent = result.message;
                this.feedbackTarget.classList.add('is-success');
            } else {
                await this.swup.navigate(stay ? result.currentUrl : result.url);
            }
        } catch (error) {
            this.feedbackTarget.classList.add('is-error');
            this.feedbackTarget.textContent = userErrorMessage(error, 'La modification n’a pas pu être confirmée. Vérifiez son état avant de réessayer.');
        } finally {
            this.busy = false;
            buttons.forEach((button) => { button.disabled = false; });
            this.confirm();
        }
    }

    preset(event) { this.formTarget.elements.displayMinutes.value = event.target.value; }
    audience(event) { this.resellersTarget.hidden = event.target.value === 'all'; }
    confirm() {
        if (this.hasActivationTarget) this.activationTarget.disabled = this.busy || this.activationTarget.dataset.enabled !== 'true' || !this.confirmationTarget.checked;
    }
}
