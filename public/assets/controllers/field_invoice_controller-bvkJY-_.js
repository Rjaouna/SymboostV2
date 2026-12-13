import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['dialog', 'review', 'payment', 'feedback', 'clientName', 'clientCode', 'quantity', 'lines',
        'ht', 'vat', 'total', 'paymentTotal', 'consent', 'submitButton', 'backButton', 'verifyButton',
        'closeButton', 'connection', 'stepOne', 'stepTwo', 'paidFields', 'zeroMessage'];
    static values = { clientId: String, userId: String, token: String };

    connect() {
        this.connected = true;
        this.working = false;
        this.active = false;
        this.reads = new Set();
        // A reload resumes by reading the receipt. It never resends a mutation.
        if (this.restore()) queueMicrotask(() => { if (this.connected) void this.open(); });
    }

    disconnect() {
        this.connected = false;
        for (const controller of this.reads) controller.abort();
        if (this.dialogTarget.open) this.dialogTarget.close();
    }

    get baseUrl() { return `/advinced/api/commandes/${encodeURIComponent(this.clientIdValue)}`; }
    get storageKey() { return `symboost.field-invoice.${this.userIdValue}.${this.clientIdValue}`; }

    async open() {
        if (this.active || !this.connected) return;
        this.active = true;
        this.element.dispatchEvent(new CustomEvent('field-invoice:busy', { bubbles: true, detail: { busy: true } }));
        this.dialogTarget.showModal();
        this.attempt = this.restore();
        this.quote = null;
        this.verifyButtonTarget.hidden = !this.attempt;
        this.consentTarget.checked = Boolean(this.attempt);
        this.dialogTarget.querySelectorAll('input[type="radio"]').forEach((input) => { input.checked = false; });
        this.feedbackTarget.hidden = true;
        this.setStep(1);
        this.setWorking(true);
        try {
            if (this.attempt) {
                this.quote = this.attempt.quote;
                this.renderQuote();
                this.setStep(2);
                const result = await this.status();
                if (!this.connected) return;
                if (result.completed) { await this.complete(result); return; }
                this.showUncertain();
            } else {
                const ids = JSON.parse(this.element.dataset.deliveryOrderIds || '[]');
                if (!ids.length) throw new Error('Aucune vente à facturer. Scannez les chapelets avant de valider.');
                this.quote = await this.loadQuote(ids);
                if (!this.connected) return;
                this.renderQuote();
                this.connectionTarget.textContent = 'Connexion et récapitulatif vérifiés auprès du serveur.';
            }
        } catch (error) {
            if (this.connected) this.feedback(error.message || 'Impossible de joindre le serveur. Vos ventes sont conservées.', true);
        } finally { this.setWorking(false); }
    }

    async loadQuote(ids) {
        const query = new URLSearchParams();
        ids.forEach((id) => query.append('orders[]', id));
        const payload = await this.request(`${this.baseUrl}/facturation?${query}`);
        if (!payload.quote?.fingerprint || !Number.isInteger(payload.quote.totalCents)) throw new Error('Le récapitulatif reçu est incomplet. Rouvrez la validation.');
        return payload.quote;
    }

    renderQuote() {
        const quote = this.quote;
        this.clientNameTarget.textContent = quote.client;
        this.clientCodeTarget.textContent = quote.code || '';
        this.quantityTarget.textContent = `${quote.quantity} SIM`;
        this.htTarget.textContent = this.money(quote.htCents);
        this.vatTarget.textContent = this.money(quote.vatCents);
        this.totalTarget.textContent = this.paymentTotalTarget.textContent = this.money(quote.totalCents);
        this.paidFieldsTarget.hidden = quote.totalCents === 0;
        this.zeroMessageTarget.hidden = quote.totalCents !== 0;
        this.linesTarget.replaceChildren(...quote.lines.map((line) => {
            const row = document.createElement('div');
            const icon = document.createElement('i');
            icon.className = 'bi bi-sim';
            icon.setAttribute('aria-hidden', 'true');
            const label = document.createElement('strong');
            label.textContent = line.label;
            const count = document.createElement('span');
            count.textContent = `${line.quantity} SIM`;
            row.append(icon, label, count);
            return row;
        }));
        if (this.attempt) {
            for (const input of this.dialogTarget.querySelectorAll('input[type="radio"]')) {
                input.checked = input.name === 'field_payment_method'
                    ? input.value === this.attempt.body.paymentMethod
                    : input.value === (this.attempt.body.paymentReceived ? 'received' : 'pending');
            }
        }
    }

    selection() {
        if (this.quote?.totalCents === 0) return { paymentMethod: 'Sans paiement', paymentReceived: true };
        const method = this.dialogTarget.querySelector('input[name="field_payment_method"]:checked')?.value;
        const state = this.dialogTarget.querySelector('input[name="field_payment_state"]:checked')?.value;
        return method && state ? { paymentMethod: method, paymentReceived: state === 'received' } : null;
    }

    update() {
        const ready = this.attempt || (this.quote && this.consentTarget.checked && (this.step === 1 || this.selection()));
        this.submitButtonTarget.disabled = this.working || !ready;
    }

    setStep(step) {
        this.step = step;
        this.reviewTarget.hidden = this.reviewTarget.inert = step !== 1;
        this.paymentTarget.hidden = this.paymentTarget.inert = step !== 2;
        this.stepOneTarget.toggleAttribute('aria-current', step === 1);
        this.stepTwoTarget.toggleAttribute('aria-current', step === 2);
        if (step === 1) this.stepOneTarget.setAttribute('aria-current', 'step');
        else this.stepTwoTarget.setAttribute('aria-current', 'step');
        this.submitButtonTarget.textContent = step === 1 ? 'Continuer vers le règlement →' : 'Valider et générer la facture';
        this.backButtonTarget.textContent = step === 1 ? 'Annuler' : '← Retour';
        this.dialogTarget.scrollTop = 0;
        (step === 1 ? this.reviewTarget : this.paymentTarget).scrollTop = 0;
        this.update();
    }

    back() {
        if (this.working || this.attempt) return;
        if (this.step === 1) this.cancel();
        else this.setStep(1);
    }

    async submit(event) {
        event.preventDefault();
        if (this.working || !this.quote || !this.consentTarget.checked) return;
        if (this.step === 1) { this.setStep(2); return; }
        const selection = this.selection();
        if (!this.attempt && !selection) return;
        const resuming = Boolean(this.attempt);
        this.setWorking(true);
        this.feedback('Vérification de la connexion et de la vente…');
        try {
            if (this.attempt) {
                const result = await this.status();
                if (!this.connected) return;
                if (result.completed) { await this.complete(result); return; }
            }
            // Read-only preflight immediately before issuing. No invoice exists at this stage.
            const fresh = await this.loadQuote(this.quote.orderIds);
            if (!this.connected) return;
            if (fresh.fingerprint !== this.quote.fingerprint) {
                if (this.attempt) throw new Error('Le récapitulatif a changé. Vérifiez le résultat de la tentative avant de poursuivre.');
                this.quote = fresh;
                this.consentTarget.checked = false;
                this.renderQuote();
                this.setStep(1);
                throw new Error('La vente a changé. Vérifiez le nouveau récapitulatif avant de confirmer.');
            }
            if (!this.attempt) {
                this.attempt = { quote: this.quote, body: { operationId: crypto.randomUUID(), orderIds: this.quote.orderIds,
                    fingerprint: this.quote.fingerprint, deliveryConfirmed: true, ...selection } };
                // Persist BEFORE sending: the same reference survives a refresh or a lost response.
                try { localStorage.setItem(this.storageKey, JSON.stringify(this.attempt)); }
                catch { this.attempt = null; throw new Error('Le navigateur ne permet pas de conserver la référence de validation. Activez le stockage du site puis réessayez.'); }
            }
            this.feedback('Création de la facture en cours…');
            const result = await this.request(`${this.baseUrl}/valider-livraison`, { method: 'POST', body: JSON.stringify(this.attempt.body) });
            if (!result.completed || result.operationId !== this.attempt.body.operationId) throw new Error('Le serveur n’a pas confirmé la facture.');
            if (this.connected) await this.complete(result);
        } catch (error) {
            if (!this.connected) return;
            // A first, explicit validation rejection is safe to correct. An ambiguous retry keeps its reference.
            if (!resuming && error.status >= 400 && error.status < 500) {
                this.forget();
                this.setStep(1);
                this.consentTarget.checked = false;
            }
            if (this.attempt) this.showUncertain();
            else this.feedback(error.message || 'Le serveur est indisponible. Aucune nouvelle validation n’a été envoyée.', true);
        } finally { this.setWorking(false); }
    }

    status() { return this.request(`${this.baseUrl}/facturation/${encodeURIComponent(this.attempt.body.operationId)}`); }

    async verify() {
        if (this.working || !this.attempt) return;
        this.setWorking(true);
        try {
            const result = await this.status();
            if (!this.connected) return;
            if (result.completed) await this.complete(result);
            else this.showUncertain('Aucune facture confirmée pour le moment. Vous pouvez vérifier à nouveau ou réessayer la même validation.');
        } catch (error) {
            if (this.connected) this.feedback('La vérification est indisponible. Votre référence est conservée ; vérifiez à nouveau avant de réessayer.', true);
        } finally { this.setWorking(false); }
    }

    showUncertain(message = 'La confirmation n’a pas pu être reçue. Vérifiez le résultat avant de réessayer. Votre référence de validation est conservée.') {
        this.feedback(message, true);
        this.verifyButtonTarget.hidden = false;
        this.submitButtonTarget.textContent = 'Réessayer la même validation';
        this.connectionTarget.textContent = 'Référence conservée · aucune nouvelle tentative automatique.';
    }

    async complete(result) {
        if (!result.completed || result.operationId !== this.attempt?.body.operationId
            || !Number.isInteger(result.invoiceId) || result.invoiceId < 1
            || typeof result.invoiceUrl !== 'string' || !/^\/(?!\/)/.test(result.invoiceUrl)) {
            throw new Error('La réponse de facturation est incomplète. Vérifiez le résultat avant de réessayer.');
        }
        this.forget();
        this.quote = null;
        this.setWorking(false);
        this.dialogTarget.close();
        this.closed();
        this.element.dispatchEvent(new CustomEvent('field-invoice:completed', { bubbles: true, detail: result }));
        mutation({ source: 'field-invoice', invoiceId: result.invoiceId });
        const workspace = window.__symBoostAsyncWorkspace;
        if (workspace) await workspace.open(result.invoiceUrl);
        else if (window.Turbo) window.Turbo.visit(result.invoiceUrl);
        else window.location.assign(result.invoiceUrl);
    }

    restore() {
        try {
            const attempt = JSON.parse(localStorage.getItem(this.storageKey));
            return attempt?.body?.operationId && attempt?.quote?.fingerprint ? attempt : null;
        } catch { return null; }
    }

    forget() {
        try { localStorage.removeItem(this.storageKey); } catch { /* The server still enforces uniqueness. */ }
        this.attempt = null;
        this.verifyButtonTarget.hidden = true;
    }

    cancel(event) {
        event?.preventDefault();
        if (this.working) return;
        this.dialogTarget.close();
    }

    closed() {
        if (!this.active) return;
        this.active = false;
        this.quote = null;
        this.element.dispatchEvent(new CustomEvent('field-invoice:busy', { bubbles: true, detail: { busy: false } }));
    }

    setWorking(working) {
        this.working = working;
        if (!this.connected) return;
        this.dialogTarget.setAttribute('aria-busy', String(working));
        this.closeButtonTarget.disabled = this.verifyButtonTarget.disabled = working;
        this.backButtonTarget.disabled = working || Boolean(this.attempt);
        this.dialogTarget.querySelectorAll('input').forEach((input) => { input.disabled = working || Boolean(this.attempt); });
        this.update();
    }

    feedback(message, error = false) {
        this.feedbackTarget.hidden = false;
        this.feedbackTarget.textContent = error ? userErrorMessage(message, 'La facturation n’a pas pu être confirmée. Vérifiez le résultat avant de réessayer.') : message;
        this.feedbackTarget.classList.toggle('is-error', error);
        this.feedbackTarget.setAttribute('role', error ? 'alert' : 'status');
        this.connectionTarget.textContent = error ? 'Vérifiez votre connexion ou votre session.' : 'Connexion au serveur en cours…';
    }

    async request(url, options = {}) {
        const controller = new AbortController();
        const writing = options.method === 'POST';
        if (!writing) this.reads.add(controller);
        const timer = setTimeout(() => controller.abort(), writing ? 25000 : 12000);
        try {
            const response = await safeFetch(url, { credentials: 'same-origin', cache: 'no-store', ...options, signal: controller.signal,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                    ...(writing ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.tokenValue } : {}) } });
            const data = await parseJson(response);
            if (!response.ok) {
                const error = new Error(data.error || 'Le serveur ne peut pas traiter la demande.');
                error.status = response.status;
                throw error;
            }
            return data;
        } catch (error) {
            if (error.name === 'AbortError' || error instanceof TypeError) {
                throw new Error(writing ? 'La confirmation du serveur n’a pas pu être reçue. Vérifiez le résultat avant de réessayer.'
                    : 'La connexion au serveur est indisponible. Vérifiez votre connexion Internet puis réessayez.');
            }
            throw error;
        } finally { clearTimeout(timer); this.reads.delete(controller); }
    }

    money(cents) { return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(cents / 100); }
}
