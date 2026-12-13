import { errorPresentation, safeFetch } from './error_state.js';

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

    const stopSchedule = () => {
        if (retryTimer !== null) window.clearInterval(retryTimer);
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
        banner.hidden = true;
        banner.removeAttribute('data-state');
        stopSchedule();
    };

    const schedule = () => {
        if (retryTimer === null) retryTimer = window.setInterval(() => { if (!document.hidden) void probe(); }, PROBE_INTERVAL);
    };

    async function probe() {
        if (checking) return;
        if (!navigator.onLine) {
            show('offline');
            stopSchedule();
            return;
        }
        checking = true;
        show('checking');
        try {
            const response = await safeFetch(banner.dataset.healthUrl || '/_health', {
                method: 'GET',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                timeoutMs: 8000,
            });
            if (!response.ok) throw new Error('Le service n’a pas confirmé sa disponibilité.');
            hide();
        } catch (error) {
            if (error.name === 'AbortError') return;
            if (!navigator.onLine) show('offline');
            else show('unavailable', errorPresentation(error).description);
            schedule();
        } finally {
            checking = false;
            if (!banner.hidden && retry) {
                retry.disabled = false;
                retry.removeAttribute('aria-busy');
                retry.querySelector('span').textContent = 'Vérifier';
            }
        }
    }

    window.addEventListener('offline', () => { show('offline'); stopSchedule(); });
    window.addEventListener('online', () => { void probe(); });
    window.addEventListener('sb:transport-unavailable', () => {
        if (!navigator.onLine) show('offline');
        else if (!checking) void probe();
    });
    window.addEventListener('sb:transport-recovered', () => {
        if (!banner.hidden && navigator.onLine && !checking) void probe();
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !banner.hidden && navigator.onLine) void probe();
    });
    retry?.addEventListener('click', () => { void probe(); });

    if (!navigator.onLine) show('offline');
}
