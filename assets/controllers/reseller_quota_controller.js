import { Controller } from '@hotwired/stimulus';
import { safeFetch } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['badge', 'name', 'remaining', 'unit', 'rows', 'cards', 'cardTemplate', 'discount', 'notice', 'announcement', 'dialog', 'close', 'simRemaining', 'used', 'limit'];
    static values = { url: String, refreshInterval: { type: Number, default: 15000 } };

    connect() {
        this.connected = true;
        this.refreshing = false;
        this.pendingRefresh = false;
        this.previous = null;
        this.onResume = () => void this.refresh();
        this.onMutation = () => void this.refresh(true);
        this.onCache = () => this.close(false);
        document.addEventListener('visibilitychange', this.onResume);
        document.addEventListener('sb:mutation', this.onMutation);
        document.addEventListener('turbo:before-cache', this.onCache);
        window.addEventListener('online', this.onResume);
        window.addEventListener('focus', this.onResume);
        this.intervalId = window.setInterval(() => void this.refresh(), this.refreshIntervalValue);
        void this.refresh();
    }

    disconnect() {
        this.connected = false;
        this.requestController?.abort();
        window.clearInterval(this.intervalId);
        document.removeEventListener('visibilitychange', this.onResume);
        document.removeEventListener('sb:mutation', this.onMutation);
        document.removeEventListener('turbo:before-cache', this.onCache);
        window.removeEventListener('online', this.onResume);
        window.removeEventListener('focus', this.onResume);
        this.close(false);
    }

    async refresh(queue = false) {
        if (!this.connected || document.visibilityState !== 'visible' || navigator.onLine === false) return;
        if (this.refreshing) {
            this.pendingRefresh ||= queue;
            return;
        }
        this.refreshing = true;
        const request = new AbortController();
        this.requestController = request;
        const timeout = window.setTimeout(() => request.abort(), 10000);
        try {
            const response = await safeFetch(this.urlValue, {
                cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: request.signal,
            });
            if (!response.ok) throw new Error('Quota indisponible.');
            const snapshot = await parseJson(response);
            // An old request may finish after a Turbo disconnect/reconnect.
            if (this.connected && this.requestController === request) this.render(snapshot);
        } catch {
            // Keep the last confirmed values; the next read retries silently.
        } finally {
            window.clearTimeout(timeout);
            if (this.requestController === request) {
                this.refreshing = false;
                if (this.pendingRefresh) {
                    this.pendingRefresh = false;
                    void this.refresh();
                }
            }
        }
    }

    render(snapshot) {
        const integer = (value) => Number.isSafeInteger(value) && value >= 0;
        if (!snapshot || typeof snapshot.name !== 'string' || typeof snapshot.assigned !== 'boolean'
            || !['available', 'exhausted', 'unassigned'].includes(snapshot.state) || !integer(snapshot.totalRemaining)
            || !Number.isFinite(Number(snapshot.discountPercentage)) || Number(snapshot.discountPercentage) < 0 || Number(snapshot.discountPercentage) > 100
            || !Array.isArray(snapshot.rows) || new Set(snapshot.rows.map(row => row.id)).size !== snapshot.rows.length
            || !snapshot.rows.every((row) => integer(row.id) && row.id > 0 && typeof row.name === 'string' && typeof row.reason === 'string'
                && typeof row.image === 'string' && /^\/(?!\/)/.test(row.image)
                && (row.cardsPerBundle === undefined || integer(row.cardsPerBundle) && row.cardsPerBundle >= 1 && row.cardsPerBundle <= 1000)
                && ['limit', 'used', 'remaining', 'bonusAvailable'].every((key) => integer(row[key])))) {
            throw new Error('Réponse de quota invalide.');
        }
        const format = (value) => new Intl.NumberFormat('fr-FR').format(value);
        const signature = JSON.stringify(snapshot);
        if (signature === this.previous) return;
        const changed = this.previous !== null && this.previous !== signature;
        this.nameTargets.forEach((target) => { target.textContent = snapshot.name; });
        this.remainingTargets.forEach((target) => { target.textContent = snapshot.assigned ? format(snapshot.totalRemaining) : '—'; });
        const simRemaining = snapshot.rows.reduce((sum, row) => sum + row.remaining * (row.cardsPerBundle ?? 5), 0);
        this.simRemainingTargets.forEach((target) => { target.textContent = snapshot.assigned ? format(simRemaining) : '—'; });
        this.usedTargets.forEach((target) => { target.textContent = format(snapshot.rows.reduce((sum, row) => sum + row.used, 0)); });
        this.limitTargets.forEach((target) => { target.textContent = format(snapshot.rows.reduce((sum, row) => sum + row.limit, 0)); });
        this.unitTargets.forEach((target) => { target.textContent = snapshot.assigned ? 'chapelets dispo.' : 'À attribuer'; });
        this.rowsTargets.forEach((target) => { target.hidden = !snapshot.assigned; });
        this.discountTargets.forEach(target => { target.textContent = `Réduction du profil : ${new Intl.NumberFormat('fr-FR', {maximumFractionDigits: 2}).format(Number(snapshot.discountPercentage))} %`; });
        const cards = snapshot.rows.map((row) => {
            const target = this.cardTemplateTarget.content.firstElementChild.cloneNode(true);
            target.dataset.typeId = String(row.id);
            target.querySelector('[data-quota-name]').textContent = row.name;
            target.querySelector('img').src = row.image;
            target.querySelector('[data-quota-remaining]').textContent = format(row.remaining);
            target.querySelector('[data-quota-limit]').textContent = format(row.limit);
            target.querySelector('[data-quota-used]').textContent = format(row.used);
            target.querySelector('[data-quota-status]').textContent = row.reason || 'Disponible';
            const bundleFormat = target.querySelector('[data-quota-format]');
            if (bundleFormat) bundleFormat.textContent = `1 chapelet = ${format(row.cardsPerBundle ?? 5)} cartes SIM`;
            target.dataset.exhausted = String(row.remaining === 0);
            const meter = target.querySelector('meter');
            meter.max = Math.max(1, row.limit + row.bonusAvailable);
            meter.value = row.remaining;
            meter.setAttribute('aria-label', `${row.name} : chapelets disponibles`);
            const extra = target.querySelector('[data-quota-extra]');
            extra.hidden = row.bonusAvailable === 0;
            extra.textContent = `${format(row.bonusAvailable)} chapelets supplémentaires via vos bonus`;
            return target;
        });
        this.cardsTarget.replaceChildren(...cards);
        this.noticeTargets.forEach((target) => {
            target.textContent = !snapshot.assigned ? 'Votre distributeur doit vous attribuer un quota pour commander.'
                : snapshot.totalRemaining === 0 ? 'Votre quota est épuisé. Contactez votre distributeur.'
                : 'Le nombre de cartes par chapelet dépend du type. Les cadeaux sont hors quota.';
        });
        this.badgeTargets.forEach((badge) => {
            badge.dataset.state = snapshot.state;
        });
        this.dialogTarget.dataset.state = snapshot.state;
        if (changed) {
            this.announcementTargets.forEach((target) => {
                target.textContent = `Mon quota : ${snapshot.name}${snapshot.assigned ? `, ${format(snapshot.totalRemaining)} chapelets disponibles` : ''}.`;
            });
        }
        this.previous = signature;
    }

    open(event) {
        event.preventDefault();
        if (this.dialogTarget.open) return;
        this.trigger = event.currentTarget;
        this.dialogTarget.showModal();
        this.badgeTargets.forEach((badge) => badge.setAttribute('aria-expanded', 'true'));
        this.closeTarget.focus({ preventScroll: true });
        void this.refresh();
    }

    dismiss(event) {
        event.preventDefault();
        this.close();
    }

    close(restoreFocus = true) {
        if (this.hasDialogTarget && this.dialogTarget.open) this.dialogTarget.close();
        this.badgeTargets.forEach((badge) => badge.setAttribute('aria-expanded', 'false'));
        if (restoreFocus && this.trigger?.isConnected) this.trigger.focus({ preventScroll: true });
        this.trigger = null;
    }
}
