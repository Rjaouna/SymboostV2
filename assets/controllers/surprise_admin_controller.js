import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['feedback'];

    async action(event) {
        event.preventDefault();
        if (this.busy) return;
        const form = event.target;
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
        this.busy = true;
        const button = form.querySelector('button');
        button.disabled = true;
        this.feedbackTarget.textContent = '';
        try {
            const response = await safeFetch(form.action, {
                method: 'POST', body: new FormData(form),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Votre session a expiré. Actualisez la page.');
            const result = await parseJson(response);
            if (!response.ok || !result.success) throw new Error(result.message || 'Action impossible.');
            const page = await safeFetch(window.location.href, { headers: { Accept: 'text/html' } });
            if (!page.ok) throw new Error('Action enregistrée. Actualisez la page pour voir son nouveau statut.');
            const document = new DOMParser().parseFromString(await page.text(), 'text/html');
            const replacement = document.getElementById('surprise-campaign-workspace');
            if (!replacement) throw new Error('Action enregistrée. Actualisez la page pour voir son nouveau statut.');
            this.element.replaceWith(replacement);
            window.document.dispatchEvent(new CustomEvent('sb:initialize-data-tables'));
        } catch (error) {
            this.feedbackTarget.textContent = userErrorMessage(error, 'L’action n’a pas pu être confirmée. Actualisez son état avant de réessayer.');
        } finally {
            this.busy = false;
            button.disabled = false;
        }
    }
}
