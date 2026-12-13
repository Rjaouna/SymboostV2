import { Controller } from '@hotwired/stimulus';
import { safeFetch } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['pending', 'active', 'validated', 'bonus', 'sims'];

    static values = {
        url: String,
        refreshInterval: { type: Number, default: 30000 },
    };

    connect() {
        this.handleVisibilityChange = this.handleVisibilityChange.bind(this);
        document.addEventListener('visibilitychange', this.handleVisibilityChange);
        this.handleMutation = () => void this.refresh();
        document.addEventListener('sb:mutation', this.handleMutation);
        this.intervalId = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                this.refresh();
            }
        }, this.refreshIntervalValue);
    }

    disconnect() {
        if (this.intervalId) {
            window.clearInterval(this.intervalId);
        }

        document.removeEventListener('visibilitychange', this.handleVisibilityChange);
        document.removeEventListener('sb:mutation', this.handleMutation);
        this.requestController?.abort();
    }

    handleVisibilityChange() {
        if (document.visibilityState === 'visible') {
            this.refresh();
        }
    }

    async refresh() {
        if (this.refreshing) return;
        this.refreshing = true;
        this.requestController = new AbortController();
        try {
            const response = await safeFetch(this.urlValue, {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                signal: this.requestController.signal,
            });

            if (!response.ok) {
                throw new Error('Les indicateurs ne sont pas disponibles pour le moment.');
            }

            this.render(await parseJson(response));
        } catch (error) {
            if (error.name === 'AbortError') return;
            console.error('Impossible d’actualiser les indicateurs du compte.', error);
        } finally {
            this.refreshing = false;
        }
    }

    render(user) {
        const orders = Array.isArray(user?.commandes) ? user.commandes : [];
        const validatedOrders = orders.filter((order) => order.status === 'validee');

        this.pendingTarget.textContent = orders.filter((order) => order.status === 'en_attente').length;
        this.activeTarget.textContent = orders.filter((order) => order.status === 'en_cours').length;
        this.validatedTarget.textContent = validatedOrders.length;
        const balance = Number(String(user?.totalBonus ?? 0).replace(',', '.'));
        this.bonusTarget.textContent = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number.isFinite(balance) ? balance : 0);
        this.simsTarget.textContent = validatedOrders.reduce(
            (total, order) => total + Number(order.qtevalidee || 0),
            0,
        );
    }
}
