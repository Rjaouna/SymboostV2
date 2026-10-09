import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['modal', 'modalTitle', 'modalMessage'];

    showEmpty(event) {
        const trigger = event.currentTarget;
        const customTitle = trigger.dataset.stockQuantityTitle;
        const customMessage = trigger.dataset.stockQuantityMessage;

        if (customTitle && customMessage) {
            this.modalTitleTarget.textContent = customTitle;
            this.modalMessageTarget.textContent = customMessage;
            this.openModal();
            return;
        }

        const availability = trigger.dataset.stockQuantityAvailability;
        const selection = trigger.dataset.stockQuantitySelection;
        const label = availability === 'reserved' ? 'réservée ou vendue' : 'disponible';

        this.modalTitleTarget.textContent = `Aucune carte ${label}`;
        this.modalMessageTarget.textContent = `Il n’y a aucune carte ${label} pour ${selection}.`;

        this.openModal();
    }

    openModal() {
        if (window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(this.modalTarget).show();
            return;
        }

        window.alert(this.modalMessageTarget.textContent);
    }
}
