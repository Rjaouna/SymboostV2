import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        this.showAfterDelay = this.showAfterDelay.bind(this);
        this.hide = this.hide.bind(this);
        this.handleError = this.handleError.bind(this);

        document.addEventListener('turbo:before-visit', this.showAfterDelay);
        document.addEventListener('turbo:load', this.hide);
        document.addEventListener('turbo:render', this.hide);
        document.addEventListener('turbo:fetch-request-error', this.handleError);
    }

    disconnect() {
        window.clearTimeout(this.delayId);
        document.removeEventListener('turbo:before-visit', this.showAfterDelay);
        document.removeEventListener('turbo:load', this.hide);
        document.removeEventListener('turbo:render', this.hide);
        document.removeEventListener('turbo:fetch-request-error', this.handleError);
    }

    showAfterDelay() {
        window.clearTimeout(this.delayId);
        this.delayId = window.setTimeout(() => {
            this.element.hidden = false;
            requestAnimationFrame(() => this.element.classList.add('is-visible'));
        }, 140);
    }

    hide() {
        window.clearTimeout(this.delayId);
        this.element.classList.remove('is-visible');
        window.setTimeout(() => { this.element.hidden = true; }, 160);
    }

    handleError() {
        this.hide();
        document.dispatchEvent(new CustomEvent('sb:ajax-feedback', {
            detail: { message: 'La page n’a pas pu être chargée. Vous pouvez réessayer.', isError: true },
        }));
    }
}
