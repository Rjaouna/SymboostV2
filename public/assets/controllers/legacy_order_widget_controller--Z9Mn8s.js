import { Controller } from '@hotwired/stimulus';
import { renderErrorState, safeFetch } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['simType', 'quantity', 'submit', 'quotaEmpty', 'feedback'];

    disconnect() {
        this.requestController?.abort();
        this.connected = false;
    }

    async change() {
        this.requestController?.abort();
        this.quantityTarget.replaceChildren(this.placeholder());
        this.quantityTarget.disabled = true;
        this.submitTarget.disabled = true;
        this.quotaEmptyTarget.style.display = 'none';
        this.feedbackTarget.hidden = true;
        this.feedbackTarget.replaceChildren();

        if (!this.simTypeTarget.value || this.simTypeTarget.value === '0') return;

        try {
            await this.loadQuota();
        } catch (error) {
            if (error.name === 'AbortError' || !this.element.isConnected) return;
            renderErrorState(this.feedbackTarget, error, {
                variant: 'compact',
                onRetry: () => this.loadQuota(),
            });
            this.feedbackTarget.hidden = false;
        }
    }

    async loadQuota() {
        const type = this.simTypeTarget.value;
        if (!type || type === '0') return;
        this.requestController?.abort();
        const controller = new AbortController();
        this.requestController = controller;

        try {
            const response = await safeFetch('/api/user', {
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
                headers: { Accept: 'application/json' },
            });
            const data = await parseJson(response);
            if (!response.ok || !data?.quotas || typeof data.quotas !== 'object') {
                throw new Error(data?.message || 'Les informations de quota ne sont pas disponibles.');
            }

            const suffix = { cartesim05: '5', cartesim10: '10', cartesim15: '15', cartesim20: '20' }[type];
            if (!suffix) return;
            const quota = Number.parseInt(data.quotas[`sim${suffix}Quota`], 10);
            const usage = Number.parseInt(data[`sim${suffix}Usage`], 10);
            if (!Number.isFinite(quota) || !Number.isFinite(usage)) {
                throw new Error('Les informations de quota ne sont pas disponibles.');
            }

            const available = Math.max(0, quota - usage);
            const options = [this.placeholder()];
            for (let quantity = 1; quantity <= available; quantity += 1) {
                const option = document.createElement('option');
                option.value = String(quantity);
                option.textContent = `${quantity} Chapelet${quantity > 1 ? 's' : ''}`;
                options.push(option);
            }
            this.quantityTarget.replaceChildren(...options);
            this.quantityTarget.disabled = available <= 0;
            this.quotaEmptyTarget.style.display = available > 0 ? 'none' : 'block';
            this.feedbackTarget.replaceChildren();
            this.feedbackTarget.hidden = true;
            this.updateSubmit();
        } finally {
            if (this.requestController === controller) this.requestController = null;
        }
    }

    updateSubmit() {
        this.submitTarget.disabled = this.quantityTarget.disabled || !this.quantityTarget.value;
    }

    placeholder() {
        const option = document.createElement('option');
        option.value = '';
        option.textContent = 'Sélectionnez une quantité';
        option.selected = true;
        return option;
    }
}
