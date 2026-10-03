import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = {
        confirmation: String,
        successMessage: String,
    };

    async submit(event) {
        event.preventDefault();

        if (this.confirmationValue && !window.confirm(this.confirmationValue)) {
            return;
        }

        const submitter = event.submitter || this.element.querySelector('[type="submit"]');
        submitter?.setAttribute('disabled', 'disabled');
        this.element.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(this.element.action, {
                method: this.element.method || 'POST',
                body: new FormData(this.element),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await response.json();

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || 'L’action n’a pas pu être réalisée.');
            }

            this.removeAffectedRow();
            this.announce(payload.message || this.successMessageValue || 'Action effectuée.');
        } catch (error) {
            this.announce(error.message || 'Une erreur est survenue.', true);
            submitter?.removeAttribute('disabled');
        } finally {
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
