import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['feedback', 'input', 'invoiceButton', 'ordersList', 'total', 'lastScan'];

    static values = {
        clientId: String,
        codeFormats: Array,
    };

    connect() {
        this.busy = false;
        this.pollTimer = null;
        this.handleVisibilityChange = this.handleVisibilityChange.bind(this);
        document.addEventListener('visibilitychange', this.handleVisibilityChange);

        void this.refreshOrders();
        this.startPolling();
    }

    disconnect() {
        document.removeEventListener('visibilitychange', this.handleVisibilityChange);
        this.stopPolling();
    }

    scanWhenReady() {
        const code = this.normalizeCode(this.inputTarget.value);
        this.inputTarget.value = code;

        if (!this.busy) {
            if (this.matchesActiveFormat(code)) {
                void this.processScan();
                return;
            }

            this.showFeedback(code.length === 0 ? 'Prêt à scanner.' : this.formatProgressMessage(code));
        }
    }

    submit(event) {
        event.preventDefault();
        void this.processScan();
    }

    async processScan() {
        if (this.busy) {
            return;
        }

        const chapeletCode = this.normalizeCode(this.inputTarget.value);
        this.inputTarget.value = chapeletCode;

        this.setBusy(true);
        this.showFeedback('Enregistrement du chapelet en cours…', 'pending');

        try {
            const payload = await this.requestJson(this.scanUrl, {
                method: 'POST',
                body: JSON.stringify({ chapeletCode }),
            });

            this.showFeedback(payload.success || payload.message || 'Chapelet ajouté à la livraison.', 'success');
            this.renderLastScan(payload.lastScan);
            await this.refreshOrders();
        } catch (error) {
            this.showFeedback(error.message || 'Une erreur est survenue pendant le scan.', 'error');
        } finally {
            this.inputTarget.value = '';
            this.setBusy(false);
            this.inputTarget.focus();
        }
    }

    async validateDelivery() {
        if (this.busy || !window.confirm('Confirmer la fin de la livraison ? Les ventes terrain seront facturées lors de la génération des factures.')) {
            return;
        }

        this.busy = true;
        this.invoiceButtonTarget.disabled = true;

        try {
            const payload = await this.requestJson(this.deliveryValidationUrl, { method: 'POST' });
            this.showFeedback(payload.message || 'La livraison a été validée avec succès.', 'success');
            await this.refreshOrders();
        } catch (error) {
            this.showFeedback(error.message || 'La livraison n’a pas pu être validée.', 'error');
        } finally {
            this.busy = false;
            this.invoiceButtonTarget.disabled = false;
        }
    }

    async refreshOrders() {
        try {
            const commandes = await this.requestJson(this.ordersUrl);
            this.renderOrders(Array.isArray(commandes) ? commandes : []);
        } catch (error) {
            this.renderLoadError(error.message);
        }
    }

    renderOrders(commandes) {
        this.ordersListTarget.replaceChildren();
        let total = 0;

        if (commandes.length === 0) {
            this.totalTarget.textContent = this.money(0);
            this.ordersListTarget.append(this.emptyState('bi-receipt', 'Aucune vente enregistrée pour cette livraison.'));
            return;
        }

        commandes.forEach((commande) => {
            const amount = Number.parseFloat(commande.total) || 0;
            total += amount;
            this.ordersListTarget.append(this.createOrder(commande, amount));
        });

        this.totalTarget.textContent = this.money(total);
    }

    renderLoadError(message) {
        this.ordersListTarget.replaceChildren(
            this.emptyState('bi-exclamation-triangle', message || 'Impossible de charger les ventes.', true),
        );
    }

    renderLastScan(lastScan) {
        if (!lastScan || !this.hasLastScanTarget) {
            return;
        }

        const cards = Array.isArray(lastScan.cards) ? lastScan.cards : [];
        const panel = this.lastScanTarget;
        panel.hidden = false;
        panel.querySelector('[data-last-scan-type]').textContent = lastScan.type || 'Type non renseigné';
        panel.querySelector('[data-last-scan-code]').textContent = lastScan.code || '—';
        panel.querySelector('[data-last-scan-count]').textContent = `${cards.length} carte${cards.length > 1 ? 's' : ''}`;

        const cardsContainer = panel.querySelector('[data-last-scan-cards]');
        cardsContainer.replaceChildren(...cards.map((card) => {
            const item = document.createElement('span');
            item.className = 'sb-code-value';
            item.textContent = card;
            return item;
        }));
    }

    createOrder(commande, amount) {
        const article = document.createElement('article');
        article.className = 'sb-live-order';

        const heading = document.createElement('div');
        heading.className = 'sb-live-order-heading';
        const number = document.createElement('strong');
        number.textContent = commande.numero || 'Vente';
        const status = document.createElement('span');
        status.className = 'sb-status sb-status-success';
        status.textContent = 'Validée';
        heading.append(number, status);

        const details = document.createElement('dl');
        [
            ['Date', commande.date],
            ['Type de SIM', commande.typeCarte],
            ['Quantité', commande.qte],
            ['Total', this.money(amount)],
        ].forEach(([label, value]) => {
            const term = document.createElement('dt');
            term.textContent = label;
            const definition = document.createElement('dd');
            definition.textContent = value ?? '—';
            if (label === 'Total') {
                const emphasis = document.createElement('strong');
                emphasis.textContent = definition.textContent;
                definition.replaceChildren(emphasis);
            }
            details.append(term, definition);
        });

        article.append(heading, details);
        return article;
    }

    emptyState(iconClass, message, isError = false) {
        const container = document.createElement('div');
        container.className = `sb-empty-inline${isError ? ' is-error' : ''}`;
        const icon = document.createElement('i');
        icon.className = `bi ${iconClass}`;
        icon.setAttribute('aria-hidden', 'true');
        const text = document.createElement('span');
        text.textContent = message;
        container.append(icon, text);
        return container;
    }

    async requestJson(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            },
            ...options,
        });
        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(payload.error || payload.message || `La requête a échoué (${response.status}).`);
        }

        return payload;
    }

    handleVisibilityChange() {
        if (document.hidden) {
            this.stopPolling();
            return;
        }

        void this.refreshOrders();
        this.startPolling();
    }

    startPolling() {
        if (!document.hidden && !this.pollTimer) {
            this.pollTimer = window.setInterval(() => void this.refreshOrders(), 30000);
        }
    }

    stopPolling() {
        if (this.pollTimer) {
            window.clearInterval(this.pollTimer);
            this.pollTimer = null;
        }
    }

    setBusy(busy) {
        this.busy = busy;
        this.inputTarget.disabled = busy;
        this.element.setAttribute('aria-busy', String(busy));
    }

    showFeedback(message, state = '') {
        this.feedbackTarget.textContent = message;
        this.feedbackTarget.className = `sb-scan-feedback${state ? ` is-${state}` : ''}`;
    }

    normalizeCode(value) {
        return value.replace(/\s+/g, '').toUpperCase();
    }

    matchesActiveFormat(code) {
        return this.activeFormats().some(({ prefix, digits }) => (
            code.length === prefix.length + digits
            && code.startsWith(prefix)
            && /^\d+$/.test(code.slice(prefix.length))
        ));
    }

    formatProgressMessage(code) {
        const formats = this.activeFormats();

        if (formats.length === 0) {
            return 'Aucun format de chapelet actif n’est configuré.';
        }

        const format = formats.find(({ prefix }) => code.startsWith(prefix));

        if (!format) {
            const partialPrefix = formats.find(({ prefix }) => prefix.startsWith(code));
            if (partialPrefix) {
                return `Lecture du préfixe ${code}…`;
            }

            return `Préfixe non reconnu. Formats autorisés : ${formats.map(({ prefix }) => prefix).join(', ')}.`;
        }

        const suffix = code.slice(format.prefix.length);
        if (!/^\d*$/.test(suffix)) {
            return `Le format ${format.prefix} doit être suivi de ${format.digits} chiffres.`;
        }

        if (suffix.length > format.digits) {
            return `Le format ${format.prefix} accepte exactement ${format.digits} chiffres après le préfixe.`;
        }

        return `Format ${format.prefix} : ${suffix.length}/${format.digits} chiffres lus.`;
    }

    activeFormats() {
        return this.codeFormatsValue
            .map((format) => ({
                prefix: String(format.prefix || '').toUpperCase(),
                digits: Number(format.digits),
            }))
            .filter(({ prefix, digits }) => prefix !== '' && Number.isInteger(digits) && digits > 0)
            .sort((left, right) => right.prefix.length - left.prefix.length);
    }

    get ordersUrl() {
        return `/advinced/api/commandes/${encodeURIComponent(this.clientIdValue)}`;
    }

    get scanUrl() {
        return `/advinced/api/comptoir/${encodeURIComponent(this.clientIdValue)}`;
    }

    get deliveryValidationUrl() {
        return this.ordersUrl + '/valider-livraison';
    }

    money(value) {
        return `${new Intl.NumberFormat('fr-FR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(value)} €`;
    }
}
