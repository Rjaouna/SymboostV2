import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['formContainer', 'activeList'];

    async submit(event) {
        event.preventDefault();

        const form = event.currentTarget;
        const submitter = event.submitter || form.querySelector('[type="submit"]');
        if (submitter?.disabled) return;

        submitter?.setAttribute('disabled', 'disabled');
        form.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(form.action, {
                method: form.method || 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
            });
            const payload = await response.json().catch(() => ({}));

            if (payload.form_html) this.formContainerTarget.innerHTML = payload.form_html;
            if (payload.active_tournees_html) this.activeListTarget.innerHTML = payload.active_tournees_html;

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'La tournée n’a pas pu être créée.');
            }

            this.announce(payload.message || 'La tournée a été créée.');
        } catch (error) {
            this.announce(error.message || 'La tournée n’a pas pu être créée.', true);
        } finally {
            if (document.contains(form)) {
                form.removeAttribute('aria-busy');
                submitter?.removeAttribute('disabled');
            }
        }
    }

    announce(message, isError = false) {
        document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message, isError } }));
    }
}
