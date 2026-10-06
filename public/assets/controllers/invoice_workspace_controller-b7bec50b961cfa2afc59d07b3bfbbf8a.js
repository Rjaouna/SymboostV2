import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['invoice', 'credit', 'pending', 'paid', 'modalContent'];
    static values = { modalUrl: String };

    connect() {
        this.filter = (settings, _data, index) => this.matches(settings, index);

        window.setTimeout(() => {
            const filters = window.jQuery?.fn?.dataTable?.ext.search;
            if (filters && !filters.includes(this.filter)) {
                filters.push(this.filter);
            }

            this.refresh();
        }, 0);
    }

    disconnect() {
        const filters = window.jQuery?.fn?.dataTable?.ext.search;
        const index = filters?.indexOf(this.filter);
        if (index >= 0) {
            filters.splice(index, 1);
        }
    }

    refresh() {
        const table = this.element.querySelector('#myDataTable');
        if (window.jQuery?.fn?.dataTable?.isDataTable(table)) {
            window.jQuery(table).DataTable().draw();
        }
    }

    matches(settings, index) {
        const table = this.element.querySelector('#myDataTable');
        if (settings.nTable !== table) {
            return true;
        }

        const row = settings.aoData[index]?.nTr;
        if (!row) {
            return true;
        }

        const document = row.dataset.invoiceDocument;
        const payment = row.dataset.invoicePayment;

        if (document === 'invoice' && !this.invoiceTarget.checked) {
            return false;
        }
        if (document === 'credit' && !this.creditTarget.checked) {
            return false;
        }

        return document === 'credit' || (payment === 'pending' ? this.pendingTarget.checked : this.paidTarget.checked);
    }

    async open(event) {
        event.preventDefault();

        const id = event.currentTarget.dataset.invoiceId;
        this.modalContentTarget.textContent = 'Chargement...';
        window.bootstrap?.Modal.getOrCreateInstance(this.element.querySelector('#invoiceWorkspaceModal'))?.show();

        try {
            const response = await fetch(this.modalUrlValue.replace('/0/modal', `/${id}/modal`));
            if (!response.ok) {
                throw new Error('Le document est indisponible.');
            }

            this.modalContentTarget.innerHTML = await response.text();
        } catch (error) {
            this.modalContentTarget.textContent = error.message;
        }
    }
}
