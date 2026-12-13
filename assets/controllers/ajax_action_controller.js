import { Controller } from '@hotwired/stimulus';
import { safeFetch } from '../lib/error_state.js';
import { confirmAction, mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static values = {
        confirmation: String,
        successMessage: String,
        refreshOnly: Boolean,
    };

    async submit(event) {
        event.preventDefault();
        if (this.busy || this.deleted) return;
        this.busy = true;

        const submitter = event.submitter || this.element.querySelector('[type="submit"]');
        submitter?.setAttribute('disabled', 'disabled');
        this.element.setAttribute('aria-busy', 'true');

        try {
            if (this.confirmationValue && !await confirmAction(this.confirmationValue)) return;
            const response = await safeFetch(this.element.action, {
                method: this.element.method || 'POST',
                body: new FormData(this.element),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await parseJson(response);

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'L’action n’a pas pu être réalisée.');
            }

            this.deleted = true;
            const row = this.element.closest('tr');
            if (row) {
                if (!this.refreshOnlyValue) this.removeAffectedRow();
                try { await window.__symBoostAsyncWorkspace?.refresh(); }
                catch { this.announce('Action effectuée. Certains compteurs n’ont pas pu être actualisés.', true); }
            } else {
                const inPanel = document.getElementById('sb-entity-dialog')?.contains(this.element);
                const workspace = window.__symBoostAsyncWorkspace;
                if (inPanel && workspace) {
                    workspace.dirty = false;
                    await workspace.close();
                    try { await workspace.refresh(workspace.originUrl); }
                    catch { this.announce('Action effectuée. La liste n’a pas pu être actualisée.', true); }
                } else {
                    const back = document.querySelector('#main-content .sb-page-actions a[href]');
                    if (back) window.Turbo.visit(back.href);
                    else this.element.closest('.sb-form-actions')?.replaceChildren(document.createTextNode(this.refreshOnlyValue ? payload.message : 'Cet élément a été supprimé.'));
                }
            }
            mutation({ deleted: !this.refreshOnlyValue, updated: Boolean(this.refreshOnlyValue) });
            this.announce(payload.message || this.successMessageValue || 'Action effectuée.');
        } catch (error) {
            this.announce(error.message || 'Une erreur est survenue.', true);
            submitter?.removeAttribute('disabled');
        } finally {
            this.busy = false;
            if (!this.deleted) submitter?.removeAttribute('disabled');
            this.element.removeAttribute('aria-busy');
        }
    }

    removeAffectedRow() {
        const row = this.element.closest('tr');

        if (!row) {
            return;
        }

        const $ = window.jQuery;
        const table = row.closest('table');

        if ($?.fn?.dataTable?.isDataTable(table)) {
            $(table).DataTable().row(row).remove().draw(false);
            return;
        }

        row.remove();
    }

    announce(message, isError = false) {
        document.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message, isError } }));
    }
}
