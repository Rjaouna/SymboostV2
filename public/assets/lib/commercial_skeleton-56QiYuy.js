export function commercialSkeleton(kind = 'detail') {
    if (!document.body.classList.contains('sb-android-commercial')) return null;
    const template = document.getElementById(`sb-commercial-skeleton-${kind}`);
    if (!(template instanceof HTMLTemplateElement)) return null;
    const status = document.createElement('div');
    status.className = 'sb-skeleton-status';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-label', 'Chargement du contenu');
    status.append(template.content.cloneNode(true));
    return status;
}

export function initializeCommercialSkeleton() {
    if (window.__sbCommercialSkeletonInitialized) return;
    window.__sbCommercialSkeletonInitialized = true;
    let timer;
    let placeholder;
    const clear = () => {
        window.clearTimeout(timer);
        placeholder?.remove();
        document.querySelectorAll('.sb-skeleton-pending').forEach((main) => main.classList.remove('sb-skeleton-pending'));
        placeholder = null;
    };
    document.addEventListener('turbo:before-visit', () => {
        clear();
        const main = document.querySelector('#main-content');
        const skeleton = commercialSkeleton('home');
        if (!main || !skeleton) return;
        // Avoid flashing on fast cached navigations.
        timer = window.setTimeout(() => {
            if (!main.isConnected) return;
            placeholder = skeleton;
            main.append(skeleton);
            main.classList.add('sb-skeleton-pending');
        }, 180);
    });
    for (const event of ['turbo:before-cache', 'turbo:before-render', 'turbo:load', 'turbo:fetch-request-error']) {
        document.addEventListener(event, clear);
    }
}
