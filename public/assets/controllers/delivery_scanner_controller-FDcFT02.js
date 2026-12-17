import { Controller } from '@hotwired/stimulus';
import { renderErrorState, safeFetch, userErrorMessage } from '../lib/error_state.js';
import { announce, confirmAction, mutation, parseJson } from '../lib/async_ui.js';
import { celebrateGift } from '../lib/gift_celebration.js';

export default class extends Controller {
    static targets = ['feedback', 'input', 'invoiceButton', 'ordersList', 'total', 'lastScan', 'summary'];

    static values = {
        clientId: String,
        codeFormats: Array,
        token: String,
        cancelUrl: String,
        cancelToken: String,
        initialOrders: Array,
        typeUrlTemplate: String,
    };

    connect() {
        this.busy = false;
        this.visitCompleted = false;
        this.connected = true;
        this.pollTimer = null;
        this.celebratedOrders = new Set();
        this.cancelConfirmationOpen = false;
        this.handleVisibilityChange = this.handleVisibilityChange.bind(this);
        document.addEventListener('visibilitychange', this.handleVisibilityChange);

        this.renderOrders(this.initialOrdersValue);
        this.startPolling();
    }

    disconnect() {
        this.connected = false;
        this.giftCelebration?.();
        this.readController?.abort();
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
        if (this.busy || this.visitCompleted) {
            return;
        }

        const chapeletCode = this.normalizeCode(this.inputTarget.value);
        this.inputTarget.value = chapeletCode;
        if (!this.matchesActiveFormat(chapeletCode)) {
            this.showFeedback(this.formatProgressMessage(chapeletCode), 'error');
            return;
        }

        this.setBusy(true);
        this.giftCelebration?.();
        this.giftCelebration = null;
        this.showFeedback('Enregistrement du chapelet en cours…', 'pending');

        try {
            const payload = await this.requestJson(this.scanUrl, {
                method: 'POST',
                body: JSON.stringify({ chapeletCode }),
            });
            mutation({ source: 'delivery-scan' });
            if (!this.connected) return;
            this.inputTarget.value = '';
            this.showFeedback(payload.success || payload.message || 'Chapelet ajouté à la livraison.', 'success');
            if (payload.gift?.orderNumber && !this.celebratedOrders.has(payload.gift.orderNumber)) {
                this.celebratedOrders.add(payload.gift.orderNumber);
                this.giftCelebration?.();
                this.giftCelebration = celebrateGift(this.element);
                this.feedbackTarget.classList.add('is-gift');
            } else if (!payload.gift && payload.tariff) {
                this.showTariffFeedback(payload.tariff);
            }
            this.renderLastScan(payload.lastScan);
            await this.refreshOrders();
        } catch (error) {
            if (!this.connected) return;
            this.showFeedback(error.message || 'Une erreur est survenue pendant le scan.', 'error');
        } finally {
            this.setBusy(false);
            if (this.connected) this.inputTarget.focus();
        }
    }

    validateDelivery() {
        if (this.busy || this.visitCompleted) return;
        this.element.dispatchEvent(new CustomEvent('delivery:invoice', { bubbles: true }));
    }

    invoiceBusy(event) {
        this.invoiceOpen = event.detail.busy;
        this.setBusy(event.detail.busy);
        if (event.detail.busy) this.stopPolling();
        else this.startPolling();
    }

    invoiceCompleted(event) {
        if (event?.detail?.visitCompleted) {
            this.visitCompleted = true;
            this.stopPolling();
            this.readController?.abort();
            this.inputTarget.disabled = true;
            this.invoiceButtonTarget.disabled = true;
            this.showFeedback('Visite terminée. La facture est disponible.', 'success');
            return;
        }
        void this.refreshOrders();
    }

    async refreshOrders() {
        if (!this.connected || this.visitCompleted) return;
        if (this.reading) { this.readAgain = true; return; }
        this.readAgain = false;
        this.reading = true;
        const controller = new AbortController();
        this.readController = controller;
        try {
            const payload = await this.requestJson(this.ordersUrl + '?deliverySummary=1', { signal: controller.signal });
            if (this.connected && !this.visitCompleted) {
                this.renderOrders(Array.isArray(payload) ? payload : (payload.sales || []));
                if (typeof payload.summaryHtml === 'string') this.renderSummary(payload.summaryHtml);
            }
        } catch (error) {
            if (this.connected && !this.visitCompleted && error.name !== 'AbortError') this.renderLoadError(error.message);
        } finally {
            if (this.readController === controller) {
                this.readController = null;
                this.reading = false;
                if (this.readAgain && this.connected) void this.refreshOrders();
            }
        }
    }

    renderSummary(html) {
        if (!this.hasSummaryTarget) return;
        const page = new DOMParser().parseFromString(html, 'text/html');
        this.summaryTarget.replaceChildren(...page.body.childNodes);
    }

    renderOrders(commandes) {
        this.currentOrders = Array.isArray(commandes) ? commandes : [];
        this.element.dataset.deliveryOrderIds = JSON.stringify(this.currentOrders.map((order) => order.id));
        this.ordersListTarget.replaceChildren();
        let total = 0;

        if (this.currentOrders.length === 0) {
            this.totalTarget.textContent = this.money(0);
            this.ordersListTarget.append(this.emptyState('bi-receipt', 'Aucune vente enregistrée pour cette livraison.'));
            return;
        }

        this.currentOrders.forEach((commande) => {
            const amount = Number.parseFloat(commande.total) || 0;
            total += amount;
            this.ordersListTarget.append(this.createOrder(commande, amount));
        });

        this.totalTarget.textContent = this.money(total);
    }

    renderLoadError(message) {
        renderErrorState(this.ordersListTarget, message, {
            variant: 'block',
            fallback: 'Les ventes ne peuvent pas être chargées pour le moment.',
            onRetry: () => this.refreshOrders(),
        });
    }

    renderLastScan(lastScan) {
        if (!lastScan || !this.hasLastScanTarget) {
            return;
        }

        const cards = Array.isArray(lastScan.cards) ? lastScan.cards : [];
        const panel = this.lastScanTarget;
        panel.hidden = false;
        const cardsDisclosure = panel.querySelector('[data-last-scan-cards-disclosure]');
        if (cardsDisclosure) cardsDisclosure.open = false;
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
        const actions = document.createElement('div');
        actions.className = 'sb-live-order-actions';
        actions.append(status);
        if (commande.cancellable === true && !this.visitCompleted) {
            const cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'sb-live-order-cancel';
            cancel.dataset.orderId = String(commande.id);
            cancel.dataset.action = 'click->delivery-scanner#cancelSale';
            cancel.title = `Annuler la vente ${commande.numero || ''} et remettre le chapelet en stock`;
            cancel.setAttribute('aria-label', cancel.title);
            const icon = document.createElement('i');
            icon.className = 'bi bi-x-circle';
            icon.setAttribute('aria-hidden', 'true');
            const label = document.createElement('span');
            label.textContent = 'Annuler';
            cancel.append(icon, label);
            actions.append(cancel);
        }
        const identity = document.createElement('div');
        identity.className = 'sb-live-order-identity';
        identity.append(number);
        if (commande.offered === true) {
            article.classList.add('is-field-gift');
            const gift = document.createElement('span');
            gift.className = 'sb-field-gift-mark';
            gift.setAttribute('role', 'img');
            gift.setAttribute('aria-label', 'Chapelet offert');
            gift.title = 'Chapelet offert';
            const icon = document.createElement('i');
            icon.className = 'bi bi-gift-fill';
            icon.setAttribute('aria-hidden', 'true');
            gift.append(icon);
            identity.append(gift);
        }
        heading.append(identity, actions);

        const details = document.createElement('dl');
        [
            ['Date', commande.date],
            ['Type de SIM', commande.typeCarte],
            ['Quantité', commande.qte],
            ['Total HT', this.money(amount)],
        ].forEach(([label, value]) => {
            const term = document.createElement('dt');
            term.textContent = label;
            const definition = document.createElement('dd');
            definition.textContent = value ?? '—';
            if (label === 'Type de SIM' && this.typeUrlTemplateValue && Number.isInteger(commande.typeId) && commande.typeId > 0) {
                const link = document.createElement('a');
                link.className = 'sb-entity-link';
                link.href = this.typeUrlTemplateValue.replace('__id__', String(commande.typeId));
                link.textContent = value ?? '—';
                link.title = 'Voir le type de carte';
                link.setAttribute('data-sb-panel', '');
                link.setAttribute('aria-label', `Voir le type de carte : ${value}`);
                definition.replaceChildren(link);
            }
            if (label === 'Total HT') {
                const emphasis = document.createElement('strong');
                emphasis.textContent = definition.textContent;
                definition.replaceChildren(emphasis);
                if (commande.offered === true && Number.isInteger(commande.referenceCents) && commande.referenceCents > 0) {
                    const original = document.createElement('del');
                    original.className = 'sb-field-gift-original';
                    original.textContent = this.money(commande.referenceCents / 100);
                    definition.replaceChildren(original, emphasis);
                }
            }
            details.append(term, definition);
        });

        article.append(heading, details);
        if (commande.offered !== true && this.validTariff(commande.tariff)) {
            const tariff = document.createElement('details');
            tariff.className = 'sb-field-tariff-details';
            const summary = document.createElement('summary');
            const icon = document.createElement('i');
            icon.className = 'bi bi-tags-fill';
            icon.setAttribute('aria-hidden', 'true');
            const label = document.createElement('span');
            label.textContent = 'Tarif de tournée';
            const more = document.createElement('span');
            more.className = 'sb-field-tariff-more';
            more.textContent = 'Voir les prix';
            summary.append(icon, label, more);
            tariff.append(summary, this.tariffBreakdown(commande.tariff));
            article.classList.add('is-field-tariff');
            article.append(tariff);
        }
        return article;
    }

    async cancelSale(event) {
        if (this.busy || this.visitCompleted || this.cancelConfirmationOpen) return;
        const button = event.currentTarget;
        const orderId = Number(button.dataset.orderId);
        const sale = this.currentOrders?.find((order) => Number(order.id) === orderId);
        if (!Number.isSafeInteger(orderId) || orderId < 1 || !sale?.cancellable) {
            announce('Cette vente n’est plus disponible pour annulation. Actualisez la livraison.', true);
            await this.refreshOrders();
            return;
        }

        this.cancelConfirmationOpen = true;
        const confirmed = await confirmAction(
            `Annuler ${sale.numero || 'cette vente'} (${sale.typeCarte || 'type non renseigné'}, ${sale.qte || 0} cartes) ? Confirmez que le chapelet a été récupéré : ses cartes seront libérées du stock. Le compteur tarifaire sera ajusté s’il appartient à la période en cours. Cette action est disponible avant facturation.`,
            'Annuler la vente',
        );
        this.cancelConfirmationOpen = false;
        if (!confirmed || !this.connected) return;

        this.stopPolling();
        this.readController?.abort();
        this.readController = null;
        this.reading = false;
        this.readAgain = false;
        this.setBusy(true);

        try {
            const result = await this.requestJson(this.cancelUrlValue, {
                method: 'POST',
                csrfToken: this.cancelTokenValue,
                body: JSON.stringify({ orderId }),
            });
            mutation({ source: 'delivery-sale-cancel', orderId });
            if (this.hasLastScanTarget) this.lastScanTarget.hidden = true;
            await this.refreshOrders();
            if (this.connected) announce(result.message || 'Vente annulée. Le chapelet a été remis en stock.');
        } catch (error) {
            if (this.connected) {
                await this.refreshOrders();
                announce(error.message || 'La vente n’a pas pu être annulée. Vérifiez son statut avant de réessayer.', true);
            }
        } finally {
            this.setBusy(false);
            if (this.connected) {
                this.startPolling();
                this.inputTarget.focus();
            }
        }
    }

    validTariff(tariff) {
        return tariff?.version === 1 && Number.isSafeInteger(tariff.totalCents) && tariff.totalCents >= 0
            && Array.isArray(tariff.tiers) && tariff.tiers.length > 0
            && tariff.tiers.every((tier) => Number.isSafeInteger(tier.quantity) && tier.quantity > 0
                && Number.isSafeInteger(tier.unitPriceCents) && tier.unitPriceCents >= 0);
    }

    tariffBreakdown(tariff) {
        const list = document.createElement('ul');
        list.className = 'sb-field-tariff-prices';
        const rows = tariff.tiers.map((tier) => ({
            quantity: tier.quantity, price: tier.unitPriceCents,
            description: `Cartes ${tier.from} à ${tier.to} · tarif de tournée`,
        }));
        if (tariff.catalogueQuantity > 0) rows.push({
            quantity: tariff.catalogueQuantity, price: tariff.catalogueUnitPriceCents, description: 'Tarif catalogue',
        });
        rows.forEach((row) => {
            const item = document.createElement('li');
            const text = document.createElement('span');
            const quantity = document.createElement('strong');
            quantity.textContent = `${row.quantity} SIM`;
            const description = document.createElement('small');
            description.textContent = row.description;
            text.append(quantity, description);
            const price = document.createElement('strong');
            price.textContent = `${this.money(row.price / 100)} HT / SIM`;
            item.append(text, price);
            list.append(item);
        });
        return list;
    }

    showTariffFeedback(tariff) {
        if (!this.validTariff(tariff)) return;
        const notice = document.createElement('div');
        notice.className = 'sb-field-tariff-notice';
        const header = document.createElement('div');
        header.className = 'sb-field-tariff-heading';
        const icon = document.createElement('i');
        icon.className = 'bi bi-tags-fill';
        icon.setAttribute('aria-hidden', 'true');
        const text = document.createElement('div');
        const title = document.createElement('strong');
        title.textContent = 'Tarif de tournée appliqué';
        const subtitle = document.createElement('span');
        subtitle.textContent = 'Chapelet enregistré avec les prix suivants.';
        text.append(title, subtitle);
        header.append(icon, text);
        const total = document.createElement('div');
        total.className = 'sb-field-tariff-total';
        const label = document.createElement('span');
        label.textContent = 'Total HT du chapelet';
        const amount = document.createElement('strong');
        amount.textContent = this.money(tariff.totalCents / 100);
        total.append(label, amount);
        notice.append(header, this.tariffBreakdown(tariff), total);
        this.feedbackTarget.className = 'sb-scan-feedback is-tariff';
        this.feedbackTarget.replaceChildren(notice);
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
        const { csrfToken, ...fetchOptions } = options;
        const method = (fetchOptions.method || 'GET').toUpperCase();
        const headers = new Headers({
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(fetchOptions.body ? { 'Content-Type': 'application/json' } : {}),
            ...(fetchOptions.headers || {}),
        });
        if (method === 'POST') headers.set('X-CSRF-TOKEN', csrfToken || this.tokenValue);
        let response;
        try { response = await safeFetch(url, {
            cache: 'no-store',
            credentials: 'same-origin',
            ...fetchOptions,
            headers,
        }); } catch (error) {
            if (method === 'POST') throw new Error('La réponse de l’action n’a pas été reçue. Vérifiez la liste des ventes avant de réessayer.');
            throw error;
        }
        const payload = await parseJson(response);

        if (!response.ok) {
            throw new Error(payload.error || payload.message || 'La demande n’a pas pu être traitée. Vérifiez le résultat avant de réessayer.');
        }

        return payload;
    }

    handleVisibilityChange() {
        if (document.hidden) {
            this.stopPolling();
            return;
        }

        if (this.invoiceOpen || this.visitCompleted) return;
        void this.refreshOrders();
        this.startPolling();
    }

    startPolling() {
        if (!this.visitCompleted && !document.hidden && !this.pollTimer) {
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
        if (busy) {
            const workspace = window.__symBoostAsyncWorkspace;
            this.workspace = workspace?.dialog?.open && workspace.content?.contains(this.element) ? workspace : null;
        }
        if (this.workspace) this.workspace.panelBusy = busy;
        if (!this.connected) return;
        this.inputTarget.disabled = busy || this.visitCompleted;
        this.invoiceButtonTarget.disabled = busy || this.visitCompleted;
        this.ordersListTarget?.querySelectorAll('.sb-live-order-cancel').forEach((button) => { button.disabled = busy; });
        if (this.workspace && !busy) this.workspace.dirty = false;
        this.element.setAttribute('aria-busy', String(busy));
    }

    showFeedback(message, state = '') {
        this.feedbackTarget.textContent = state === 'error' ? userErrorMessage(message, 'La demande n’a pas pu être confirmée. Vérifiez son résultat avant de réessayer.') : message;
        this.feedbackTarget.className = state ? `sb-scan-feedback is-${state}` : 'sb-delivery-ready';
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

    money(value) {
        return `${new Intl.NumberFormat('fr-FR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(value)} €`;
    }
}
