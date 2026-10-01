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

function initializeApplicationUi() {
    initializeTooltips();
    initializeFlashMessages();
    initializeLoadingButtons();
    initializePwaInstall();
    initializeDatabaseReset();
    initializeDesktopAutofocus();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeApplicationUi, { once: true });
} else {
    initializeApplicationUi();
}
