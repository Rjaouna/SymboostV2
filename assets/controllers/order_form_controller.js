import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['type', 'quantity', 'submit', 'availability', 'cards', 'total'];
    static values = { cardsPerBundle: Number };

    connect() {
        this.update();
    }

    update() {
        const option = this.typeTarget.selectedOptions[0];
        const remaining = Number(option?.dataset.remaining || 0);
        const hasType = Boolean(this.typeTarget.value) && remaining > 0;

        this.quantityTarget.disabled = !hasType;
        this.quantityTarget.max = hasType ? String(remaining) : '';

        if (!hasType) {
            this.quantityTarget.value = '';
            this.availabilityTarget.textContent = this.typeTarget.value
                ? 'Quota épuisé'
                : 'Sélectionnez un type';
        } else {
            const suffix = remaining > 1 ? 's' : '';
            this.availabilityTarget.textContent = `${remaining} chapelet${suffix}`;
        }

        this.updateSummary();
    }

    updateSummary() {
        const option = this.typeTarget.selectedOptions[0];
        const remaining = Number(option?.dataset.remaining || 0);
        const quantity = Number(this.quantityTarget.value || 0);
        const price = Number(option?.dataset.price || 0);
        const valid = Boolean(this.typeTarget.value)
            && Number.isInteger(quantity)
            && quantity >= 1
            && quantity <= remaining;
        const cards = valid ? quantity * this.cardsPerBundleValue : 0;

        this.cardsTarget.textContent = String(cards);
        this.totalTarget.textContent = new Intl.NumberFormat('fr-FR', {
            style: 'currency',
            currency: 'EUR',
        }).format(cards * price);
        this.submitTarget.disabled = !valid;
    }
}
