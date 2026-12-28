import './bootstrap.js';
import './styles/design-system/tokens.css';
import './styles/design-system/legacy-fragments.css';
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
import 'symboost-account-detail-css';
import './styles/maintenance.css';
import './styles/delivery_orders.css';
import './styles/order_detail.css';
import './styles/feedback.css';
import './styles/shipping_address.css';
import './styles/territory_workspace.css';
import './styles/tour_pilot.css';
import './styles/monitoring.css';
import './styles/design-system/typography.css';
import './styles/design-system/components.css';
import './styles/design-system/layout.css';
import './styles/design-system/charts.css';
import './styles/design-system/responsive.css';
import './styles/commercial_navigation.css';
import './styles/tour_detail.css';
import './styles/tour_cards.css';
import './styles/zone_cards.css';
import 'symboost-commercial-client-card-css';
import 'symboost-commercial-today-css';
import 'symboost-spacing-css';
import 'symboost-invoice-channels-css';
import 'symboost-sim-type-order-css';
import { initializeAsyncWorkspace } from './lib/async_workspace.js';
import { initializeCommercialSkeleton } from './lib/commercial_skeleton.js';
import './styles/commercial_skeleton.css';
import { disposeUi } from './lib/async_ui.js';
import { initializeFeedback } from './lib/feedback.js';
import { initializeConnectionStatus } from './lib/connection_status.js';
import { initializeFrontendMonitor } from './lib/frontend_monitor.js';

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

let deferredPwaInstallPrompt = null;
let pwaInstallEventsInitialized = false;

function isPwaInstalled() {
    return window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
}

function initializePwaInstall() {
    const installButtons = [...document.querySelectorAll('[data-pwa-install]')];
    if (!installButtons.length) return;

    const updateInstallButtons = (installed = isPwaInstalled()) => {
        installButtons.forEach((button) => {
            if (button.hasAttribute('data-pwa-install-when-ready')) {
                button.hidden = installed || !deferredPwaInstallPrompt;
            } else if (installed) {
                button.hidden = true;
            }
        });

        document.querySelectorAll('[data-pwa-install-help]').forEach((help) => {
            if (installed) help.hidden = true;
        });
    };

    installButtons.forEach((button) => {
        if (button.dataset.pwaInstallInitialized === 'true') return;
        button.dataset.pwaInstallInitialized = 'true';
        button.addEventListener('click', async () => {
            const help = button.closest('[data-pwa-install-panel]')?.querySelector('[data-pwa-install-help]');
            if (!deferredPwaInstallPrompt) {
                if (help) {
                    help.hidden = !help.hidden;
                    button.setAttribute('aria-expanded', String(!help.hidden));
                }
                return;
            }

            const prompt = deferredPwaInstallPrompt;
            deferredPwaInstallPrompt = null;
            let installationAccepted = false;
            try {
                await prompt.prompt();
                const choice = await prompt.userChoice;
                if (choice?.outcome === 'accepted') {
                    installationAccepted = true;
                } else if (help) {
                    help.hidden = false;
                    button.setAttribute('aria-expanded', 'true');
                }
            } catch {
                if (help) {
                    help.hidden = false;
                    button.setAttribute('aria-expanded', 'true');
                }
            }
            updateInstallButtons(installationAccepted || isPwaInstalled());
        });
    });

    if (!pwaInstallEventsInitialized) {
        pwaInstallEventsInitialized = true;
        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            deferredPwaInstallPrompt = event;
            document.querySelectorAll('[data-pwa-install]').forEach((button) => {
                if (button.hasAttribute('data-pwa-install-when-ready') && !isPwaInstalled()) button.hidden = false;
            });
        });

        window.addEventListener('appinstalled', () => {
            deferredPwaInstallPrompt = null;
            document.querySelectorAll('[data-pwa-install]').forEach((button) => { button.hidden = true; });
            document.querySelectorAll('[data-pwa-install-help]').forEach((help) => { help.hidden = true; });
        });
    }

    updateInstallButtons();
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
        const headers = Array.from(table.tHead.rows[0]?.cells || []);
        // Keep the row's identity visible before its actions on narrow screens.
        // An explicit marker supports tables whose first column is a selection checkbox.
        const markedColumn = headers.findIndex((header) => header.hasAttribute('data-sb-column-primary'));
        const firstLabel = headers.findIndex((header) => header.textContent.trim() && !/^actions?$/i.test(header.textContent.trim()));
        const primaryColumn = markedColumn >= 0 ? markedColumn : Math.max(0, firstLabel);
        const hasActions = /actions/i.test(headers[headers.length - 1]?.textContent || '');

        $(table).DataTable({
            responsive: table.dataset.sbResponsive !== 'false' && typeof $.fn.dataTable.Responsive !== 'undefined',
            autoWidth: false,
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            order: [],
            columnDefs: [
                {targets: primaryColumn, responsivePriority: 1, className: 'all'},
                ...(hasActions ? [{targets: -1, orderable: false, searchable: false, responsivePriority: 2}] : []),
            ],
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

function initializeApplicationUi() {
    initializeCommercialSkeleton();
    initializeAsyncWorkspace();
    initializeConnectionStatus();
    initializeFrontendMonitor();
    initializeTooltips();
    initializeFeedback();
    initializeLoadingButtons();
    initializePwaInstall();
    initializeDesktopAutofocus();
    initializeDataTables();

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
