import { Controller } from '@hotwired/stimulus';
import { renderErrorState, safeFetch } from '../lib/error_state.js';
import { captureTables, disposeUi, initializeContent, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['invoice', 'credit', 'pending', 'paid', 'modalContent', 'summary', 'tableContainer'];
    static values = {
        modalUrl: String,
        listUrl: String,
        generateUrl: String,
        generateCsrfToken: String,
        navigation: Boolean,
    };

    connect() {
        this.handlePayment = () => void this.reloadList().catch((error) => { if (error.name !== 'AbortError') this.announce(error.message, true); });
        document.addEventListener('sb:invoice-paid', this.handlePayment);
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
        document.removeEventListener('sb:invoice-paid', this.handlePayment);
        this.openController?.abort();
        this.listController?.abort();
        const filters = window.jQuery?.fn?.dataTable?.ext.search;
        const index = filters?.indexOf(this.filter);
        if (index >= 0) {
            filters.splice(index, 1);
        }
    }

    refresh() {
        const table = this.element.querySelector('#myDataTable');
        if (window.jQuery?.fn?.dataTable?.isDataTable(table)) {
            window.jQuery(table).DataTable().draw(false);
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
        return this.loadInvoice(id);
    }

    async loadInvoice(id) {
        this.openController?.abort();
        const controller = new AbortController();
        this.openController = controller;
        this.modalContentTarget.textContent = 'Chargement...';
        window.bootstrap?.Modal.getOrCreateInstance(this.element.querySelector('#invoiceWorkspaceModal'))?.show();

        try {
            const response = await safeFetch(this.modalUrlValue.replace('/0/modal', `/${id}/modal`), { signal: controller.signal });
            if (!response.ok || response.redirected) {
                throw new Error('Le document est indisponible.');
            }

            const html = await response.text();
            if (this.openController !== controller) return;
            this.modalContentTarget.innerHTML = html;
            initializeContent(this.modalContentTarget);
        } catch (error) {
            if (error.name === 'AbortError') return;
            renderErrorState(this.modalContentTarget, error, {
                variant: 'block',
                onRetry: () => this.loadInvoice(id),
            });
        }
    }

    async generate(event) {
        event.preventDefault();

        const button = event.currentTarget;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');

        try {
            const response = await safeFetch(this.generateUrlValue, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.generateCsrfTokenValue,
                },
            });
            const payload = await parseJson(response);

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'La génération des factures a échoué.');
            }

            await this.reloadList();
            this.announce(payload.message);
        } catch (error) {
            this.announce(error.message || 'La génération des factures a échoué.', true);
        } finally {
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }
    }

    async reloadList() {
        if (this.navigationValue) {
            // Generation and payment can change channel totals and zone membership.
            window.location.reload();
            return;
        }
        this.listController?.abort();
        const controller = new AbortController();
        this.listController = controller;
        const response = await safeFetch(this.listUrlValue, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: controller.signal,
        });
        const payload = await parseJson(response);

        if (!response.ok || !payload.html || !payload.summary) {
            throw new Error(payload.message || 'La liste des factures n’a pas pu être actualisée.');
        }

        if (this.listController !== controller) return;
        const states = captureTables(this.tableContainerTarget);
        disposeUi(this.tableContainerTarget);
        this.tableContainerTarget.innerHTML = payload.html;
        this.summaryTarget.textContent = `${payload.summary.total} documents · ${payload.summary.pending} à encaisser · ${Number(payload.summary.outstanding).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} € à recevoir`;
        initializeContent(this.tableContainerTarget, states);
        this.refresh();
    }

    async downloadPdf(event) {
        event.preventDefault();

        const button = event.currentTarget;
        button.classList.add('disabled');
        button.setAttribute('aria-busy', 'true');

        try {
            const response = await safeFetch(button.href, { headers: { Accept: 'application/pdf' } });
            if (!response.ok || response.redirected || !response.headers.get('Content-Type')?.includes('application/pdf')) {
                throw new Error('Le PDF n’a pas pu être généré.');
            }

            const file = await response.blob();
            const contentDisposition = response.headers.get('Content-Disposition') || '';
            const filename = contentDisposition.match(/filename="?([^";]+)"?/i)?.[1] || 'facture.pdf';
            const url = URL.createObjectURL(file);
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            link.click();
            window.setTimeout(() => URL.revokeObjectURL(url), 0);
            this.announce('Le téléchargement du PDF a démarré.');
        } catch (error) {
            this.announce(error.message || 'Le PDF n’a pas pu être téléchargé.', true);
        } finally {
            button.classList.remove('disabled');
            button.removeAttribute('aria-busy');
        }
    }

    announce(message, isError = false) {
        document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message, isError } }));
    }
}
