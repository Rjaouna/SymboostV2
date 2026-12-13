import { Controller } from '@hotwired/stimulus';
import { safeFetch } from '../lib/error_state.js';
import { initializeContent, mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['formContainer', 'activeList'];

    async submit(event) {
        event.preventDefault();
        if (this.busy) return;

        const form = event.currentTarget;
        const submitter = event.submitter || form.querySelector('button:not([type]), [type="submit"]');
        if (submitter?.disabled) return;
        this.busy = true;

        submitter?.setAttribute('disabled', 'disabled');
        form.setAttribute('aria-busy', 'true');

        try {
            const response = await safeFetch(form.action, {
                method: form.method || 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
            });
            const payload = await parseJson(response);

            if (payload.form_html) this.formContainerTarget.innerHTML = payload.form_html;
            if (payload.active_tournees_html) this.activeListTarget.innerHTML = payload.active_tournees_html;
            initializeContent(this.element);

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'La tournée n’a pas pu être créée.');
            }

            this.announce(payload.message || 'La tournée a été créée.');
            mutation({ source: 'tournee-creation' });
            const workspace = window.__symBoostAsyncWorkspace;
            if (workspace?.content?.contains(this.element)) {
                workspace.dirty = Boolean(workspace.content.querySelector('form[data-sb-dirty]'));
                await workspace.refresh(workspace.originUrl, 'tour-management');
            }
        } catch (error) {
            this.announce(error.message || 'La tournée n’a pas pu être créée.', true);
        } finally {
            this.busy = false;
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
