import * as Turbo from '@hotwired/turbo';
import { commercialSkeleton } from './commercial_skeleton.js';
import { renderErrorState, safeFetch, userErrorMessage } from '../lib/error_state.js';
import { announce, captureTables, confirmAction, disposeUi, fetchHtml, initializeContent, mutation } from './async_ui.js';

// An HTML enhancement: the same routes, CSRF fields and server validation also
// work without JavaScript. Controllers owning a submit keep their JSON workflow.
export class AsyncWorkspace {
    constructor() {
        this.pendingForms = new WeakSet();
        this.panelHistory = [];
        document.addEventListener('click', (event) => this.click(event), true);
        document.addEventListener('submit', (event) => this.submit(event), true);
        document.addEventListener('input', (event) => {
            if (event.target.closest('form')?.hasAttribute('data-sb-ignore-dirty')) return;
            if (event.target.closest('form')?.method === 'get') return;
            if (this.dialog?.contains(event.target)) { this.dirty = true; event.target.closest('form')?.setAttribute('data-sb-dirty', 'true'); }
        });
        document.addEventListener('change', (event) => {
            if (event.target.closest('form')?.hasAttribute('data-sb-ignore-dirty')) return;
            if (event.target.closest('form')?.method === 'get') return;
            if (this.dialog?.contains(event.target)) { this.dirty = true; event.target.closest('form')?.setAttribute('data-sb-dirty', 'true'); }
        });
        document.addEventListener('turbo:before-cache', () => {
            this.getController?.abort();
            this.refreshController?.abort();
            this.dialog?.close();
            disposeUi(document);
        });
        document.addEventListener('turbo:before-visit', (event) => this.beforeVisit(event));
        document.addEventListener('sb:refresh-workspace', (event) => {
            void this.refresh(event.detail?.url).catch((error) => announce(error.message, true));
        });
        document.addEventListener('sb:mutation', (event) => {
            if (event.detail?.source === 'field-invoice') {
                void this.refresh().catch((error) => announce(error.message, true));
            }
        });
    }

    get dialog() { return document.getElementById('sb-entity-dialog'); }
    get content() { return this.dialog?.querySelector('[data-entity-content]'); }

    async click(event) {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (event.target.closest('[data-sb-panel-back]') && this.dialog?.open) {
            event.preventDefault();
            const previous = this.panelHistory.at(-1);
            if (previous) await this.open(previous.url, null, { back: true, entry: previous });
            return;
        }
        const close = event.target.closest('[data-sb-panel-close]');
        if (close && this.dialog?.open && this.dialog.contains(close)) {
            event.preventDefault();
            await this.close();
            return;
        }
        const link = event.target.closest('a[href]');
        if (!link || link.target && link.target !== '_self' || link.hasAttribute('download') || link.getAttribute('href').startsWith('#')) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin || !['http:', 'https:'].includes(url.protocol)) return;
        if (link.hasAttribute('data-sb-download')) {
            event.preventDefault();
            await this.download(link);
            return;
        }
        if (link.hasAttribute('data-sb-frame-link') || link.dataset.action?.includes('click->') || ['modal', 'collapse', 'dropdown', 'offcanvas', 'tab'].includes(link.dataset.bsToggle)) return;
        const inPanel = this.dialog?.open && this.content.contains(link);
        if (!inPanel && !link.hasAttribute('data-sb-panel')) return;
        if (link.dataset.turbo === 'false') return;
        event.preventDefault();
        if (inPanel && link.hasAttribute('data-sb-panel-replace')) {
            await this.open(url.href, link, { replace: true });
            return;
        }
        if (inPanel && (link.hasAttribute('data-sb-cancel') || url.href === this.originUrl)) {
            await this.close();
            return;
        }
        await this.open(url.href, link);
    }

    async open(url, trigger, options = {}) {
        if (!await this.canLeave()) return;
        const dialog = this.dialog;
        if (!dialog) { Turbo.visit(url); return; }
        if (!dialog.open) {
            this.panelHistory = [];
            this.loadedPanelUrl = null;
            this.originUrl = window.location.href;
            this.trigger = trigger;
            this.originScroll = { x: window.scrollX, y: window.scrollY };
            dialog.showModal();
            dialog.oncancel = (event) => { event.preventDefault(); void this.close(); };
        }
        if (!options.back && !options.replace && this.loadedPanelUrl && new URL(url, window.location.href).href !== new URL(this.loadedPanelUrl, window.location.href).href) {
            this.panelHistory.push({ url: this.loadedPanelUrl, scrollTop: this.content.scrollTop });
        }
        this.loadedPanelUrl = null;
        this.panelUrl = url;
        this.dirty = false;
        this.getController?.abort();
        const controller = new AbortController();
        this.getController = controller;
        this.content.setAttribute('aria-busy', 'true');
        this.updateBackButton(true);
        disposeUi(this.content);
        const skeleton = commercialSkeleton(/tournee|clients/.test(url) ? 'list' : 'detail');
        if (skeleton) this.content.replaceChildren(skeleton);
        else this.content.innerHTML = '<div class="sb-entity-loading" role="status"><span class="spinner-border" aria-hidden="true"></span><p>Chargement…</p></div>';
        dialog.querySelector('[data-entity-title]').textContent = trigger?.dataset.sbTitle || 'Consultation et modification';
        dialog.querySelector('[data-sb-panel-close]').focus();
        try {
            const result = await fetchHtml(url, { signal: controller.signal });
            if (this.getController !== controller || !dialog.open) return;
            if (this.isSessionTransition(result.page)) {
                this.visitResult(result);
                return;
            }
            this.panelUrl = result.response.url || url;
            if (options.back) this.panelHistory.pop();
            if (options.replace && this.panelHistory.length &&
                new URL(this.panelHistory.at(-1).url, window.location.href).href === new URL(url, window.location.href).href) this.panelHistory.pop();
            this.loadedPanelUrl = this.panelUrl;
            this.renderPanel(result.page);
            if (options.entry) this.content.scrollTop = options.entry.scrollTop;
        } catch (error) {
            if (error.name === 'AbortError') return;
            renderErrorState(this.content, error, {
                variant: 'block',
                onRetry: () => this.open(url, trigger, options),
            });
        } finally {
            if (this.getController === controller) { this.content.removeAttribute('aria-busy'); this.updateBackButton(); }
        }
    }

    updateBackButton(busy = false) {
        const button = this.dialog?.querySelector('[data-sb-panel-back]');
        if (!button) return;
        button.hidden = this.panelHistory.length === 0;
        button.disabled = busy;
    }

    renderPanel(page) {
        this.loadedPanelUrl = this.panelUrl;
        const main = page.getElementById('main-content');
        disposeUi(this.content);
        this.content.replaceChildren(...main.childNodes);
        const flashes = page.querySelector('.sb-flash-stack');
        if (flashes) this.content.prepend(flashes);
        const title = this.content.querySelector('h1');
        this.dialog.querySelector('[data-entity-title]').textContent = title?.textContent.trim() || page.title;
        if (title) title.classList.add('visually-hidden');
        // Empty action attributes refer to the fetched form's URL, not the list.
        this.content.querySelectorAll('form').forEach((form) => {
            if (!form.getAttribute('action')) form.action = this.panelUrl;
        });
        this.content.querySelectorAll('script').forEach((script) => script.remove());
        initializeContent(this.content);
        this.dirty = false;
        const focus = this.content.querySelector('.is-invalid, [aria-invalid="true"], input:not([type="hidden"]):not([readonly]):not([disabled]), select:not([disabled]), textarea:not([readonly])');
        (focus || this.content).focus({ preventScroll: true });
        this.content.scrollTop = 0;
    }

    async canLeave() {
        if (this.panelBusy) { announce('L’enregistrement est en cours. Patientez avant de quitter.', true); return false; }
        return !this.dirty || await confirmAction('Abandonner les modifications non enregistrées ?', 'Abandonner');
    }

    async close() {
        if (!await this.canLeave()) return false;
        this.getController?.abort();
        this.dirty = false;
        disposeUi(this.content);
        this.dialog?.close();
        this.panelHistory = [];
        this.loadedPanelUrl = null;
        this.updateBackButton();
        this.content?.replaceChildren();
        const trigger = this.trigger?.isConnected ? this.trigger : document.getElementById('main-content');
        trigger?.focus({ preventScroll: true });
        return true;
    }

    beforeVisit(event) {
        if (!this.dialog?.open || this.allowVisit) return;
        event.preventDefault();
        void this.close().then((closed) => {
            if (!closed) return;
            this.allowVisit = true;
            Turbo.visit(event.detail.url);
            this.allowVisit = false;
        });
    }

    async submit(event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || event.defaultPrevented || form.method === 'dialog' || form.dataset.sbAsync === 'false') return;
        // Stimulus and scanner forms have their own lifecycle and response type.
        if (/(?:submit(?:\.[^\s-]+)?->|\b[\w-]+#submit\b)/.test(form.dataset.action || '') || form.hasAttribute('data-sb-submit-owned')) return;
        const submitter = event.submitter;
        if (form.target && form.target !== '_self' || submitter?.formTarget && submitter.formTarget !== '_self') return;
        const inPanel = this.dialog?.open && this.content.contains(form);
        const action = new URL(submitter?.getAttribute('formaction') || form.getAttribute('action') || (inPanel ? this.panelUrl : window.location.href), window.location.href);
        const refreshScope = /^\/(tournee|zone)\//.test(action.pathname) ? 'tour-management' : null;
        if (action.origin !== window.location.origin) return;
        event.preventDefault();
        if (this.pendingForms.has(form)) return;
        const method = (submitter?.getAttribute('formmethod') || form.method || 'GET').toUpperCase();
        const data = new FormData(form);
        if (submitter?.name) data.append(submitter.name, submitter.value);
        if (method === 'GET') {
            action.search = new URLSearchParams([...data].filter(([, value]) => typeof value === 'string')).toString();
            if (inPanel) await this.open(action.href, submitter);
            else Turbo.visit(action.href);
            return;
        }
        this.pendingForms.add(form);
        const buttons = [...form.querySelectorAll('button:not([type]), button[type="submit"], input[type="submit"]')];
        if (submitter && !buttons.includes(submitter)) buttons.push(submitter);
        const prior = buttons.map((button) => ({ button, disabled: button.disabled, html: button.innerHTML }));
        buttons.forEach((button) => { button.disabled = true; });
        form.setAttribute('aria-busy', 'true');
        if (inPanel) this.panelBusy = true;
        try {
            if (form.dataset.sbConfirm && !await confirmAction(form.dataset.sbConfirm)) return;
            if (submitter?.tagName === 'BUTTON') submitter.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Enregistrement…';
            // Mutations are never aborted or retried automatically.
            const result = await fetchHtml(action.href, { method, body: data });
            if (this.isSessionTransition(result.page)) { this.visitResult(result); return; }
            const failure = result.page.querySelector('.sb-flash-error, .sb-flash-danger, .alert-danger[role="alert"], .is-invalid, [aria-invalid="true"]');
            if (result.response.redirected && failure) {
                const message = this.flashText(result.page, '.sb-flash-error, .sb-flash-danger, .alert-danger[role="alert"]') || 'Vérifiez les informations saisies.';
                if (form.hasAttribute('data-sb-stay') && form.closest('.dropdown-menu')) {
                    announce(message, true, 'error');
                } else {
                    this.showFormError(form, message);
                }
                return;
            }
            const success = result.response.ok && !failure && (result.response.redirected || result.page.querySelector('[data-sb-mutation-success]'));
            if (success) window.bootstrap?.Modal.getInstance(form.closest('.modal'))?.hide();
            if (form.dataset.sbUpdateRegion && (success || failure || result.response.status === 422)) {
                this.replaceFormRegion(form, result.page, inPanel, success);
            } else if (inPanel && success && [...this.content.querySelectorAll('form[data-sb-dirty]')].some((other) => other !== form)) {
                form.removeAttribute('data-sb-dirty');
                announce('Enregistrement effectué. Les autres modifications restent à enregistrer.');
                await this.refresh(this.originUrl, refreshScope);
            } else if (inPanel && success && form.hasAttribute('data-sb-panel-next')) {
                this.panelUrl = result.response.url;
                this.renderPanel(result.page);
            } else if (success && form.hasAttribute('data-sb-stay')) {
                if (inPanel) {
                    await this.refreshPanelAfterMutation(result, refreshScope);
                } else await this.refresh(undefined, refreshScope);
                this.announceResult(result.page, 'Action effectuée.');
            } else if (inPanel && success) {
                this.dirty = false;
                const message = this.flashText(result.page) || 'Enregistrement effectué.';
                this.panelBusy = false;
                await this.close();
                try { await this.refresh(this.originUrl, refreshScope); }
                catch { announce('Enregistrement effectué. La liste n’a pas pu être actualisée ; utilisez son bouton Actualiser.', true); }
                this.announceResult(result.page, message);
                if (this.trigger?.href) [...document.querySelectorAll('#main-content a[href]')].find((link) => link.href === this.trigger.href)?.focus({ preventScroll: true });
            } else if (inPanel) {
                this.panelUrl = result.response.url || action.href;
                this.renderPanel(result.page);
                if (failure || result.response.status === 422) this.dirty = true;
            } else if (result.response.redirected && new URL(result.response.url).href !== window.location.href) {
                this.visitResult(result);
            } else {
                this.renderMain(result.page);
                document.querySelector('.is-invalid, [aria-invalid="true"]')?.focus({ preventScroll: true });
            }
            if (success) mutation({ url: action.href });
        } catch (error) {
            this.showFormError(form, error.ambiguous
                ? error.message
                : userErrorMessage(error, 'La demande n’a pas pu être confirmée. Vérifiez son résultat avant de la renvoyer.'));
        } finally {
            this.pendingForms.delete(form);
            if (inPanel) this.panelBusy = false;
            form.removeAttribute('aria-busy');
            prior.forEach(({ button, disabled, html }) => { button.disabled = disabled; button.innerHTML = html; });
        }
    }

    async refreshPanelAfterMutation(result = null, scope = null) {
        // The write is already confirmed. Refresh failures must never replay it
        // or prevent the list behind the detail panel from being refreshed.
        try {
            const reusable = result?.response.url && new URL(result.response.url, window.location.href).href === new URL(this.panelUrl, window.location.href).href;
            const current = reusable ? result : await fetchHtml(this.panelUrl);
            this.renderPanel(current.page);
        }
        catch { announce('Action enregistrée. La fiche n’a pas pu être actualisée.', false, 'warning'); }
        try { await this.refresh(this.originUrl, scope); }
        catch { announce('Action enregistrée. La liste n’a pas pu être actualisée ; utilisez Actualiser.', false, 'warning'); }
    }

    replaceFormRegion(form, page, inPanel, success) {
        const id = form.dataset.sbUpdateRegion;
        const current = document.getElementById(id);
        const replacement = page.getElementById(id);
        if (!current || !replacement) throw new Error('Le résultat du formulaire est indisponible.');
        const scroll = inPanel ? {top: this.content.scrollTop, left: this.content.scrollLeft} : {top: window.scrollY, left: window.scrollX};
        disposeUi(current);
        current.replaceWith(replacement);
        initializeContent(replacement);
        if (!success) replacement.querySelector('form')?.setAttribute('data-sb-dirty', 'true');
        if (inPanel) {
            this.dirty = Boolean(this.content.querySelector('form[data-sb-dirty]'));
            this.content.scrollTop = scroll.top;
            this.content.scrollLeft = scroll.left;
        } else window.scrollTo(scroll);
        const feedback = replacement.querySelector('[data-sb-form-feedback]:not([hidden])');
        feedback?.focus({preventScroll: true});
        if (success && !feedback) this.announceResult(page, 'Enregistrement effectué.');
    }

    flashText(page, selector = '.sb-flash-success') {
        const flash = page.querySelector(selector);
        return (flash?.querySelector?.('[data-feedback-message]') || flash)?.textContent.trim();
    }

    announceResult(page, fallback) {
        const flashes = [...(page.querySelectorAll?.('.sb-flash') || [])];
        if (!flashes.length) { announce(fallback); return; }
        flashes.forEach((flash) => {
            const level = flash.dataset.level || (flash.classList.contains('sb-flash-warning') ? 'warning' : 'success');
            const message = (flash.querySelector('[data-feedback-message]') || flash).textContent.trim();
            announce(message, level === 'error', level);
        });
    }

    showFormError(form, message) {
        const local = form.querySelector('[data-sb-form-feedback]');
        let feedback = local || form.querySelector('[data-sb-form-error]');
        if (!feedback) {
            feedback = document.createElement('p');
            feedback.className = 'alert alert-danger';
            feedback.dataset.sbFormError = '';
            feedback.setAttribute('role', 'alert');
            feedback.tabIndex = -1;
            form.prepend(feedback);
        }
        feedback.hidden = false;
        feedback.classList.remove('alert-success');
        feedback.classList.add('alert', 'alert-danger', 'is-error');
        feedback.setAttribute('role', 'alert');
        feedback.textContent = message;
        feedback.focus({ preventScroll: true });
    }

    isSessionTransition(page) {
        return page.body.classList.contains('sb-authenticated') !== document.body.classList.contains('sb-authenticated');
    }

    visitResult({ response, html }) {
        this.panelBusy = false;
        this.dirty = false;
        this.dialog?.close();
        Turbo.cache.clear();
        // Turbo 7 supports a supplied response, avoiding a second GET after POST.
        Turbo.visit(response.url || window.location.href, {
            action: response.url === window.location.href ? 'replace' : 'advance',
            response: { statusCode: response.status, responseHTML: html, redirected: false },
        });
    }

    renderMain(page, regionsOnly = false) {
        const current = document.getElementById('main-content');
        const replacement = page.getElementById('main-content');
        const states = captureTables(current);
        const preserved = [...current.querySelectorAll('[data-sb-preserve]')].map((field) => ({ id: field.id, value: field.value, checked: field.checked }));
        const scroll = { x: window.scrollX, y: window.scrollY };
        const regions = [...current.querySelectorAll('[data-sb-refresh-region]')].filter((region) => !region.parentElement.closest('[data-sb-refresh-region]'));
        if (regionsOnly && regions.length && regions.every((region) => replacement.querySelector(`[data-sb-refresh-region="${CSS.escape(region.dataset.sbRefreshRegion)}"]`))) {
            regions.forEach((region) => {
                const next = replacement.querySelector(`[data-sb-refresh-region="${CSS.escape(region.dataset.sbRefreshRegion)}"]`);
                disposeUi(region);
                region.replaceWith(next);
            });
        } else {
            disposeUi(current);
            current.replaceChildren(...replacement.childNodes);
        }
        preserved.forEach((state) => {
            const field = current.querySelector(`[id="${CSS.escape(state.id)}"]`);
            if (field) { field.value = state.value; field.checked = state.checked; }
        });
        current.querySelectorAll('script').forEach((script) => script.remove());
        document.title = page.title;
        const flashHost = document.getElementById('sb-flash-region');
        flashHost?.replaceChildren(...(page.getElementById('sb-flash-region')?.childNodes || []));
        this.synchronizeShell(page);
        initializeContent(current, states);
        window.scrollTo(scroll);
    }

    synchronizeShell(page) {
        // These small shell fragments can change after approval, branding or import.
        document.querySelectorAll('[data-sb-shell-region]').forEach((region) => {
            const key = region.dataset.sbShellRegion;
            const next = page.querySelector(`[data-sb-shell-region="${CSS.escape(key)}"]`);
            if (next) region.replaceChildren(...next.childNodes);
        });
        document.querySelectorAll('.sb-brand-logo, .sb-login-logo').forEach((image) => {
            const next = page.querySelector(`img.${image.classList.contains('sb-brand-logo') ? 'sb-brand-logo' : 'sb-login-logo'}`);
            if (next) image.src = next.src;
        });
    }

    async refresh(url = window.location.href, scope = null) {
        this.refreshController?.abort();
        const controller = new AbortController();
        this.refreshController = controller;
        try {
            const result = await fetchHtml(url, { signal: controller.signal });
            if (this.refreshController !== controller) return;
            if (this.isSessionTransition(result.page)) { this.visitResult(result); return; }
            const summary = scope === 'tour-management' ? document.querySelector('#main-content [data-sb-tour-summary]') : null;
            const next = summary && result.page.querySelector('[data-sb-tour-summary]');
            if (summary && next) { disposeUi(summary); summary.replaceWith(next); initializeContent(next); }
            else this.renderMain(result.page, true);
        } catch (error) {
            if (error.name !== 'AbortError') throw error;
        }
    }

    async download(link) {
        if (link.getAttribute('aria-busy') === 'true') return;
        link.setAttribute('aria-busy', 'true');
        try {
            const response = await safeFetch(link.href, { credentials: 'same-origin' });
            if (!response.ok || response.redirected || response.headers.get('content-type')?.includes('text/html')) throw new Error('Le fichier n’a pas pu être téléchargé. Vérifiez votre session.');
            const objectUrl = URL.createObjectURL(await response.blob());
            const download = document.createElement('a');
            download.href = objectUrl;
            download.download = response.headers.get('content-disposition')?.match(/filename="?([^";]+)"?/i)?.[1] || link.dataset.sbFilename || 'document';
            download.click();
            window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
        } catch (error) { announce(error.message, true); }
        finally { link.removeAttribute('aria-busy'); }
    }
}

export function initializeAsyncWorkspace() {
    window.__symBoostAsyncWorkspace ||= new AsyncWorkspace();
}
