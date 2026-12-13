import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';
import { celebrateGift } from '../lib/gift_celebration.js';

export default class extends Controller {
    static values = { url: String, token: String };
    static targets = ['panel', 'campaign', 'title', 'description', 'feedback', 'documents', 'order', 'invoice', 'credit', 'actions', 'countdownLabel', 'countdown', 'open', 'dismiss'];

    connect() {
        this.connected = true;
        this.timer = window.setInterval(() => this.tick(), 250);
        this.poll();
    }

    disconnect() {
        this.giftCelebration?.();
        this.connected = false;
        window.clearTimeout(this.pollTimer);
        window.clearInterval(this.timer);
        this.pollRequest?.abort();
        this.claimRequest?.abort();
    }

    visibility() {
        window.clearTimeout(this.pollTimer);
        if (!document.hidden) { this.tick(); this.poll(); }
    }

    async poll() {
        if (!this.connected || document.hidden || this.polling || this.busy || this.won) return;
        this.polling = true;
        const request = new AbortController();
        this.pollRequest = request;
        const timeout = window.setTimeout(() => request.abort(), 10000);
        const started = performance.now();
        let delay = 12000;
        try {
            const response = await safeFetch(this.urlValue, { cache: 'no-store', signal: request.signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (response.redirected || !response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Disponibilité temporairement indisponible.');
            const result = await parseJson(response);
            if (!this.connected || this.busy || this.won) return;
            this.serverTime = Date.parse(result.serverNow) + (performance.now() - started) / 2;
            this.clockStarted = performance.now();
            if (!Number.isFinite(this.serverTime)) throw new Error('Date serveur invalide.');
            this.render(result.gift);
        } catch (error) {
            delay = 30000;
            if (this.gift && error.name !== 'AbortError') this.feedback('Connexion interrompue. Nouvelle vérification dans un instant.', 'warning');
        } finally {
            window.clearTimeout(timeout);
            this.polling = false;
            if (this.connected && !this.won && !this.busy) this.pollTimer = window.setTimeout(() => this.poll(), delay);
        }
    }

    render(gift) {
        const changed = this.gift?.id !== gift?.id;
        this.gift = gift;
        this.panelTarget.hidden = !gift;
        if (!gift) return;
        if (changed) {
            this.blocked = false;
            this.panelTarget.classList.remove('is-won', 'is-opening');
            this.titleTarget.textContent = 'Un cadeau surprise vous attend !';
            this.feedback('');
            this.actionsTarget.hidden = false;
            this.documentsTarget.hidden = true;
            this.dismissTarget.hidden = true;
        }
        this.campaignTarget.textContent = gift.campaign;
        this.descriptionTarget.textContent = `${gift.chapelets} chapelet${gift.chapelets > 1 ? 's' : ''} de ${gift.name} offert${gift.chapelets > 1 ? 's' : ''}, soit ${gift.quantity} SIM hors quota.`;
        this.tick();
    }

    tick() {
        if (!this.gift || this.won || this.busy) return;
        const now = this.serverTime + performance.now() - this.clockStarted;
        if (now >= Date.parse(this.gift.endsAt)) {
            this.panelTarget.hidden = true;
            this.gift = null;
            return;
        }
        const expired = now >= Date.parse(this.gift.claimUntil);
        const remaining = Math.max(0, Math.ceil((Date.parse(expired ? this.gift.endsAt : this.gift.claimUntil) - now) / 1000));
        this.countdownTarget.textContent = `${String(Math.floor(remaining / 60)).padStart(2, '0')}:${String(remaining % 60).padStart(2, '0')}`;
        this.countdownLabelTarget.textContent = expired ? 'Fin de l’apparition dans' : 'À réclamer dans';
        this.openTarget.disabled = expired || this.blocked;
        if (expired && !this.blocked) this.feedback('Le délai pour réclamer ce cadeau est terminé.', 'warning');
    }

    async claim() {
        if (!this.gift || this.busy || this.won || this.openTarget.disabled) return;
        this.busy = true;
        window.clearTimeout(this.pollTimer);
        this.openTarget.disabled = true;
        this.feedback('Vérification de votre cadeau…');
        this.panelTarget.classList.add('is-opening');
        const request = new AbortController();
        this.claimRequest = request;
        const timeout = window.setTimeout(() => request.abort(), 20000);
        try {
            const response = await safeFetch(this.gift.claimUrl, { method: 'POST', signal: request.signal,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.tokenValue, 'X-Requested-With': 'XMLHttpRequest' } });
            if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Votre session a expiré. Actualisez la page.');
            const result = await parseJson(response);
            if (!response.ok || !result.success) {
                this.blocked = !result.retryable;
                throw new Error(result.message || 'Ce cadeau n’est plus disponible.');
            }
            if (this.connected) this.showWin(result.win);
        } catch (error) {
            if (this.connected) this.feedback(error.name === 'AbortError' ? 'La confirmation tarde. Réessayez : votre gain ne sera pas créé en double.' : error.message, 'error');
        } finally {
            window.clearTimeout(timeout);
            this.busy = false;
            if (this.connected) {
                this.panelTarget.classList.remove('is-opening');
                this.tick();
                if (!this.won) this.pollTimer = window.setTimeout(() => this.poll(), 12000);
            }
        }
    }

    feedback(message, level = 'info') {
        this.feedbackTarget.textContent = level === 'error' ? userErrorMessage(message, 'Une difficulté temporaire est survenue.') : message;
        ['error', 'warning', 'success'].forEach((value) => this.feedbackTarget.classList.toggle(`is-${value}`, level === value));
    }

    showWin(win) {
        this.won = true;
        this.panelTarget.classList.add('is-won');
        this.titleTarget.textContent = 'Félicitations, votre cadeau est gagné !';
        this.descriptionTarget.textContent = `${win.chapelets} chapelet${win.chapelets > 1 ? 's' : ''} de ${win.name}, soit ${win.quantity} SIM offertes hors quota.`;
        this.feedback(`Commande ${win.orderNumber} créée. Facture et avoir disponibles, rien à payer.`, 'success');
        this.actionsTarget.hidden = true;
        this.documentsTarget.hidden = false;
        this.dismissTarget.hidden = false;
        this.orderTarget.href = win.orderUrl;
        this.invoiceTarget.href = win.invoiceUrl;
        this.creditTarget.href = win.creditUrl;
        this.giftCelebration?.();
        this.giftCelebration = celebrateGift(this.element);
    }

    dismiss() {
        this.giftCelebration?.();
        this.won = false;
        this.gift = null;
        this.panelTarget.hidden = true;
        this.poll();
    }
}
