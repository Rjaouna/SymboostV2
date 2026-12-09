import { Controller } from '@hotwired/stimulus';

let stripeScript;

function loadStripe() {
    if (window.Stripe) return Promise.resolve(window.Stripe);
    if (stripeScript) return stripeScript;
    stripeScript = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://js.stripe.com/endive/stripe.js';
        script.async = true;
        const timer = window.setTimeout(() => fail(), 20000);
        const fail = () => {
            window.clearTimeout(timer);
            script.remove();
            reject(new Error('Stripe indisponible.'));
        };
        script.onerror = fail;
        script.onload = () => {
            window.clearTimeout(timer);
            if (window.Stripe) resolve(window.Stripe);
            else fail();
        };
        document.head.append(script);
    }).catch(error => { stripeScript = undefined; throw error; });
    return stripeScript;
}

export default class extends Controller {
    static values = { sessionUrl: String, returnUrl: String, token: String };
    static targets = ['mount', 'loading', 'message', 'error', 'retry', 'pay', 'payLabel', 'paymentError'];

    connect() {
        this.connected = true;
        this.beforeCache = () => this.suspend();
        document.addEventListener('turbo:before-cache', this.beforeCache);
        this.start();
    }

    disconnect() {
        document.removeEventListener('turbo:before-cache', this.beforeCache);
        this.suspend();
    }

    suspend() {
        this.connected = false;
        this.busy = false;
        this.generation = (this.generation || 0) + 1;
        this.request?.abort();
        this.destroyCheckout();
    }

    destroyCheckout() {
        const checkout = this.checkout;
        this.checkout = null;
        checkout?.destroy();
        this.actions = null;
        this.expected = null;
        this.confirming = false;
        this.uncertain = false;
        if (this.hasPayTarget) { this.payTarget.disabled = true; this.payTarget.hidden = true; }
        this.mountTarget.replaceChildren();
    }

    localUrl(value) {
        const url = new URL(value, window.location.href);
        if (url.origin !== window.location.origin) throw new Error('Adresse invalide.');
        return url.href;
    }

    async start(event) {
        event?.preventDefault();
        if (!this.connected || this.busy) return;
        this.busy = true;
        const generation = this.generation = (this.generation || 0) + 1;
        const active = () => this.connected && this.generation === generation;
        this.request = new AbortController();
        this.element.setAttribute('aria-busy', 'true');
        this.errorTarget.hidden = true;
        this.retryTarget.hidden = true;
        this.loadingTarget.hidden = false;
        this.messageTarget.textContent = 'Chargement du formulaire sécurisé…';
        this.destroyCheckout();
        try {
            const endpoint = this.localUrl(this.sessionUrlValue);
            const Stripe = await loadStripe();
            if (!active()) return;
            const response = await fetch(endpoint, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: this.request.signal,
                headers: {Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest'},
                body: new URLSearchParams({_token: this.tokenValue}),
            });
            const payload = await response.json();
            if (!active()) return;
            if (!response.ok) throw new Error('Formulaire indisponible.');
            if (['paid', 'expired'].includes(payload.status)) {
                this.complete();
                return;
            }
            if (payload.status === 'processing') {
                this.messageTarget.textContent = 'Votre paiement est en cours de confirmation. Vous pouvez vérifier son état ci-dessous.';
                return;
            }
            if (payload.status !== 'pending' || !payload.clientSecret || !payload.publishableKey) throw new Error('Réponse invalide.');
            const stripe = Stripe(payload.publishableKey, {locale: 'fr'});
            if (payload.integration === 'elements') {
                await this.mountElements(stripe, payload, generation);
                return;
            }
            const checkout = await stripe.createEmbeddedCheckoutPage({
                fetchClientSecret: async () => payload.clientSecret,
                onComplete: () => { if (active()) this.complete(); },
            });
            if (!active()) { checkout.destroy(); return; }
            this.checkout = checkout;
            this.mountTarget.hidden = false;
            checkout.mount(this.mountTarget);
            this.loadingTarget.hidden = true;
        } catch (error) {
            if (!active() || error.name === 'AbortError') return;
            if (['127.0.0.1', 'localhost'].includes(window.location.hostname)) {
                console.warn('Stripe form initialization failed:', String(error.message || error).replace(/(?:cs_(?:test|live)_|(?:sk|pk|rk)_(?:test|live)_|whsec_)[A-Za-z0-9_]+/g, '[redacted]'));
            }
            this.destroyCheckout();
            this.loadingTarget.hidden = true;
            this.errorTarget.hidden = false;
            this.retryTarget.hidden = false;
        } finally {
            if (active()) {
                this.busy = false;
                this.element.removeAttribute('aria-busy');
            }
        }
    }

    async mountElements(stripe, payload, generation) {
        const active = () => this.connected && this.generation === generation;
        const sdk = stripe.initCheckoutElementsSdk({
            clientSecret: payload.clientSecret,
            // customer_email is already fixed on the server; the SDK must not update it.
            elementsOptions: {
                appearance: {theme: 'stripe', variables: {
                    colorPrimary: '#b4072f', colorText: '#17181b', colorDanger: '#b4072f',
                    colorTextSecondary: '#62656c', fontFamily: 'Arial, Helvetica, sans-serif', fontSizeBase: '16px', borderRadius: '6px', spacingUnit: '5px',
                }, rules: {'.Input': {borderColor: '#d5d8df', boxShadow: 'none'}, '.Input:focus': {borderColor: '#b4072f', boxShadow: '0 0 0 2px #b4072f15'}, '.Label': {color: '#454950', fontSize: '14px', fontWeight: '500'}}},
                savedPaymentMethod: {enableSave: 'never', enableRedisplay: 'never'},
            },
        });
        const loaded = await sdk.loadActions();
        if (!active()) return;
        if (loaded.type !== 'success') throw new Error(loaded.error?.message || 'Formulaire indisponible.');
        this.actions = loaded.actions;
        this.expected = {amount: payload.amountCents, currency: payload.currency};
        const element = sdk.createPaymentElement({
            layout: 'tabs', fields: {billingDetails: {email: 'never', name: 'always'}},
            wallets: {applePay: 'never', googlePay: 'never', link: 'never'},
        });
        this.checkout = {destroy: () => element.destroy()};
        // The SDK has no off/destroy method; the observer must not retain a departed controller.
        const reference = new WeakRef(this);
        sdk.on('change', session => {
            const controller = reference.deref();
            if (controller?.connected && controller.generation === generation && controller.actions) controller.renderSession(session);
        });
        element.on('ready', () => {
            if (!active()) return;
            this.loadingTarget.hidden = true;
            this.payTarget.hidden = false;
        });
        element.on('loaderror', event => {
            if (!active()) return;
            if (['127.0.0.1', 'localhost'].includes(window.location.hostname)) {
                console.warn('Stripe card frame failed:', String(event.error?.message || 'Unknown frame error').replace(/(?:cs_(?:test|live)_|(?:sk|pk|rk)_(?:test|live)_|whsec_)[A-Za-z0-9_]+/g, '[redacted]'));
            }
            this.destroyCheckout();
            this.loadingTarget.hidden = true;
            this.errorTarget.hidden = false;
            this.retryTarget.hidden = false;
        });
        this.mountTarget.hidden = false;
        element.mount(this.mountTarget);
        this.renderSession(this.actions.getSession());
    }

    renderSession(session) {
        const total = session.total?.total;
        this.amountValid = !!this.expected && session.currency === this.expected.currency
            && session.minorUnitsAmountDivisor === 100 && total?.minorUnitsAmount === this.expected.amount && typeof total.amount === 'string';
        if (!this.amountValid) {
            this.payTarget.disabled = true;
            this.paymentErrorTarget.textContent = 'Le montant du paiement a changé. Vérifiez votre commande avant de poursuivre.';
            this.paymentErrorTarget.hidden = false;
            return;
        }
        // Stripe requires reading and displaying its current total before confirmation.
        this.payLabelTarget.textContent = this.confirming ? 'Paiement en cours…' : `Payer ${total.amount}`;
        this.payTarget.disabled = !session.canConfirm || this.confirming || this.uncertain;
        if (['complete', 'expired'].includes(session.status?.type)) this.complete();
    }

    async pay(event) {
        event.preventDefault();
        if (!this.connected || this.confirming || this.uncertain || !this.actions || !this.amountValid) return;
        const session = this.actions.getSession();
        this.renderSession(session);
        if (!this.actions || !this.amountValid || !session.canConfirm) return;
        const generation = this.generation;
        const active = () => this.connected && this.generation === generation;
        this.confirming = true;
        this.paymentErrorTarget.hidden = true;
        this.renderSession(session);
        try {
            // return_url and customer_email are fixed when the server creates the session.
            // Endive rejects attempts to override either value during confirmation.
            const result = await this.actions.confirm({
                redirect: 'if_required',
            });
            if (!active()) return;
            if (result.type === 'success') { this.complete(); return; }
            this.paymentErrorTarget.textContent = result.error?.message || 'Le paiement n’a pas pu être confirmé. Vérifiez votre carte.';
            this.paymentErrorTarget.hidden = false;
        } catch (error) {
            if (!active()) return;
            if (['127.0.0.1', 'localhost'].includes(window.location.hostname)) {
                console.warn('Stripe payment confirmation failed:', String(error?.message || error).replace(/(?:cs_(?:test|live)_|(?:sk|pk|rk)_(?:test|live)_|whsec_)[A-Za-z0-9_]+/g, '[redacted]'));
            }
            this.uncertain = true;
            this.paymentErrorTarget.textContent = 'La réponse du paiement n’a pas pu être reçue. Cliquez sur « Vérifier le paiement » avant de réessayer.';
            this.paymentErrorTarget.hidden = false;
        } finally {
            if (active()) {
                this.confirming = false;
                if (this.actions) this.renderSession(this.actions.getSession());
            }
        }
    }

    complete() {
        const url = this.localUrl(this.returnUrlValue);
        this.generation = (this.generation || 0) + 1;
        this.destroyCheckout();
        this.loadingTarget.hidden = false;
        this.messageTarget.textContent = 'Vérification de votre paiement…';
        // Only the server can confirm the order and invoice after a fresh Stripe API read.
        window.location.replace(url);
    }
}
