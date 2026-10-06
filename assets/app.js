import './bootstrap.js';
import "./styles/app.css";

function initializeTooltips() {
    if (!window.bootstrap?.Tooltip) {
        return;
    }

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => {
        window.bootstrap.Tooltip.getOrCreateInstance(element);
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
        form.addEventListener('submit', () => {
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

function initializeDatabaseReset() {
    const resetButton = document.querySelector('[data-reset-database-url]');

    if (!resetButton || resetButton.dataset.initialized === 'true') {
        return;
    }

    resetButton.dataset.initialized = 'true';
    resetButton.addEventListener('click', async () => {
        const confirmed = window.confirm('Attention : cette action supprime les données de l’environnement local. Continuer ?');

        if (!confirmed) {
            return;
        }

        resetButton.disabled = true;

        try {
            const response = await fetch(resetButton.dataset.resetDatabaseUrl, { method: 'DELETE' });
            const payload = await response.json();

            if (!response.ok || !payload.success) {
                throw new Error(payload.message || payload.error || 'La réinitialisation a échoué.');
            }

            window.alert('La base de données locale a été réinitialisée.');
            window.location.reload();
        } catch (error) {
            window.alert(error.message || 'Une erreur système est survenue.');
            resetButton.disabled = false;
        }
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
        $(table).DataTable({
            responsive: typeof $.fn.dataTable.Responsive !== 'undefined',
            autoWidth: false,
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            order: [],
            language: {
                search: 'Rechercher :',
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
        window.setTimeout(() => { feedback.hidden = true; }, 5000);
    });
}

function initializeApplicationUi() {
    initializeTooltips();
    initializeFlashMessages();
    initializeLoadingButtons();
    initializePwaInstall();
    initializeDatabaseReset();
    initializeDesktopAutofocus();
    initializeDataTables();
    initializeAjaxFeedback();
}

document.addEventListener('turbo:load', initializeApplicationUi);
document.addEventListener('sb:initialize-data-tables', initializeDataTables);

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeApplicationUi, { once: true });
} else {
    initializeApplicationUi();
}
