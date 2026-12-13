import { Controller } from '@hotwired/stimulus';
import { safeFetch } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['count', 'avatars', 'allButton', 'modalList'];

    static values = {
        url: String,
        refreshInterval: { type: Number, default: 30000 },
    };

    connect() {
        this.handleVisibilityChange = this.handleVisibilityChange.bind(this);
        document.addEventListener('visibilitychange', this.handleVisibilityChange);
        this.refreshTimer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                this.refresh();
            }
        }, this.refreshIntervalValue);

        this.refresh();
    }

    disconnect() {
        window.clearInterval(this.refreshTimer);
        document.removeEventListener('visibilitychange', this.handleVisibilityChange);
    }

    handleVisibilityChange() {
        if (document.visibilityState === 'visible') {
            this.refresh();
        }
    }

    async refresh() {
        try {
            const response = await safeFetch(this.urlValue, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                return;
            }

            this.render(await parseJson(response));
        } catch {
            // The dashboard remains usable if a background refresh is unavailable.
        }
    }

    render(data) {
        const clients = Array.isArray(data.clients) ? data.clients : [];
        const count = Number.isFinite(Number(data.count)) ? Number(data.count) : clients.length;

        this.countTarget.textContent = `${count} actif${count > 1 ? 's' : ''} actuellement`;
        this.renderAvatars(clients.slice(0, 3));
        this.renderModalList(clients);
        this.allButtonTarget.hidden = count <= 3;
    }

    renderAvatars(clients) {
        this.avatarsTarget.replaceChildren(...clients.map((client) => {
            const name = this.clientName(client);
            const avatar = document.createElement('span');
            avatar.className = 'sb-dashboard-online-avatar';
            avatar.dataset.clientName = name;
            avatar.tabIndex = 0;
            avatar.setAttribute('role', 'img');
            avatar.setAttribute('aria-label', `${name} est en ligne`);
            avatar.textContent = name.slice(0, 1).toLocaleUpperCase('fr-FR');

            const status = document.createElement('i');
            status.className = 'bi bi-circle-fill';
            status.setAttribute('aria-hidden', 'true');
            avatar.append(status);

            return avatar;
        }));
    }

    renderModalList(clients) {
        this.modalListTarget.replaceChildren(...clients.map((client) => {
            const name = this.clientName(client);
            const item = document.createElement('li');
            const avatar = document.createElement('span');
            const details = document.createElement('span');
            const title = document.createElement('strong');
            const subtitle = document.createElement('small');
            const status = document.createElement('i');

            avatar.className = 'sb-online-clients-modal-avatar';
            avatar.textContent = name.slice(0, 1).toLocaleUpperCase('fr-FR');
            title.textContent = name;
            subtitle.textContent = [client.responsible, client.clientCode].filter(Boolean).join(' · ');
            details.append(title, subtitle);
            status.className = 'bi bi-circle-fill';
            status.setAttribute('aria-label', 'En ligne');
            item.append(avatar, details, status);

            return item;
        }));
    }

    clientName(client) {
        return String(client.name || client.responsible || 'Client');
    }
}
