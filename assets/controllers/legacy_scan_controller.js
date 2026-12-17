import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['input', 'feedback', 'lastScan', 'orders', 'client'];
    static values = { endpoint: String, ordersUrl: String, formats: Array, initialOrders: Array, token: String, orderIds: Array };

    connect() {
        this.busy = false;
        if (this.hasOrdersTarget) {
            this.renderOrders(this.initialOrdersValue);
            this.timer = window.setInterval(() => {
                if (document.visibilityState === 'visible') void this.refreshOrders();
            }, 30000);
        }
    }

    disconnect() {
        window.clearInterval(this.timer);
        this.ordersController?.abort();
    }

    submit(event) { event.preventDefault(); void this.scan(); }
    input() {
        this.inputTarget.value = this.inputTarget.value.replace(/\s+/g, '').toUpperCase();
        if (this.matches(this.inputTarget.value)) void this.scan();
    }

    matches(code) {
        return this.formatsValue.some((format) => {
            const prefix = String(format.prefix || '').toUpperCase();
            const digits = Number(format.digits);
            return prefix && Number.isInteger(digits) && code.length === prefix.length + digits && code.startsWith(prefix) && /^\d+$/.test(code.slice(prefix.length));
        });
    }

    async scan() {
        if (this.busy) return;
        const chapeletCode = this.inputTarget.value.replace(/\s+/g, '').toUpperCase();
        if (!this.matches(chapeletCode)) { this.feedback('Le code ne correspond à aucun format autorisé.', true); return; }
        this.busy = true;
        this.inputTarget.disabled = true;
        this.feedback('Enregistrement du chapelet…');
        try {
            const response = await safeFetch(this.endpointValue, {
                method: 'POST', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(this.hasTokenValue ? { 'X-CSRF-TOKEN': this.tokenValue } : {}) },
                body: JSON.stringify({ chapeletCode, ...(this.hasOrderIdsValue && this.orderIdsValue.length ? { orderIds: this.orderIdsValue } : {}) }),
            });
            const payload = await parseJson(response);
            if (!response.ok || !payload.success) throw new Error(payload.error || payload.message || 'Le scan n’a pas pu être enregistré.');
            this.feedback(payload.success);
            this.renderLastScan(payload.lastScan);
            await this.refreshOrders();
            mutation({ scan: true });
        } catch (error) {
            this.feedback(error.message || 'La demande n’a pas pu être confirmée. Vérifiez le résultat avant de rescanner.', true);
        } finally {
            this.busy = false;
            this.inputTarget.value = '';
            this.inputTarget.disabled = false;
            if (this.element.isConnected) this.inputTarget.focus({ preventScroll: true });
        }
    }

    feedback(message, error = false) {
        this.feedbackTarget.textContent = error ? userErrorMessage(message, 'Le scan n’a pas pu être confirmé. Vérifiez le résultat avant de rescanner.') : message;
        this.feedbackTarget.className = `sb-scan-feedback ${error ? 'is-error' : ''}`;
    }

    renderLastScan(scan) {
        if (!scan || !this.hasLastScanTarget) return;
        const root = this.lastScanTarget;
        root.hidden = false;
        const cardsDisclosure = root.querySelector('[data-last-scan-cards-disclosure]');
        if (cardsDisclosure) cardsDisclosure.open = false;
        const cards = Array.isArray(scan.cards) ? scan.cards : [];
        root.querySelector('[data-last-scan-type]').textContent = scan.type || 'Type non renseigné';
        root.querySelector('[data-last-scan-code]').textContent = scan.code || '—';
        root.querySelector('[data-last-scan-count]').textContent = `${cards.length} cartes`;
        root.querySelector('[data-last-scan-cards]').replaceChildren(...cards.map((card) => {
            const element = document.createElement('span');
            element.className = 'sb-code-value';
            element.textContent = card;
            return element;
        }));
    }

    async refreshOrders() {
        if (!this.hasOrdersTarget || this.refreshing) return;
        this.refreshing = true;
        this.ordersController = new AbortController();
        try {
            const response = await safeFetch(this.ordersUrlValue, { headers: { Accept: 'application/json' }, signal: this.ordersController.signal, cache: 'no-store' });
            if (!response.ok) throw new Error('Les commandes n’ont pas pu être actualisées.');
            this.renderOrders(await parseJson(response));
        } catch (error) {
            if (error.name !== 'AbortError') this.feedback('Le scan enregistré est conservé. Les commandes n’ont pas pu être actualisées.', true);
        } finally { this.refreshing = false; }
    }

    renderOrders(orders) {
        if (!Array.isArray(orders)) return;
        this.ordersTarget.replaceChildren();
        if (!orders.length) {
            const empty = document.createElement('p');
            empty.className = 'sb-empty-inline';
            empty.textContent = 'Aucune commande ouverte pour ce client.';
            this.ordersTarget.append(empty);
            this.clientTarget.textContent = 'Client sans commande ouverte';
            return;
        }
        this.clientTarget.textContent = orders[0].user;
        orders.forEach((order) => {
            const article = document.createElement('article');
            article.className = 'sb-live-order sb-live-order--sim';
            article.innerHTML = '<div class="sb-live-order-heading"><strong data-number></strong><span class="sb-status" data-status></span></div><div class="sb-live-order-details"><div><span>Type de carte SIM</span><strong data-type></strong></div><div><span>Reste à valider</span><strong data-remaining></strong></div></div>';
            article.querySelector('[data-number]').textContent = order.numero;
            article.querySelector('[data-type]').textContent = order.typeCarte;
            article.querySelector('[data-remaining]').textContent = String(Math.max(0, Number(order.qte) - Number(order.qtevalidee)));
            if (Array.isArray(order.items) && order.items.length > 1) {
                const lines = document.createElement('div');
                lines.className = 'sb-order-scan-lines';
                order.items.forEach((item) => {
                    const row = document.createElement('div');
                    row.className = 'sb-order-scan-line';
                    const name = document.createElement('span');
                    name.textContent = item.name;
                    const quantity = document.createElement('strong');
                    quantity.textContent = `${item.validated} / ${item.quantity} SIM`;
                    row.append(name, quantity);
                    lines.append(row);
                });
                article.append(lines);
            }
            const status = article.querySelector('[data-status]');
            status.textContent = order.status === 'en_cours' ? 'En cours' : 'En attente';
            status.classList.add(order.status === 'en_cours' ? 'sb-status-info' : 'sb-status-warning');
            this.ordersTarget.append(article);
        });
    }
}
