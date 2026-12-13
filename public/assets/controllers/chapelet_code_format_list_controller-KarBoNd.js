import { Controller } from '@hotwired/stimulus';
import { renderErrorState, safeFetch, userErrorMessage } from '../lib/error_state.js';
import { initializeContent, invalidateTableRow, mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = ['feedback', 'modal', 'modalTitle', 'modalBody', 'tableBody'];

    disconnect() { this.openController?.abort(); }

    async open(event) {
        event.preventDefault();
        const link = event.currentTarget;
        return this.loadForm(link.href, link.dataset.modalTitle || 'Format de chapelet');
    }

    async loadForm(url, title) {
        this.openController?.abort();
        const controller = new AbortController();
        this.openController = controller;
        this.modalTitleTarget.textContent = title;
        this.modalBodyTarget.innerHTML = '<div class="py-4 text-center text-body-secondary"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Chargement du formulaire…</div>';
        this.getModal().show();

        try {
            const response = await safeFetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: controller.signal });
            if (!response.ok || response.redirected) throw new Error('Le formulaire n’a pas pu être chargé. Vérifiez votre session.');
            const html = await response.text();
            if (this.openController !== controller) return;
            this.modalBodyTarget.innerHTML = html;
            initializeContent(this.modalBodyTarget);
        } catch (error) {
            if (error.name === 'AbortError') return;
            renderErrorState(this.modalBodyTarget, error, {
                variant: 'block',
                onRetry: () => this.loadForm(url, title),
            });
        }
    }

    async submitForm(event) {
        event.preventDefault();
        const form = event.currentTarget;
        if (this.busy) return;
        this.busy = true;
        const submit = form.querySelector('[type="submit"]');
        if (submit) submit.disabled = true;

        try {
            const response = await safeFetch(form.action, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) });
            if (response.status === 422) {
                this.modalBodyTarget.innerHTML = await response.text();
                initializeContent(this.modalBodyTarget);
                return;
            }
            const payload = await parseJson(response);
            if (!response.ok) throw new Error(payload.message || 'L’enregistrement a échoué.');
            this.upsertRow(payload.rowHtml, payload.formatId);
            this.getModal().hide();
            this.showFeedback(payload.message, 'success');
            mutation({ formatId: payload.formatId });
        } catch (error) {
            this.showFeedback(error.message || 'L’enregistrement a échoué.', 'error');
        } finally {
            this.busy = false;
            if (submit && document.contains(submit)) submit.disabled = false;
        }
    }

    async toggle(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const row = form.closest('tr');
        const button = form.querySelector('button');
        if (!row || !button) return;
        if (button.disabled) return;

        button.disabled = true;
        try {
            const response = await safeFetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
            });
            const payload = await parseJson(response);
            if (!response.ok) throw new Error(payload.message || 'La mise à jour a échoué.');

            const active = Boolean(payload.active);
            const status = row.querySelector('[data-chapelet-code-format-list-target="status"]');
            const icon = button.querySelector('i');
            if (status) {
                status.textContent = active ? 'Actif' : 'Inactif';
                status.className = `sb-status ${active ? 'sb-status-success' : 'sb-status-neutral'}`;
            }
            if (icon) icon.className = `bi ${active ? 'bi-toggle-on' : 'bi-toggle-off'}`;
            button.setAttribute('aria-label', `${active ? 'Désactiver' : 'Activer'} ce format`);
            button.dataset.bsTitle = active ? 'Désactiver' : 'Activer';
            invalidateTableRow(row);
            mutation({ formatId: row.dataset.formatId });
            this.showFeedback(payload.message, 'success');
        } catch (error) {
            this.showFeedback(error.message || 'La mise à jour a échoué.', 'error');
        } finally {
            button.disabled = false;
        }
    }

    showFeedback(message, state) {
        if (!this.hasFeedbackTarget) return;
        this.feedbackTarget.textContent = state === 'error' ? userErrorMessage(message, 'La demande n’a pas pu être confirmée.') : message;
        this.feedbackTarget.className = `sb-inline-feedback ${state === 'error' ? 'is-error' : 'is-success'}`;
    }

    upsertRow(rowHtml, formatId) {
        const template = document.createElement('template');
        template.innerHTML = rowHtml.trim();
        const row = template.content.firstElementChild;
        const table = this.tableBodyTarget.closest('table');
        const $ = window.jQuery;
        if ($?.fn?.dataTable?.isDataTable(table)) {
            const api = $(table).DataTable();
            const index = api.rows().indexes().toArray().find((index) => api.row(index).node()?.dataset.formatId === String(formatId));
            if (index !== undefined) api.row(index).remove();
            api.row.add(row).draw(false);
            initializeContent(table);
            return;
        }
        const existing = this.tableBodyTarget.querySelector(`[data-format-id="${CSS.escape(String(formatId))}"]`);
        const empty = this.tableBodyTarget.querySelector('[data-chapelet-code-format-list-target="emptyRow"]');
        if (empty) empty.remove();
        if (existing) existing.replaceWith(row);
        else this.tableBodyTarget.append(row);
        initializeContent(table);
    }

    getModal() {
        return window.bootstrap.Modal.getOrCreateInstance(this.modalTarget);
    }

    escapeHtml(value) {
        const element = document.createElement('div');
        element.textContent = value;
        return element.innerHTML;
    }
}
