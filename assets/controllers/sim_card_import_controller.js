import { Controller } from '@hotwired/stimulus';
import { mutation } from '../lib/async_ui.js';
import { AppRequestError, httpRequestError, renderErrorState } from '../lib/error_state.js';

export default class extends Controller {
    static targets = ['form', 'feedback', 'progress', 'progressBar', 'progressLabel', 'progressValue', 'submit'];

    connect() {
        this.busy = false;
        this.defaultSubmitHtml = this.submitTarget.innerHTML;
    }

    async submit(event) {
        event.preventDefault();

        if (this.busy) {
            return;
        }

        this.setBusy(true);
        this.setProgress(5, 'Envoi du fichier...');
        this.showFeedback('Validation et importation du fichier en cours...');

        try {
            const { response, payload } = await this.sendFormData();

            if (!response.ok) {
                const details = Array.isArray(payload.errors) && payload.errors.length > 0
                    ? ` ${payload.errors.join(' ')}`
                    : '';
                const normalized = httpRequestError(response, payload, 'L’importation n’a pas pu être terminée.', { ambiguous: response.status >= 500 });
                throw new Error(`${normalized.message}${details}`);
            }
            if (!payload.success) {
                const details = Array.isArray(payload.errors) && payload.errors.length > 0
                    ? ` ${payload.errors.join(' ')}`
                    : '';
                throw new Error(`${payload.message || 'L’importation n’a pas pu être terminée.'}${details}`);
            }

            this.formTarget.reset();
            mutation({ source: 'sim-card-import' });
            this.setProgress(100, 'Importation terminee.');
            this.showFeedback(payload.message || 'Importation réussie.', false);
            document.dispatchEvent(new CustomEvent('sb:ajax-feedback', {
                detail: { message: payload.message || 'Importation réussie.' },
            }));
        } catch (error) {
            this.showFeedback(error, true);
        } finally {
            this.setBusy(false);
        }
    }

    sendFormData() {
        return new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            request.open(this.formTarget.method || 'POST', this.formTarget.action);
            request.timeout = 120000;
            request.setRequestHeader('Accept', 'application/json');
            request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

            request.upload.addEventListener('progress', (event) => {
                if (!event.lengthComputable) {
                    return;
                }

                // Reserve the final part for server-side validation and persistence.
                const percent = Math.min(75, Math.round((event.loaded / event.total) * 75));
                this.setProgress(percent, 'Envoi du fichier...');
            });

            request.upload.addEventListener('load', () => {
                this.setProgress(80, 'Validation des donnees...');
            });

            request.addEventListener('load', () => {
                let payload = {};

                try {
                    payload = JSON.parse(request.responseText || '{}');
                } catch {
                    reject(request.status >= 500
                        ? httpRequestError({ status: request.status }, null, 'L’importation n’a pas pu être confirmée.', { ambiguous: true })
                        : new Error('La réponse de l’importation est indisponible.'));
                    return;
                }

                resolve({ response: request, payload });
            });

            request.addEventListener('error', () => reject(new AppRequestError('Le résultat de l’importation n’a pas été confirmé. Vérifiez le stock avant de la relancer.', { code: 'NETWORK', ambiguous: true })));
            request.addEventListener('timeout', () => reject(new AppRequestError('Le résultat de l’importation n’a pas été confirmé. Vérifiez le stock avant de la relancer.', { code: 'TIMEOUT', ambiguous: true })));
            request.addEventListener('abort', () => reject(new AppRequestError('Le transfert a été interrompu. Vérifiez le résultat avant de relancer l’importation.', { code: 'NETWORK', ambiguous: true })));
            request.send(new FormData(this.formTarget));
        });
    }

    setBusy(busy) {
        this.busy = busy;
        this.element.setAttribute('aria-busy', String(busy));
        this.submitTarget.disabled = busy;
        this.submitTarget.innerHTML = busy
            ? '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Importation en cours...'
            : this.defaultSubmitHtml;
    }

    setProgress(percent, label) {
        const normalizedPercent = Math.max(0, Math.min(100, Math.round(percent)));
        this.progressTarget.hidden = false;
        this.progressBarTarget.style.width = `${normalizedPercent}%`;
        this.progressBarTarget.setAttribute('aria-valuenow', String(normalizedPercent));
        this.progressLabelTarget.textContent = label;
        this.progressValueTarget.textContent = `${normalizedPercent} %`;
    }

    showFeedback(message, isError = false) {
        if (isError) {
            this.feedbackTarget.className = 'app-error-host';
            this.feedbackTarget.hidden = false;
            renderErrorState(this.feedbackTarget, message, { variant: 'compact' });
            return;
        }
        this.feedbackTarget.textContent = message;
        this.feedbackTarget.className = 'alert alert-success mb-3 app-alert app-alert-success';
        this.feedbackTarget.hidden = false;
    }
}
