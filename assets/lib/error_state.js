const ERROR_STATES = {
    offline: {
        code: 'OFFLINE',
        title: 'Connexion interrompue',
        description: 'Vérifiez votre connexion, puis réessayez.',
    },
    network: {
        code: 'NETWORK',
        title: 'Connexion interrompue',
        description: 'Le serveur n’a pas pu être joint. Vérifiez votre connexion et réessayez.',
    },
    timeout: {
        code: 'TIMEOUT',
        title: 'Le serveur met du temps à répondre',
        description: 'Votre demande n’a pas été relancée. Vérifiez son résultat avant de répéter une action.',
    },
    server: {
        code: 'SERVER',
        title: 'Service momentanément indisponible',
        description: 'Un problème temporaire empêche le chargement. Réessayez dans un instant.',
    },
    session: {
        code: 'SESSION',
        title: 'Veuillez vous reconnecter',
        description: 'Votre session a expiré. Reconnectez-vous pour continuer.',
    },
    forbidden: {
        code: 'FORBIDDEN',
        title: 'Accès non autorisé',
        description: 'Vous n’avez pas accès à cette fonctionnalité.',
    },
    notFound: {
        code: 'NOT_FOUND',
        title: 'Chargement indisponible',
        description: 'Ce contenu n’est plus disponible. Actualisez la liste pour vérifier.',
    },
    rateLimited: {
        code: 'RATE_LIMITED',
        title: 'Veuillez patienter',
        description: 'Trop de demandes ont été envoyées. Réessayez dans un instant.',
    },
    unexpected: {
        code: 'UNEXPECTED',
        title: 'Une difficulté temporaire est survenue',
        description: 'Votre demande n’a pas pu être terminée. Réessayez dans un instant.',
    },
};

const TECHNICAL_MESSAGE = /failed to fetch|fetch failed|network error|network request failed|load failed|internal server error|\b(?:http\s*)?5\d\d\b|\bstatus\s*[:=]?\s*\d{3}\b|sqlstate|pdoexception|doctrine\\|symfony\\|uncaught|fatal error|stack\s*trace|\b(?:type|reference|syntax)error\b|(?:\.php|\.js):\d{1,}|(?:la\s+)?requ[eê]te.{0,60}(?:a\s+)?(?:échou[eé]|failed|error)|(?:erreur|error)\s+(?:du\s+)?serveur|argument\s+#\d|must be of type|call to .{1,80} on null|undefined (?:array key|method|index|variable)|cannot read properties|is not a function|unexpected token|\bApp\\(?:Controller|Service|Entity)\\/i;
const TIMEOUT_MESSAGE = /timed?\s*out|timeout|délai dépassé|met du temps à répondre/i;
const NETWORK_MESSAGE = /failed to fetch|fetch failed|network error|network request failed|load failed|connexion.*interrompue|could not connect/i;
const UNCERTAIN_WRITE_MESSAGE = 'Le résultat de cette action n’a pas été confirmé. Vérifiez son statut avant de la répéter.';

export class AppRequestError extends Error {
    constructor(message, { code = 'UNEXPECTED', status = null, cause = null, ambiguous = false, correlationId = null } = {}) {
        super(message, cause ? { cause } : undefined);
        this.name = 'AppRequestError';
        this.code = code;
        this.status = status;
        this.correlationId = correlationId;
        this.ambiguous = ambiguous;
        this.retryable = !ambiguous && ['OFFLINE', 'NETWORK', 'TIMEOUT', 'SERVER', 'UNEXPECTED'].includes(code);
    }
}

function safeText(value) {
    return typeof value === 'string' ? value.trim() : '';
}

function stateForStatus(status) {
    if (status === 401 || status === 419) return ERROR_STATES.session;
    if (status === 403) return ERROR_STATES.forbidden;
    if (status === 404) return ERROR_STATES.notFound;
    if (status === 408 || status === 504) return ERROR_STATES.timeout;
    if (status === 429) return ERROR_STATES.rateLimited;
    if (Number(status) >= 500) return ERROR_STATES.server;
    return null;
}

export function errorPresentation(error, { status = null, fallback = null, preserveValidation = true } = {}) {
    const message = safeText(typeof error === 'string' ? error : error?.message);
    const explicitStatus = Number(status ?? error?.status ?? error?.response?.status) || null;
    const mentionedStatus = message.match(/(?:http|serveur|requête|statut|status|erreur)[^\d]{0,20}(\d{3})\b/i)?.[1]
        || message.match(/^(\d{3})$/)?.[1]
        || null;
    const responseStatus = explicitStatus || Number(mentionedStatus) || null;
    const statusState = stateForStatus(responseStatus);
    if (statusState) {
        if (error?.ambiguous && safeText(error.message)) {
            return { ...statusState, description: error.message, message: error.message };
        }
        return statusState;
    }

    if (/^(?:error|erreur)\s+(?:fetch|ajax)|(?:fetch|ajax)\s+(?:error|failed|erreur)$/i.test(message)) {
        return ERROR_STATES.network;
    }

    const code = error?.code;
    const name = error?.name;
    if (code === 'SERVER') return error?.ambiguous && message ? { ...ERROR_STATES.server, description: message, message } : ERROR_STATES.server;
    if (code === 'SESSION') return error?.ambiguous && message ? { ...ERROR_STATES.session, description: message, message } : ERROR_STATES.session;
    if (code === 'FORBIDDEN') return ERROR_STATES.forbidden;
    if (code === 'NOT_FOUND') return ERROR_STATES.notFound;
    if (code === 'RATE_LIMITED') return ERROR_STATES.rateLimited;
    if (code === 'OFFLINE' || (typeof navigator !== 'undefined' && navigator.onLine === false)) {
        return error?.ambiguous && message ? { ...ERROR_STATES.offline, description: message, message } : ERROR_STATES.offline;
    }
    if (code === 'TIMEOUT' || name === 'TimeoutError' || TIMEOUT_MESSAGE.test(message)) {
        return error?.ambiguous && message ? { ...ERROR_STATES.timeout, description: message, message } : ERROR_STATES.timeout;
    }
    if (code === 'NETWORK' || name === 'TypeError' && NETWORK_MESSAGE.test(message)) {
        return error?.ambiguous && message ? { ...ERROR_STATES.network, description: message, message } : ERROR_STATES.network;
    }

    const isValidation = preserveValidation && (error?.validation === true || [400, 409, 422].includes(responseStatus));
    if (message && !TECHNICAL_MESSAGE.test(message)) {
        if (isValidation || !responseStatus || responseStatus < 500) {
            return { code: 'MESSAGE', title: 'À vérifier', description: message, message };
        }
    }

    if (message && TECHNICAL_MESSAGE.test(message)) {
        if (TIMEOUT_MESSAGE.test(message)) return ERROR_STATES.timeout;
        if (NETWORK_MESSAGE.test(message)) return ERROR_STATES.network;
        return ERROR_STATES.unexpected;
    }

    const fallbackText = safeText(fallback);
    if (fallbackText && !TECHNICAL_MESSAGE.test(fallbackText)) {
        return { code: 'MESSAGE', title: 'À vérifier', description: fallbackText, message: fallbackText };
    }
    return ERROR_STATES.unexpected;
}

export function userErrorMessage(error, fallback = null, options = {}) {
    const presentation = errorPresentation(error, { fallback, ...options });
    return presentation.message || presentation.title;
}

export function httpRequestError(response, payload = null, fallback = null, { ambiguous = false } = {}) {
    const status = Number(response?.status) || null;
    const candidate = safeText(payload?.message) || safeText(payload?.error) || safeText(fallback);
    const presentation = errorPresentation({ message: candidate, status }, { status, fallback });
    return new AppRequestError(ambiguous ? UNCERTAIN_WRITE_MESSAGE : (presentation.message || presentation.title), {
        code: presentation.code,
        status,
        ambiguous,
    });
}

function announceTransportFailure(error) {
    if (typeof window === 'undefined') return;
    const monitorCode = error.code === 'TIMEOUT'
        ? 'request_timeout'
        : error.code === 'SERVER' && Number(error.status) >= 500
            ? 'http_5xx'
            : error.code === 'OFFLINE'
                ? 'offline_request_failed'
            : error.code === 'NETWORK' && typeof navigator !== 'undefined' && navigator.onLine
                ? 'fetch_failed'
                : null;
    if (monitorCode) {
        window.dispatchEvent(new CustomEvent('sb:monitoring-event', {
            detail: { code: monitorCode, metadata: { status: Number(error.status) || null, correlationId: error.correlationId || null, offline: error.code === 'OFFLINE' } },
        }));
    }
    window.dispatchEvent(new CustomEvent('sb:transport-unavailable', {
        detail: { code: error.code, status: error.status },
    }));
}

function headerRecord(input) {
    const output = {};
    if (typeof Headers !== 'undefined' && input instanceof Headers) {
        input.forEach((value, name) => { output[name] = value; });
    } else if (Array.isArray(input)) {
        input.forEach(([name, value]) => { output[String(name)] = String(value); });
    } else if (input && typeof input === 'object') {
        Object.assign(output, input);
    }
    return output;
}

/** A single-request wrapper: it normalizes transport failures and never retries a request. */
export async function safeFetch(input, init = {}) {
    const { timeoutMs = 20000, signal: externalSignal, ...requestInit } = init;
    const controller = new AbortController();
    let timedOut = false;
    let timer = null;
    const method = String(requestInit.method || 'GET').toUpperCase();
    const ambiguous = !['GET', 'HEAD', 'OPTIONS'].includes(method);
    const requestHeaders = headerRecord(requestInit.headers);
    const correlationId = typeof document !== 'undefined' ? document.querySelector('meta[name="sb-correlation-id"]')?.content : null;
    if (/^[a-f0-9-]{36}$/i.test(correlationId || '') && !Object.keys(requestHeaders).some((name) => name.toLowerCase() === 'x-correlation-id')) {
        requestHeaders['X-Correlation-ID'] = correlationId;
    }
    const abortFromCaller = () => controller.abort(externalSignal.reason);
    if (externalSignal?.aborted) abortFromCaller();
    else externalSignal?.addEventListener('abort', abortFromCaller, { once: true });
    if (Number.isFinite(timeoutMs) && timeoutMs > 0) {
        timer = window.setTimeout(() => {
            timedOut = true;
            controller.abort();
        }, timeoutMs);
    }

    try {
        const response = await window.fetch(input, { ...requestInit, headers: requestHeaders, signal: controller.signal });
        const acceptHeader = Object.entries(requestHeaders).find(([name]) => name.toLowerCase() === 'accept')?.[1];
        const acceptsJson = String(acceptHeader || '').includes('application/json');
        if (response.redirected && acceptsJson) {
            throw new AppRequestError(ambiguous ? UNCERTAIN_WRITE_MESSAGE : ERROR_STATES.session.title, { code: 'SESSION', status: 401, ambiguous, correlationId: response.headers.get('X-Correlation-ID') || correlationId });
        }
        let statusError = stateForStatus(response.status);
        if (response.status === 403 && response.headers.get('content-type')?.includes('json')) {
            try {
                const payload = await response.clone().json();
                const hint = `${payload?.message || ''} ${payload?.error || ''}`;
                if (/(?:session|jeton|token|csrf|formulaire|form).{0,40}(?:expir|termin|reconnect|invalid)|(?:expir|termin).{0,40}(?:session|jeton|token|csrf|formulaire|form)/i.test(hint)) {
                    statusError = ERROR_STATES.session;
                }
            } catch { /* The status still maps to the generic access message. */ }
        }
        if (statusError) {
            const failedWrite = ambiguous && response.status >= 500;
            const requestError = new AppRequestError(failedWrite ? UNCERTAIN_WRITE_MESSAGE : statusError.title, {
                code: statusError.code,
                status: response.status,
                ambiguous: failedWrite,
                correlationId: response.headers.get('X-Correlation-ID') || correlationId,
            });
            if (response.status >= 500) announceTransportFailure(requestError);
            throw requestError;
        }
        if (response.ok) window.dispatchEvent(new CustomEvent('sb:transport-recovered'));
        return response;
    } catch (error) {
        if (error instanceof AppRequestError) throw error;
        if (timedOut) {
            const timeoutError = new AppRequestError(ambiguous ? UNCERTAIN_WRITE_MESSAGE : ERROR_STATES.timeout.title, { code: 'TIMEOUT', cause: error, ambiguous, correlationId });
            announceTransportFailure(timeoutError);
            throw timeoutError;
        }
        if (externalSignal?.aborted) throw error;
        if (error?.name === 'AbortError') throw error;
        const presentation = errorPresentation(error);
        const code = presentation.code === 'OFFLINE' ? 'OFFLINE' : 'NETWORK';
        const normalized = new AppRequestError(ambiguous ? UNCERTAIN_WRITE_MESSAGE : presentation.title, {
            code,
            cause: error,
            ambiguous,
            correlationId,
        });
        announceTransportFailure(normalized);
        throw normalized;
    } finally {
        if (timer !== null) window.clearTimeout(timer);
        externalSignal?.removeEventListener('abort', abortFromCaller);
    }
}

function makeElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text) element.textContent = text;
    return element;
}

/** Render the shared block variant and retry only through the caller-provided read action. */
export function renderErrorState(container, error, { onRetry = null, variant = 'block', fallback = null } = {}) {
    const state = errorPresentation(error, { fallback });
    const root = makeElement('section', `app-error-state app-error-state-${variant}`);
    root.setAttribute('role', 'alert');
    root.setAttribute('aria-live', 'polite');
    const icon = makeElement('span', 'app-error-state-icon');
    icon.setAttribute('aria-hidden', 'true');
    const iconElement = makeElement('i', `bi ${state.code === 'OFFLINE' || state.code === 'NETWORK' ? 'bi-wifi-off' : 'bi-cloud-slash'}`);
    icon.append(iconElement);
    const content = makeElement('div', 'app-error-state-content');
    content.append(makeElement('h3', 'app-error-state-title', state.title));
    content.append(makeElement('p', 'app-error-state-description', state.description));
    root.append(icon, content);
    if (typeof onRetry === 'function') {
        const actions = makeElement('div', 'app-error-state-actions');
        const button = makeElement('button', 'btn btn-sm btn-outline-secondary app-error-state-retry');
        button.type = 'button';
        button.innerHTML = '<i class="bi bi-arrow-clockwise" aria-hidden="true"></i><span>Réessayer</span>';
        button.addEventListener('click', async () => {
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.querySelector('i')?.classList.add('app-error-state-spinning');
            try {
                await onRetry();
                root.remove();
            } catch (retryError) {
                renderErrorState(container, retryError, { onRetry, variant, fallback });
            }
        }, { once: true });
        actions.append(button);
        root.append(actions);
    }
    container.replaceChildren(root);
    return root;
}
