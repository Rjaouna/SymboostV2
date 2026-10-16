import { Controller } from '@hotwired/stimulus';
import { mutation } from '../lib/async_ui.js';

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

            if (response.status < 200 || response.status >= 300 || !payload.success) {
                const details = Array.isArray(payload.errors) && payload.errors.length > 0
                    ? ` ${payload.errors.join(' ')}`
                    : '';
                throw new Error(`${payload.message || 'L importation a echoue.'}${details}`);
            }

            this.formTarget.reset();
            mutation({ source: 'sim-card-import' });
            this.setProgress(100, 'Importation terminee.');
            this.showFeedback(payload.message || 'Importation réussie.', false);
            document.dispatchEvent(new CustomEvent('sb:ajax-feedback', {
                detail: { message: payload.message || 'Importation réussie.' },
            }));
        } catch (error) {
            this.showFeedback(error.message || 'Une erreur est survenue lors de l importation.', true);
        } finally {
            this.setBusy(false);
        }
    }

    sendFormData() {
        return new Promise((resolve, reject) => {
            const request = new XMLHttpRequest();
            request.open(this.formTarget.method || 'POST', this.formTarget.action);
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
                    reject(new Error('La reponse du serveur est invalide.'));
                    return;
                }

                resolve({ response: request, payload });
            });

            request.addEventListener('error', () => reject(new Error('Le transfert du fichier a echoue.')));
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
        this.feedbackTarget.textContent = message;
        this.feedbackTarget.classList.toggle('alert-danger', isError);
        this.feedbackTarget.classList.toggle('alert-success', !isError);
        this.feedbackTarget.classList.remove('alert-info');
        this.feedbackTarget.hidden = false;
    }
}
