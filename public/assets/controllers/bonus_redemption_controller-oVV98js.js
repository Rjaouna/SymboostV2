import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['balance', 'selection', 'empty', 'summary', 'bundleCount', 'remaining', 'feedback', 'submit'];

    static values = {
        endpoint: String,
        csrfToken: String,
        balanceCents: Number,
    };

    connect() {
        this.items = new Map();
        this.busy = false;
        this.render();
    }

    add(event) {
        const button = event.currentTarget;
        const item = {
            id: Number(button.dataset.typeId),
            name: button.dataset.typeName,
            costCents: Number(button.dataset.bundleCostCents),
            quantity: 1,
        };

        if (!Number.isInteger(item.id) || item.id <= 0 || item.costCents <= 0) {
            this.showFeedback('Ce type de carte ne peut pas être utilisé avec les bonus.', true);
            return;
        }

        if (this.remainingCents() < item.costCents) {
            this.showFeedback(`Solde insuffisant pour ajouter ${item.name}.`, true);
            return;
        }

        const current = this.items.get(item.id);
        if (current) {
            current.quantity += 1;
        } else {
            this.items.set(item.id, item);
        }

        this.showFeedback('Chapelet ajouté à la sélection.');
        this.render();
    }

    adjust(event) {
        const button = event.target.closest('[data-bonus-action]');
        if (!button || this.busy) {
            return;
        }

        const item = this.items.get(Number(button.dataset.typeId));
        if (!item) {
            return;
        }

        if ('increase' === button.dataset.bonusAction) {
            if (this.remainingCents() < item.costCents) {
                this.showFeedback('Votre solde ne permet pas d’ajouter un chapelet supplémentaire.', true);
                return;
            }
            item.quantity += 1;
        }

        if ('decrease' === button.dataset.bonusAction) {
            if (item.quantity === 1) {
                this.items.delete(item.id);
            } else {
                item.quantity -= 1;
            }
        }

        this.render();
    }

    async submit() {
        if (this.busy || this.items.size === 0) {
            return;
        }

        this.setBusy(true);
        this.showFeedback('Validation de l’opération en cours…', false, true);

        try {
            const response = await safeFetch(this.endpointValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.csrfTokenValue,
                },
                body: JSON.stringify({
                    items: Array.from(this.items.values()).map(({ id, quantity, costCents }) => ({ typeId: id, quantity, expectedBundleCostCents: costCents })),
                }),
            });
            const payload = await parseJson(response);

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'L’opération n’a pas pu être validée.');
            }

            this.balanceCentsValue = Number(payload.balanceCents);
            this.items.clear();
            mutation({ source: 'bonus-redemption' });
            this.showFeedback(payload.message || 'Opération validée avec succès.');
            document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message: payload.message || 'Opération validée.' } }));
        } catch (error) {
            this.showFeedback(error.message || 'Une erreur est survenue lors de la validation.', true);
        } finally {
            this.setBusy(false);
            this.render();
        }
    }

    render() {
        const hasItems = this.items.size > 0;
        const totalBundles = Array.from(this.items.values()).reduce((total, item) => total + item.quantity, 0);

        this.selectionTarget.replaceChildren(...Array.from(this.items.values(), (item) => this.createSelectionItem(item)));
        this.emptyTarget.hidden = hasItems;
        this.summaryTarget.hidden = !hasItems;
        this.bundleCountTarget.textContent = String(totalBundles);
        this.remainingTarget.textContent = this.formatPoints(this.remainingCents());
        this.balanceTarget.textContent = this.formatPoints(this.balanceCentsValue);
        this.submitTarget.disabled = !hasItems || this.busy;

        this.element.querySelectorAll('[data-bundle-cost-cents]').forEach((button) => {
            button.disabled = this.busy || Number(button.dataset.bundleCostCents) > this.remainingCents();
            button.title = button.disabled && !this.busy ? 'Solde insuffisant pour ce chapelet' : '';
        });
    }

    createSelectionItem(item) {
        const row = document.createElement('article');
        row.className = 'sb-bonus-selection-item';

        const details = document.createElement('div');
        const title = document.createElement('strong');
        title.textContent = item.name;
        const cost = document.createElement('span');
        cost.textContent = `${this.formatPoints(item.costCents)} par chapelet`;
        details.append(title, cost);

        const controls = document.createElement('div');
        controls.className = 'sb-quantity-control';
        controls.setAttribute('aria-label', `Quantité pour ${item.name}`);
        controls.append(
            this.createQuantityButton('decrease', item.id, 'Retirer un chapelet', '−'),
            Object.assign(document.createElement('strong'), { textContent: String(item.quantity) }),
            this.createQuantityButton('increase', item.id, 'Ajouter un chapelet', '+'),
        );

        row.append(details, controls);
        return row;
    }

    createQuantityButton(action, typeId, label, symbol) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-secondary btn-sm';
        button.dataset.bonusAction = action;
        button.dataset.typeId = String(typeId);
        button.setAttribute('aria-label', label);
        button.title = label;

        button.textContent = symbol;
        return button;
    }

    remainingCents() {
        const selectedCost = Array.from(this.items.values()).reduce(
            (total, item) => total + (item.costCents * item.quantity),
            0,
        );

        return this.balanceCentsValue - selectedCost;
    }

    setBusy(busy) {
        this.busy = busy;
        this.element.setAttribute('aria-busy', String(busy));
    }

    showFeedback(message, isError = false, pending = false) {
        this.feedbackTarget.textContent = isError ? userErrorMessage(message, 'La validation n’a pas pu être confirmée. Vérifiez son résultat avant de réessayer.') : message;
        this.feedbackTarget.classList.toggle('is-error', isError);
        this.feedbackTarget.classList.toggle('is-success', !isError && !pending);
        this.feedbackTarget.classList.toggle('is-pending', pending);
        this.feedbackTarget.hidden = !message;
    }

    formatPoints(cents) {
        return `${new Intl.NumberFormat('fr-FR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(cents / 100)} points`;
    }
}
