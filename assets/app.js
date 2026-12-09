import './bootstrap.js';
import "./styles/app.css";
import './styles/surprises.css';
import './styles/reseller_home.css';
import './styles/commercial_home.css';
import './styles/account_workspace.css';
import './styles/commercial_delivery.css';
import './styles/order_wizard.css';
import './styles/async_workspace.css';
import './styles/portal.css';
import './styles/reseller_quota.css';
import './styles/admin_navigation.css';
import './styles/sim_catalog.css';
import './styles/maintenance.css';
import './styles/delivery_orders.css';
import './styles/order_detail.css';
import { initializeAsyncWorkspace } from './lib/async_workspace.js';
import { disposeUi } from './lib/async_ui.js';

function initializeTooltips() {
    if (!window.bootstrap?.Tooltip) {
        return;
    }

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => {
        window.bootstrap.Tooltip.getOrCreateInstance(element, {
            container: element.closest('dialog') || document.body,
        });
    });
}

function initializeFlashMessages() {
    document.querySelectorAll('[data-auto-dismiss="true"]').forEach((message) => {
        if (message.dataset.dismissInitialized === 'true') {
            return;
        }

        message.dataset.dismissInitialized = 'true';
        window.setTimeout(() => {
            if (window.bootstrap?.Alert) {
                window.bootstrap.Alert.getOrCreateInstance(message).close();
                return;
            }

            message.remove();
        }, 6000);
    });
}

function initializeLoadingButtons() {
    document.querySelectorAll('form').forEach((form) => {
        if (form.dataset.loadingInitialized === 'true') {
            return;
        }

        form.dataset.loadingInitialized = 'true';
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) return;
            const submitButton = form.querySelector('[type="submit"][data-loading-label]');

            if (!submitButton || submitButton.dataset.loading === 'true') {
                return;
            }

            submitButton.dataset.loading = 'true';
            submitButton.setAttribute('aria-busy', 'true');
            submitButton.classList.add('disabled');
            submitButton.innerHTML = `<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>${submitButton.dataset.loadingLabel}`;
        });
    });
}

function initializePwaInstall() {
    const installButton = document.getElementById('install-button');

    if (!installButton || installButton.dataset.initialized === 'true') {
        return;
    }

    installButton.dataset.initialized = 'true';
    let deferredPrompt = null;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;
        installButton.hidden = false;
    });

    installButton.addEventListener('click', async () => {
        if (!deferredPrompt) {
            return;
        }

        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        installButton.hidden = true;
    });

    window.addEventListener('appinstalled', () => {
        installButton.hidden = true;
    });
}

function initializeDesktopAutofocus() {
    if (!window.matchMedia('(min-width: 768px)').matches) {
        return;
    }

    const field = document.querySelector('[data-autofocus-desktop]');

    if (field && document.activeElement === document.body) {
        field.focus({ preventScroll: true });
    }
}

function initializeDataTables() {
    const $ = window.jQuery;

    if (!$?.fn?.DataTable) {
        return;
    }

    document.querySelectorAll('table.table:not([data-sb-table="static"])').forEach((table) => {
        if (
            !table.tHead
            || !table.tBodies.length
            || table.dataset.sbTableInitialized === 'true'
            || $.fn.dataTable.isDataTable(table)
        ) {
            return;
        }

        // Mark synchronously before DataTables changes the DOM to prevent a second
        // initialization when DOMContentLoaded and Turbo events occur together.
        table.dataset.sbTableInitialized = 'true';
        const tableRoot = table.closest('[data-entity-content], #main-content') || document;
        table.dataset.sbTableKey ||= table.id || `table-${[...tableRoot.querySelectorAll('table')].indexOf(table)}`;
        // DataTables expects one cell per column, including on an empty list.
        if (table.tBodies[0].rows.length === 1 && table.tBodies[0].rows[0].querySelector('td[colspan]')) {
            table.tBodies[0].replaceChildren();
        }
        $(table).DataTable({
            responsive: table.dataset.sbResponsive !== 'false' && typeof $.fn.dataTable.Responsive !== 'undefined',
            autoWidth: false,
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            order: [],
            columnDefs: /actions/i.test(table.tHead.rows[0]?.cells[table.tHead.rows[0].cells.length - 1]?.textContent || '')
                ? [{ targets: -1, orderable: false, searchable: false, responsivePriority: 1 }, { targets: 0, responsivePriority: 2 }]
                : [],
            language: {
                search: 'Rechercher :',
                searchPlaceholder: table.dataset.sbSearchPlaceholder || '',
                lengthMenu: 'Afficher _MENU_ lignes',
                info: '_START_ à _END_ sur _TOTAL_ lignes',
                infoEmpty: 'Aucune ligne à afficher',
                infoFiltered: '(filtré sur _MAX_ lignes)',
                zeroRecords: 'Aucun résultat trouvé',
                emptyTable: 'Aucune donnée disponible',
                paginate: {
                    first: 'Première',
                    last: 'Dernière',
                    next: 'Suivante',
                    previous: 'Précédente',
                },
            },
        });
    });
}

function initializeAjaxFeedback() {
    if (document.documentElement.dataset.ajaxFeedbackInitialized === 'true') {
        return;
    }

    document.documentElement.dataset.ajaxFeedbackInitialized = 'true';
    let dismissTimer;
    document.addEventListener('sb:ajax-feedback', (event) => {
        let feedback = document.getElementById('sb-ajax-feedback');

        if (!feedback) {
            feedback = document.createElement('div');
            feedback.id = 'sb-ajax-feedback';
            feedback.className = 'sb-ajax-feedback';
            feedback.setAttribute('role', 'status');
            feedback.setAttribute('aria-live', 'polite');
            document.body.append(feedback);
        }

        feedback.classList.toggle('is-error', Boolean(event.detail?.isError));
        feedback.textContent = event.detail?.message || 'Action effectuée.';
        feedback.hidden = false;
        window.clearTimeout(dismissTimer);
        dismissTimer = window.setTimeout(() => { feedback.hidden = true; }, event.detail?.isError ? 10000 : 5000);
    });

    document.addEventListener('turbo:fetch-request-error', () => {
        document.dispatchEvent(new CustomEvent('sb:ajax-feedback', {
            detail: { message: 'La page n’a pas pu être chargée. Vous pouvez réessayer.', isError: true },
        }));
    });
}

function initializeApplicationUi() {
    initializeAsyncWorkspace();
    initializeTooltips();
    initializeFlashMessages();
    initializeLoadingButtons();
    initializePwaInstall();
    initializeDesktopAutofocus();
    initializeDataTables();
    initializeAjaxFeedback();
}

document.addEventListener('turbo:load', initializeApplicationUi);
document.addEventListener('turbo:before-frame-render', (event) => disposeUi(event.target));
document.addEventListener('turbo:frame-load', (event) => {
    initializeApplicationUi();
    if (event.target.dataset.turboAction !== 'advance') return;
    const title = event.target.querySelector('h1');
    if (title) document.title = title.textContent.trim();
    document.querySelectorAll('.sb-nav-link[data-turbo-frame]').forEach((link) => {
        if (link.dataset.turboFrame !== event.target.id) return;
        const active = new URL(link.href).pathname === window.location.pathname;
        link.classList.toggle('is-active', active);
        if (active) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
    });
});
document.addEventListener('sb:initialize-data-tables', initializeDataTables);
document.addEventListener('sb:content-updated', initializeApplicationUi);

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeApplicationUi, { once: true });
} else {
    initializeApplicationUi();
}
