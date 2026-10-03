import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['pending', 'active', 'validated', 'bonus', 'sims'];

    static values = {
        url: String,
        refreshInterval: { type: Number, default: 30000 },
    };

    connect() {
        this.handleVisibilityChange = this.handleVisibilityChange.bind(this);
        document.addEventListener('visibilitychange', this.handleVisibilityChange);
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
    }

    handleVisibilityChange() {
        if (document.visibilityState === 'visible') {
            this.refresh();
        }
    }

    async refresh() {
        try {
            const response = await fetch(this.urlValue, {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error(`La requête a échoué (${response.status}).`);
            }

            this.render(await response.json());
        } catch (error) {
            console.error('Impossible d’actualiser les indicateurs du compte.', error);
        }
    }

    render(user) {
        const orders = Array.isArray(user?.commandes) ? user.commandes : [];
        const validatedOrders = orders.filter((order) => order.status === 'validee');

        this.pendingTarget.textContent = orders.filter((order) => order.status === 'en_attente').length;
        this.activeTarget.textContent = orders.filter((order) => order.status === 'en_cours').length;
        this.validatedTarget.textContent = validatedOrders.length;
        this.bonusTarget.textContent = user?.totalBonus ?? 0;
        this.simsTarget.textContent = validatedOrders.reduce(
            (total, order) => total + Number(order.qtevalidee || 0),
            0,
        );
    }
}
