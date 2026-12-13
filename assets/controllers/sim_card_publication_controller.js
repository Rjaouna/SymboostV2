import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    async submit(event) {
        event.preventDefault();
        if (this.busy) return;
        this.busy = true;

        const submitter = event.submitter || this.element.querySelector('[type="submit"]');
        submitter?.setAttribute('disabled', 'disabled');
        this.element.setAttribute('aria-busy', 'true');
        const dashboard = this.createDashboard();
        document.body.append(dashboard.element);
        dashboard.element.showModal();
        let closed = false;
        const close = async () => {
            if (closed) return;
            closed = true;
            dashboard.element.close();
            dashboard.element.remove();
            submitter?.removeAttribute('disabled');
            try { await window.__symBoostAsyncWorkspace?.refresh(); }
            catch { document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message: 'La publication est terminée mais le stock n’a pas pu être actualisé.', isError: true } })); }
            mutation({ stock: true });
        };
        dashboard.closeButton.addEventListener('click', () => void close(), { once: true });
        dashboard.element.addEventListener('cancel', (event) => {
            event.preventDefault();
            if (!this.busy) void close();
        });

        try {
            this.setStage(dashboard, 1);
            const response = await safeFetch(this.element.action, {
                method: this.element.method || 'POST',
                body: new FormData(this.element),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await parseJson(response);

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'La synchronisation n’a pas pu être effectuée.');
            }

            this.setStage(dashboard, 3);
            dashboard.published.textContent = String(payload.publishedCards || 0);
            dashboard.reconciled.textContent = String(payload.reconciledCards || 0);
            dashboard.total.textContent = String(payload.processedCards || 0);
            dashboard.message.textContent = payload.message || 'Synchronisation terminée.';
            dashboard.element.classList.add('is-complete');
            dashboard.closeButton.hidden = false;
            document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message: dashboard.message.textContent } }));
        } catch (error) {
            dashboard.message.textContent = userErrorMessage(error, 'La synchronisation n’a pas pu être confirmée. Vérifiez le résultat avant de la relancer.');
            dashboard.element.classList.add('is-error');
            dashboard.closeButton.hidden = false;
            submitter?.removeAttribute('disabled');
            document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message: dashboard.message.textContent, isError: true } }));
        } finally {
            this.busy = false;
            this.element.removeAttribute('aria-busy');
            dashboard.closeButton.focus();
        }
    }

    createDashboard() {
        const element = document.createElement('dialog');
        element.className = 'sb-publication-overlay';
        element.setAttribute('role', 'dialog');
        element.setAttribute('aria-modal', 'true');
        element.setAttribute('aria-label', 'Synchronisation du stock');
        element.innerHTML = `
            <div class="sb-publication-dashboard">
                <div class="sb-publication-heading">
                    <span class="sb-publication-icon"><i class="bi bi-arrow-repeat" aria-hidden="true"></i></span>
                    <div><span class="sb-page-eyebrow">Synchronisation</span><h2>Publication du stock</h2></div>
                </div>
                <p class="sb-publication-copy">Les cartes de préproduction sont contrôlées puis publiées dans le stock de production.</p>
                <ol class="sb-publication-stages" aria-live="polite">
                    <li data-stage="1"><i class="bi bi-database-check" aria-hidden="true"></i><span>Préparation du transfert</span></li>
                    <li data-stage="2"><i class="bi bi-shield-check" aria-hidden="true"></i><span>Contrôle des numéros de série</span></li>
                    <li data-stage="3"><i class="bi bi-cloud-check" aria-hidden="true"></i><span>Publication en production</span></li>
                </ol>
                <div class="sb-publication-progress" aria-hidden="true"><span></span></div>
                <dl class="sb-publication-metrics">
                    <div><dt>Publiées</dt><dd data-metric="published">0</dd></div>
                    <div><dt>Rapprochées</dt><dd data-metric="reconciled">0</dd></div>
                    <div><dt>Traitées</dt><dd data-metric="total">0</dd></div>
                </dl>
                <p class="sb-publication-message" role="status" aria-live="assertive">Préparation de la synchronisation…</p>
                <button type="button" class="btn btn-primary sb-publication-close" hidden>Fermer et actualiser le stock</button>
            </div>`;

        return {
            element,
            published: element.querySelector('[data-metric="published"]'),
            reconciled: element.querySelector('[data-metric="reconciled"]'),
            total: element.querySelector('[data-metric="total"]'),
            message: element.querySelector('.sb-publication-message'),
            closeButton: element.querySelector('.sb-publication-close'),
        };
    }

    setStage(dashboard, stage) {
        dashboard.element.dataset.stage = String(stage);
        const messages = [
            'Préparation de la synchronisation…',
            'Vérification des séries et des chapelets…',
            'Publication terminée, le stock est à jour.',
        ];
        dashboard.message.textContent = messages[stage - 1];
    }
}
