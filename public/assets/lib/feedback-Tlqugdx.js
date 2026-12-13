import { errorPresentation, userErrorMessage } from './error_state.js';

const levels = {
    success: { title: 'Opération réussie', icon: 'bi-check-circle-fill' },
    error: { title: 'Une erreur est survenue', icon: 'bi-x-circle-fill' },
    warning: { title: 'À vérifier', icon: 'bi-exclamation-triangle-fill' },
    info: { title: 'Information', icon: 'bi-info-circle-fill' },
};

export function feedbackLevel(level) {
    if (level === 'danger' || level === 'reset_password_error') return 'error';
    if (level === 'notice') return 'info';
    return Object.hasOwn(levels, level) ? level : 'info';
}

/** Shared server/AJAX notifications. No request or business action is ever replayed. */
export class FeedbackCenter {
    constructor() {
        this.records = new Map();
        this.lastUnhandledError = null;
        this.lastUnhandledAt = 0;
        document.addEventListener('sb:ajax-feedback', (event) => this.notify(event.detail || {}));
        document.addEventListener('turbo:fetch-request-error', () => this.notify({ message: 'La page n’a pas pu être chargée. Vous pouvez réessayer.', level: 'error' }));
        window.addEventListener('error', (event) => this.reportUnhandled(event.error || event.message));
        window.addEventListener('unhandledrejection', (event) => this.reportUnhandled(event.reason));
        document.addEventListener('close', () => this.syncHost(), true);
        document.addEventListener('hidden.bs.modal', () => this.syncHost());
        document.addEventListener('visibilitychange', () => this.records.forEach((record) => document.hidden ? this.pause(record) : this.resume(record)));
        document.addEventListener('turbo:before-cache', () => this.clear());
    }

    reportUnhandled(error) {
        if (error?.name === 'AbortError') return;
        const presentation = errorPresentation(error);
        const message = presentation.message || presentation.description || presentation.title;
        const now = Date.now();
        if (message === this.lastUnhandledError && now - this.lastUnhandledAt < 5000) return;
        this.lastUnhandledError = message;
        this.lastUnhandledAt = now;
        this.notify({ message, level: 'error' });
    }

    initialize(root = document) {
        root.querySelectorAll('[data-sb-notification]').forEach((card) => this.adopt(card));
        root.querySelectorAll('.sb-flash-stack:empty').forEach((stack) => stack.remove());
        this.syncHost();
    }

    notify({ message, level, type, isError = false, onRetry = null } = {}) {
        const rawText = typeof message === 'string' ? message.trim() : '';
        if (!rawText) return null;
        const severity = feedbackLevel(level || type || (isError ? 'error' : 'success'));
        const presentation = severity === 'error' ? errorPresentation(rawText) : null;
        const text = severity === 'error' ? (presentation.message || presentation.description) : rawText;
        const card = document.createElement('div');
        card.className = `sb-notification sb-flash sb-flash-${severity}`;
        card.dataset.sbNotification = '';
        card.dataset.level = severity;
        const symbol = document.createElement('span');
        symbol.className = 'sb-feedback-symbol';
        symbol.setAttribute('aria-hidden', 'true');
        const icon = document.createElement('i');
        icon.className = `bi ${levels[severity].icon}`;
        symbol.append(icon);
        const content = document.createElement('div');
        content.className = 'sb-feedback-content';
        const title = document.createElement('strong');
        title.className = 'sb-feedback-title';
        title.textContent = presentation?.title || levels[severity].title;
        const body = document.createElement('div');
        body.className = 'sb-feedback-message';
        body.dataset.feedbackMessage = '';
        body.textContent = text;
        content.append(title, body);
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'sb-feedback-close';
        close.dataset.notificationClose = '';
        close.setAttribute('aria-label', 'Fermer la notification');
        const cross = document.createElement('i');
        cross.className = 'bi bi-x-lg';
        cross.setAttribute('aria-hidden', 'true');
        close.append(cross);
        card.append(symbol, content, close);
        if (typeof onRetry === 'function') {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.className = 'sb-feedback-retry';
            retry.innerHTML = '<i class="bi bi-arrow-clockwise" aria-hidden="true"></i><span>Réessayer</span>';
            retry.addEventListener('click', async () => {
                retry.disabled = true;
                retry.setAttribute('aria-busy', 'true');
                retry.querySelector('i')?.classList.add('app-error-state-spinning');
                try {
                    await onRetry();
                    this.dismiss(this.records.get(card));
                } catch (error) {
                    const safeMessage = userErrorMessage(error);
                    const record = this.records.get(card);
                    if (record) { record.message = safeMessage; record.remaining = 0; }
                    body.textContent = safeMessage;
                    retry.disabled = false;
                    retry.removeAttribute('aria-busy');
                    retry.querySelector('i')?.classList.remove('app-error-state-spinning');
                    this.syncHost();
                }
            });
            card.append(retry);
        }
        return this.adopt(card);
    }

    adopt(card) {
        if (this.records.has(card)) return card;
        const level = feedbackLevel(card.dataset.level);
        const message = card.querySelector('[data-feedback-message]')?.textContent.trim();
        if (!message) { card.remove(); return null; }
        const duplicate = [...this.records.values()].find((record) => record.level === level && record.message === message);
        if (duplicate) {
            card.remove();
            this.syncHost();
            this.host.hidden = false;
            if (duplicate.remaining) {
                this.pause(duplicate);
                duplicate.remaining = Math.max(6500, Math.min(14000, message.length * 45));
                this.resume(duplicate);
            }
            return duplicate.card;
        }
        card.dataset.level = level;
        card.setAttribute('role', level === 'error' ? 'alert' : 'status');
        card.setAttribute('aria-live', level === 'error' ? 'assertive' : 'polite');
        card.setAttribute('aria-atomic', 'true');
        const record = { card, level, message, remaining: ['error', 'warning'].includes(level) ? 0 : Math.max(6500, Math.min(14000, message.length * 45)), timer: null, hovered: false, focused: false, returnFocus: document.activeElement };
        this.records.set(card, record);
        card.querySelector('[data-notification-close]')?.addEventListener('click', (event) => { event.preventDefault(); event.stopPropagation(); this.dismiss(record); });
        card.addEventListener('pointerenter', () => { record.hovered = true; this.pause(record); });
        card.addEventListener('pointerleave', () => { record.hovered = false; this.resume(record); });
        card.addEventListener('focusin', () => { record.focused = true; this.pause(record); });
        card.addEventListener('focusout', (event) => { record.focused = card.contains(event.relatedTarget); this.resume(record); });
        this.syncHost();
        this.host.prepend(card);
        this.host.hidden = false;
        this.resume(record);
        return card;
    }

    syncHost() {
        if (!this.records.size) return;
        if (!this.host) {
            this.host = document.createElement('section');
            this.host.id = 'sb-notifications';
            this.host.setAttribute('aria-label', 'Notifications');
        }
        // A body-level z-index cannot cover the browser's native modal top layer.
        const dialogs = [...document.querySelectorAll('dialog[open]')];
        const modals = [...document.querySelectorAll('.modal.show')];
        const parent = dialogs.at(-1) || modals.at(-1) || document.body;
        if (this.host.parentElement !== parent) parent.append(this.host);
        this.host.classList.toggle('is-in-dialog', parent !== document.body);
    }

    pause(record) {
        if (record.timer === null) return;
        window.clearTimeout(record.timer);
        record.timer = null;
        record.remaining = Math.max(1, record.remaining - (Date.now() - record.started));
    }

    resume(record) {
        if (!this.records.has(record.card) || !record.remaining || record.timer !== null || record.hovered || record.focused || document.hidden) return;
        record.started = Date.now();
        record.timer = window.setTimeout(() => this.dismiss(record), record.remaining);
    }

    dismiss(record) {
        const focused = record.card.contains(document.activeElement);
        window.clearTimeout(record.timer);
        this.records.delete(record.card);
        record.card.remove();
        if (!this.records.size && this.host) this.host.hidden = true;
        if (focused && record.returnFocus?.isConnected) record.returnFocus.focus({ preventScroll: true });
    }

    clear() {
        const records = [...this.records.values()];
        this.records.clear();
        records.forEach((record) => { window.clearTimeout(record.timer); record.card.remove(); });
        this.host?.remove();
        this.host = null;
    }
}

let center;
export function initializeFeedback() {
    center ||= new FeedbackCenter();
    center.initialize();
    return center;
}
