import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['group'];

    connect() {
        this.table = this.element.querySelector('#delivery-clients');
        this.draw = (_event, settings) => {
            const first = this.element.querySelector('.sb-delivery-group');
            if (first && (settings.oPreviousSearch?.sSearch || !this.element.querySelector('.sb-delivery-group[open]'))) first.open = true;
        };
        window.jQuery?.(this.table)?.on('draw.dt.deliveryList', this.draw);
    }

    disconnect() { window.jQuery?.(this.table)?.off('.deliveryList'); }

    selectAll(event) {
        const group = event.target.closest('.sb-delivery-group');
        group.querySelectorAll('[data-delivery-order]').forEach((input) => { input.checked = event.target.checked; });
        this.update(group);
    }

    select(event) { this.update(event.target.closest('.sb-delivery-group')); }

    update(group) {
        const inputs = [...group.querySelectorAll('[data-delivery-order]')];
        const selected = inputs.filter((input) => input.checked);
        const all = group.querySelector('[data-delivery-select-all]');
        all.checked = selected.length === inputs.length;
        all.indeterminate = selected.length > 0 && selected.length < inputs.length;
        inputs.forEach((input) => input.closest('[data-delivery-order-row]').classList.toggle('is-selected', input.checked));
        group.querySelector('[data-delivery-selection]').hidden = selected.length === 0;
        group.querySelector('[data-delivery-selection-count]').textContent = `${selected.length} commande${selected.length > 1 ? 's' : ''} sélectionnée${selected.length > 1 ? 's' : ''}`;
        const url = new URL(group.dataset.scanUrl, window.location.origin);
        selected.forEach((input) => url.searchParams.append('orders[]', input.value));
        group.querySelector('[data-delivery-selection-link]').href = url.toString();
    }
}
