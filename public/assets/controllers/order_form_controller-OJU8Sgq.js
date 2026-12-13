import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import Swup from 'swup';
import { announce, disposeUi, fetchHtml, initializeContent, mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['shippingPreview', 'form', 'feedback', 'confirmation', 'submit', 'previewType', 'previewQuantity', 'previewCards', 'previewTotal', 'previewTotalLabel', 'previewPricing', 'previewBaseTotal', 'previewDiscount', 'previewDiscountLabel', 'previewDetails', 'previewEmpty', 'previewVisuals', 'previewIcon', 'availability', 'success', 'product', 'previewSubtotal', 'quotaSelection', 'previewBundleLabel'];

    connect() {
        this.connected = true;
        this.pageTitle = document.title;
        const historyState = window.history.state;
        this.swup = new Swup({
            containers: ['#order-step'], linkSelector: '#order-step a[data-order-swup]',
            animationSelector: '.transition-order', animationScope: 'containers',
            cache: false, animateHistoryBrowsing: false, skipPopStateHandling: () => true,
        });
        // The assistant lives inside a Turbo page or modal; its steps have local
        // history. Keep the surrounding page's URL, scroll and Turbo history intact.
        window.history.replaceState(historyState, '', window.location.href);
        this.swup.hooks.before('visit:start', (visit) => { visit.history.popstate = true; visit.scroll.reset = false; });
        this.swup.hooks.replace('page:load', async (visit) => {
            const pageUrl = window.location.pathname + window.location.search;
            try {
                const result = await fetchHtml(visit.to.url, { signal: this.getController.signal });
                if (!result.page.querySelector('#order-step') || !result.page.body.classList.contains('sb-authenticated')) {
                    throw new Error('Votre session a expiré. Reconnectez-vous avant de continuer.');
                }
                return { url: pageUrl, html: result.html };
            } catch (error) {
                visit.meta.error = error.message;
                return { url: pageUrl, html: '<div id="order-step"></div>' };
            }
        });
        this.swup.hooks.replace('content:replace', (visit, args, replace) => {
            if (visit.meta.error) { this.swup.classes.remove('is-leaving'); return; }
            disposeUi(this.step);
            return replace(visit, args);
        });
        this.swup.hooks.replace('content:scroll', () => this.scrollToStep());
        this.swup.hooks.on('page:view', (visit) => {
            document.title = this.pageTitle;
            if (!this.connected) return;
            if (visit.meta.error) { this.feedback(visit.meta.error, true); return; }
            initializeContent(this.element);
            this.update();
            if (this.workspace?.dirty) this.formTarget.setAttribute('data-sb-dirty', 'true');
            this.step.querySelector('.sb-surprise-step-title')?.focus({ preventScroll: true });
        });
        this.update();
    }

    disconnect() {
        this.connected = false;
        this.getController?.abort();
        this.swup?.visit.abort();
        void this.swup?.destroy();
    }

    get step() { return this.element.querySelector('#order-step'); }
    get workspace() {
        const workspace = window.__symBoostAsyncWorkspace;
        return workspace?.dialog?.open && workspace.content?.contains(this.element) ? workspace : null;
    }

    selection() {
        if (this.hasProductTarget) {
            const lines = this.productTargets.map((row) => ({
                id: row.dataset.id, name: row.dataset.name,
                remaining: Number(row.dataset.remaining), price: Number(row.dataset.price),
                unitPriceCents: Number(row.dataset.unitPriceCents ?? Math.round(Number(row.dataset.price) * 100)),
                baseUnitPriceCents: Number(row.dataset.baseUnitPriceCents ?? row.dataset.unitPriceCents ?? Math.round(Number(row.dataset.price) * 100)),
                discountBasisPoints: Number(row.dataset.discountBasisPoints || 0),
                cardsPerBundle: Number(row.dataset.cardsPerBundle || 5),
                quantity: Number(row.querySelector('[data-order-quantity]')?.value || 0),
                disabled: row.querySelector('[data-order-quantity]')?.disabled,
                image: row.querySelector('img'),
            })).filter((line) => !line.disabled && line.quantity !== 0);
            const used = new Map();
            const validType = lines.length > 0 && lines.every((line) => line.remaining > 0);
            const validQuantity = validType && lines.every((line) => {
                used.set(line.id, (used.get(line.id) || 0) + line.quantity);
                return Number.isInteger(line.quantity) && line.quantity > 0 && line.quantity <= 10000 && used.get(line.id) <= line.remaining
                    && Number.isInteger(line.cardsPerBundle) && line.cardsPerBundle >= 1 && line.cardsPerBundle <= 1000;
            });
            const totalCents = lines.reduce((sum, line) => sum + line.quantity * line.cardsPerBundle * line.unitPriceCents, 0);
            const baseTotalCents = lines.reduce((sum, line) => sum + line.quantity * line.cardsPerBundle * line.baseUnitPriceCents, 0);
            const rates = new Set(lines.map((line) => line.discountBasisPoints));
            return { lines, validType, validQuantity, type: lines.length ? 'cart' : '', name: lines.map((line) => line.name).join(' + '),
                quantity: lines.reduce((sum, line) => sum + line.quantity, 0), simQuantity: lines.reduce((sum, line) => sum + line.quantity * line.cardsPerBundle, 0),
                total: totalCents / 100, baseTotal: baseTotalCents / 100,
                discount: (baseTotalCents - totalCents) / 100, discountBasisPoints: rates.size === 1 ? lines[0].discountBasisPoints : 0,
                remaining: lines.length === 1 ? lines[0].remaining : 0 };
        }
        const type = this.formTarget.elements.namedItem('simType');
        const selected = type?.selectedOptions?.[0];
        const quantity = Number(this.formTarget.elements.namedItem('quantity')?.value || 0);
        return {
            type: type?.value || '', quantity,
            cardsPerBundle: Number(selected?.dataset.cardsPerBundle ?? this.step.dataset.cardsPerBundle ?? 5),
            name: selected?.dataset.name || this.step.dataset.typeName,
            price: Number(selected?.dataset.price ?? this.step.dataset.price),
            remaining: Number(selected?.dataset.remaining ?? this.step.dataset.remaining),
        };
    }

    update(event) {
        if (!this.hasFormTarget) return;
        const selected = this.selection();
        const validType = selected.validType ?? (Boolean(selected.type) && selected.remaining > 0);
        const validQuantity = selected.validQuantity ?? (validType && Number.isInteger(selected.quantity) && selected.quantity > 0 && selected.quantity <= selected.remaining);
        const cards = validQuantity ? (selected.simQuantity ?? selected.quantity * selected.cardsPerBundle) : 0;
        const step = Number(this.step.dataset.step);
        this.previewTypeTarget.textContent = validType ? selected.name : 'Ajoutez vos cartes';
        if (this.hasPreviewVisualsTarget) {
            const pictures = (selected.lines || []).slice(0, 3).map((line) => line.image?.cloneNode(true)).filter(Boolean);
            this.previewVisualsTarget.replaceChildren(...pictures);
            this.previewVisualsTarget.hidden = !pictures.length;
            if (this.hasPreviewIconTarget) this.previewIconTarget.hidden = Boolean(pictures.length);
        }
        if (this.hasPreviewQuantityTarget) this.previewQuantityTarget.textContent = validQuantity ? String(selected.quantity) : '';
        if (this.hasPreviewCardsTarget) this.previewCardsTarget.textContent = validQuantity ? String(cards) : '';
        if (this.hasPreviewTotalTarget) this.previewTotalTarget.textContent = validQuantity
            ? new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(selected.total ?? cards * selected.price) : '';
        const hasDiscount = validQuantity && (selected.discountBasisPoints > 0 || selected.discount > 0);
        if (this.hasPreviewPricingTarget) this.previewPricingTarget.hidden = !hasDiscount;
        const money = (amount) => new Intl.NumberFormat('fr-FR', {style: 'currency', currency: 'EUR'}).format(amount);
        // Presentation only: use the existing totals and selection without changing validation.
        if (this.hasPreviewSubtotalTarget) {
            this.previewSubtotalTarget.textContent = money(validQuantity ? selected.baseTotal : 0);
            if (!validQuantity) this.previewTotalTarget.textContent = money(0);
        }
        if (this.hasQuotaSelectionTarget) this.quotaSelectionTarget.textContent = `${validQuantity ? selected.quantity : 0} chapelet${validQuantity && selected.quantity === 1 ? '' : 's'}`;
        if (this.hasPreviewBundleLabelTarget) this.previewBundleLabelTarget.textContent = selected.quantity === 1 ? 'chapelet' : 'chapelets';
        if (this.hasPreviewBaseTotalTarget) this.previewBaseTotalTarget.textContent = hasDiscount ? money(selected.baseTotal) : '';
        if (this.hasPreviewDiscountTarget) this.previewDiscountTarget.textContent = hasDiscount ? `−${money(selected.discount)}` : '';
        if (this.hasPreviewDiscountLabelTarget) this.previewDiscountLabelTarget.textContent = selected.discountBasisPoints > 0
            ? `Remise quota (−${new Intl.NumberFormat('fr-FR', {maximumFractionDigits: 2}).format(selected.discountBasisPoints / 100)} %)` : 'Remise quota';
        if (this.hasPreviewTotalLabelTarget) this.previewTotalLabelTarget.textContent = hasDiscount ? 'Total TTC après remise' : 'Total TTC';
        if (this.hasPreviewDetailsTarget) this.previewDetailsTarget.hidden = !validQuantity;
        if (this.hasPreviewEmptyTarget) this.previewEmptyTarget.hidden = validQuantity;
        const remaining = step === 2 && validQuantity ? selected.remaining - selected.quantity : selected.remaining;
        this.availabilityTarget.textContent = selected.lines ? `${selected.lines.length} type${selected.lines.length > 1 ? 's' : ''} de cartes`
            : (validType ? `${remaining} chapelet${remaining > 1 ? 's' : ''}` : 'Ajoutez vos cartes');
        this.step.querySelectorAll('[data-order-remaining]').forEach((element) => {
            const line = selected.lines?.find((line) => line.id === element.dataset.orderRemaining);
            if (line) element.textContent = `${line.remaining - (step === 2 && validQuantity ? line.quantity : 0)} chapelets`;
        });
        if (this.hasProductTarget && step === 1) {
            this.productTargets.forEach((row) => {
                const input = row.querySelector('[data-order-quantity]');
                const quantity = Number(input.value || 0);
                const valid = Number.isInteger(quantity) && quantity >= 0 && quantity <= Number(input.max);
                row.classList?.toggle('is-selected', !input.disabled && quantity > 0);
                const minus = row.querySelector('[data-delta="-1"]');
                const plus = row.querySelector('[data-delta="1"]');
                if (minus) minus.disabled = input.disabled || quantity <= 0;
                if (plus) plus.disabled = input.disabled || quantity >= Number(input.max);
                const cards = row.querySelector('[data-order-line-cards]');
                const total = row.querySelector('[data-order-line-total]');
                const size = Number(row.dataset.cardsPerBundle || 5);
                if (cards) cards.textContent = `${valid ? quantity * size : 0} SIM`;
                if (total) total.textContent = new Intl.NumberFormat('fr-FR', {style: 'currency', currency: 'EUR'}).format(valid ? quantity * size * Number(row.dataset.price) : 0);
            });
            if (event?.type === 'input') this.feedback(validType && !validQuantity ? 'Vérifiez les quantités : nombres entiers et quotas disponibles.' : '', validType && !validQuantity, false);
        }
        const shipping = this.formTarget.elements.namedItem('shippingAddress');
        if (shipping) this.updateShippingLinks();
        if (this.hasShippingPreviewTarget) this.shippingPreviewTarget.textContent = shipping?.selectedOptions?.[0]?.dataset.summary || 'Ajoutez une adresse pour recevoir votre commande.';
        this.submitTarget.disabled = Boolean(this.busy || this.navigating || this.done)
            || !validQuantity || (shipping && !shipping.value) || (step === 2 && !this.confirmationTarget.checked);
        this.step.querySelectorAll('a[data-order-step]').forEach((link) => {
            const url = new URL(link.href);
            if (selected.lines) {
                for (const key of [...url.searchParams.keys()]) if (key.startsWith('types[') || key.startsWith('quantities[')) url.searchParams.delete(key);
                selected.lines.forEach((line) => { url.searchParams.append('types[]', line.id); url.searchParams.set(`quantities[${line.id}]`, String(line.quantity)); });
            } else {
                url.searchParams.set('simType', selected.type);
                url.searchParams.set('quantity', String(selected.quantity));
            }
            if (shipping) url.searchParams.set('shippingAddress', shipping.value);
            link.href = url.href;
        });
    }

    updateShippingLinks() {
        if (!this.hasFormTarget) return;
        const formData = new FormData(this.formTarget);
        const back = new URL(this.formTarget.action, window.location.href);
        back.search = '';
        for (const [key, value] of formData) {
            if (['_draft', 'types[]', 'shippingAddress'].includes(key) || /^quantities\[[0-9]+\]$/.test(key)) back.searchParams.append(key, value);
        }
        back.searchParams.set('step', '1');
        this.step.querySelectorAll('[data-order-shipping-manage]').forEach((link) => {
            const url = new URL(link.href, window.location.href);
            url.searchParams.set('returnTo', back.pathname + back.search);
            link.href = url.href;
        });
    }

    preset(event) {
        if (this.busy || this.navigating) return;
        const input = this.formTarget.elements.namedItem('quantity');
        input.value = event.currentTarget.dataset.quantity;
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    adjust(event) {
        if (this.busy || this.navigating) return;
        const input = event.currentTarget.closest('[data-order-form-target="product"]').querySelector('[data-order-quantity]');
        if (input.disabled) return;
        input.value = String(Math.max(0, Math.min(Number(input.max), (Number(input.value) || 0) + Number(event.currentTarget.dataset.delta))));
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    async go(event) {
        event.preventDefault();
        if (this.busy || this.navigating || this.done) return;
        await this.navigate(event.currentTarget.href);
    }

    async navigate(href) {
        const url = new URL(href, window.location.href);
        if (url.origin !== window.location.origin || this.navigating) return;
        this.navigating = true;
        this.element.setAttribute('aria-busy', 'true');
        this.update();
        this.getController = new AbortController();
        try {
            const visit = this.swup.createVisit({ to: url.pathname + url.search });
            await this.swup.performNavigation(visit);
            if (this.workspace && !visit.meta.error) this.workspace.panelUrl = url.href;
        } finally {
            if (this.connected) { this.navigating = false; this.element.removeAttribute('aria-busy'); this.update(); }
        }
    }

    async submit(event) {
        event.preventDefault();
        if (this.busy || this.navigating || this.done || !this.formTarget.reportValidity()) return;
        const form = this.formTarget;
        if (form.method.toLowerCase() === 'get' && this.hasProductTarget && !this.selection().validQuantity) {
            this.feedback('Ajoutez des chapelets dans la limite de vos quotas pour continuer.', true);
            return;
        }
        const data = new FormData(form);
        if (form.method.toLowerCase() === 'get') {
            const url = new URL(form.action, window.location.href);
            url.search = new URLSearchParams(data).toString();
            await this.navigate(url.href);
            return;
        }
        this.busy = true;
        const workspace = this.workspace;
        if (workspace) workspace.panelBusy = true;
        this.element.setAttribute('aria-busy', 'true');
        this.update();
        this.feedback('Enregistrement de votre commande…');
        try {
            // Only the final confirmation writes. Never cancel or automatically
            // retry it; its session draft identifies a deliberate duplicate request.
            const response = await safeFetch(form.action, { method: 'POST', credentials: 'same-origin', body: data,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const result = await parseJson(response);
            if (!response.ok || !result.success) throw new Error(result.message || 'La commande n’a pas pu être enregistrée.');
            if (result.checkoutUrl) {
                const target = new URL(result.checkoutUrl, window.location.href);
                if (!(target.origin === window.location.origin || (target.protocol === 'https:' && target.hostname === 'checkout.stripe.com'))) throw new Error('Le lien de paiement est invalide.');
                this.done = true;
                if (!this.connected) return;
                if (workspace) workspace.dirty = false;
                window.location.assign(target.href);
                return;
            }
            this.done = true;
            if (!this.connected) return;
            const detail = this.safeUrl(result.orderUrl);
            const list = this.safeUrl(result.ordersUrl);
            if (workspace) workspace.dirty = false;
            this.step.replaceChildren(this.successTarget.content.cloneNode(true));
            this.step.querySelector('[data-order-success-message]').textContent = result.message;
            this.step.querySelector('[data-order-success-number]').textContent = result.orderNumber;
            this.step.querySelector('[data-order-success-detail]').href = detail;
            this.step.querySelector('[data-order-success-list]').href = list;
            this.step.querySelector('h2').focus({ preventScroll: true });
            this.scrollToStep();
            mutation({ source: 'reseller-order' });
            if (workspace) {
                try { await workspace.refresh(workspace.originUrl); }
                catch { announce('Commande enregistrée. La liste n’a pas pu être actualisée.', true); }
            }
            announce(result.message);
        } catch (error) {
            if (this.connected) this.feedback(userErrorMessage(error, 'La commande n’a pas pu être confirmée. Vérifiez vos commandes avant de réessayer.'), true);
        } finally {
            this.busy = false;
            if (workspace) workspace.panelBusy = false;
            if (this.connected) { this.element.removeAttribute('aria-busy'); this.update(); }
        }
    }

    safeUrl(value) {
        const url = new URL(value, window.location.href);
        if (url.origin !== window.location.origin || !['http:', 'https:'].includes(url.protocol)) throw new Error('Le lien de suivi est indisponible. Consultez vos commandes.');
        return url.href;
    }

    feedback(message, error = false, focus = error) {
        if (!this.hasFeedbackTarget) return;
        this.feedbackTarget.textContent = error ? userErrorMessage(message) : message;
        this.feedbackTarget.classList.toggle('is-error', error);
        if (focus) this.feedbackTarget.focus({ preventScroll: true });
    }

    scrollToStep() {
        if (this.workspace) this.workspace.content.scrollTop = 0;
        else this.element.scrollIntoView({ block: 'start', behavior: 'auto' });
    }
}
