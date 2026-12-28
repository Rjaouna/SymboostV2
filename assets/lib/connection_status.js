import { errorPresentation } from './error_state.js';

const PROBE_INTERVAL = 20000;

export function initializeConnectionStatus() {
    const banner = document.getElementById('app-connection-status');
    if (!banner || banner.dataset.initialized === 'true') return;
    banner.dataset.initialized = 'true';

    const title = banner.querySelector('[data-connection-title]');
    const description = banner.querySelector('[data-connection-description]');
    const icon = banner.querySelector('[data-connection-icon]');
    const retry = banner.querySelector('[data-connection-retry]');
    let checking = false;
    let retryTimer = null;
    let failedProbes = 0;

    const stopSchedule = () => {
        if (retryTimer !== null) window.clearTimeout(retryTimer);
        retryTimer = null;
    };

    const show = (state, message = null) => {
        const presentation = errorPresentation({ code: state === 'offline' ? 'OFFLINE' : state === 'checking' ? 'TIMEOUT' : 'SERVER' });
        banner.hidden = false;
        banner.dataset.state = state;
        title.textContent = state === 'checking' ? 'Vérification de la connexion' : (state === 'offline' ? presentation.title : 'Service momentanément indisponible');
        description.textContent = message || (state === 'offline' ? presentation.description : state === 'checking' ? 'Nous vérifions si le service est de nouveau accessible.' : 'La connexion est rétablie, mais le service ne répond pas encore.');
        icon.className = `app-connection-status-icon${state === 'checking' ? ' is-spinning' : ''}`;
        icon.innerHTML = `<i class="bi ${state === 'checking' ? 'bi-arrow-clockwise' : state === 'offline' ? 'bi-wifi-off' : 'bi-cloud-slash'}" aria-hidden="true"></i>`;
        retry.disabled = state === 'checking';
        retry.setAttribute('aria-busy', String(state === 'checking'));
        retry.querySelector('span').textContent = state === 'checking' ? 'Vérification…' : 'Vérifier';
    };

    const hide = () => {
        failedProbes = 0;
        banner.hidden = true;
        banner.removeAttribute('data-state');
        stopSchedule();
    };

    const schedule = (delay = PROBE_INTERVAL) => {
        stopSchedule();
        retryTimer = window.setTimeout(() => {
            retryTimer = null;
            if (!document.hidden) void probe();
            else schedule();
        }, delay);
    };

    async function probe(manual = false) {
        if (checking) return;
        if (!navigator.onLine) {
            show('offline');
            stopSchedule();
            return;
        }
        checking = true;
        if (manual || !banner.hidden) show('checking');
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 8000);
        try {
            // A probe must not emit the transport events that trigger probes.
            const response = await window.fetch(banner.dataset.healthUrl || '/_health', {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin',
                signal: controller.signal,
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error('Le service n’a pas confirmé sa disponibilité.');
            hide();
        } catch (error) {
            failedProbes += 1;
            if (!navigator.onLine) {
                show('offline');
                stopSchedule();
            } else {
                // Confirm a transient failure before displaying a global warning.
                if (manual || failedProbes >= 2) show('unavailable', 'Le serveur ne répond pas pour le moment. Une nouvelle vérification sera effectuée.');
                schedule(failedProbes === 1 ? 3000 : PROBE_INTERVAL);
            }
        } finally {
            window.clearTimeout(timeout);
            checking = false;
            if (!banner.hidden && retry) {
                retry.disabled = false;
                retry.removeAttribute('aria-busy');
                retry.querySelector('span').textContent = 'Vérifier';
            }
        }
    }

    window.addEventListener('offline', () => { failedProbes = 0; show('offline'); stopSchedule(); });
    window.addEventListener('online', () => { void probe(); });
    window.addEventListener('sb:transport-unavailable', () => {
        if (!navigator.onLine) show('offline');
        else if (!checking && retryTimer === null) void probe();
    });
    window.addEventListener('sb:transport-recovered', () => {
        if (!banner.hidden && navigator.onLine && !checking) void probe();
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !banner.hidden && navigator.onLine) void probe();
    });
    retry?.addEventListener('click', () => { void probe(true); });

    if (!navigator.onLine) show('offline');
}
