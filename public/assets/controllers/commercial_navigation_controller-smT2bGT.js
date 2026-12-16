import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['nav', 'toggle', 'openIcon', 'closeIcon', 'closeButton'];

    connect() {
        this.mobileQuery = window.matchMedia('(max-width: 767.98px)');
        this.expanded = false;
        this.open = false;
        this.onViewportChange = () => {
            this.open = false;
            this.render();
        };
        this.onKeydown = (event) => {
            if (event.key === 'Escape' && this.mobileQuery.matches && this.open) {
                this.close();
                this.toggleTarget.focus();
                return;
            }

            if (event.key === 'Tab' && this.mobileQuery.matches && this.open) {
                const focusable = [...this.navTarget.querySelectorAll('a[href], button:not([disabled])')]
                    .filter((element) => !element.hidden && element.getAttribute('aria-hidden') !== 'true');
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (!first || !last) return;
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        };
        if (this.mobileQuery.addEventListener) this.mobileQuery.addEventListener('change', this.onViewportChange);
        else this.mobileQuery.addListener(this.onViewportChange);
        document.addEventListener('keydown', this.onKeydown);
        this.render();
    }

    disconnect() {
        if (this.mobileQuery?.removeEventListener) this.mobileQuery.removeEventListener('change', this.onViewportChange);
        else this.mobileQuery?.removeListener(this.onViewportChange);
        document.removeEventListener('keydown', this.onKeydown);
        document.body.classList.remove('sb-commercial-nav-open');
        this.shell?.classList.remove('is-commercial-nav-expanded');
    }

    toggle() {
        if (this.mobileQuery.matches) this.open = !this.open;
        else this.expanded = !this.expanded;
        this.render();
        if (this.mobileQuery.matches && this.open) this.closeButtonTarget.focus();
    }

    close(event) {
        if (!this.mobileQuery.matches || !this.open) return;
        this.open = false;
        this.render();
        if (event?.currentTarget.matches('.sb-commercial-menu-close')) this.toggleTarget.focus();
    }

    render() {
        const mobile = this.mobileQuery.matches;
        const expanded = mobile ? this.open : this.expanded;
        this.shell ??= this.element.closest('.sb-app-shell');
        this.navigation ??= this.navTarget.closest('.sb-commercial-navigation');
        this.navigation?.classList.toggle('is-open', mobile && this.open);
        this.navigation?.classList.toggle('is-expanded', !mobile && this.expanded);
        this.shell?.classList.toggle('is-commercial-nav-expanded', !mobile && this.expanded);
        this.navTarget.inert = mobile && !this.open;
        this.navTarget.setAttribute('aria-hidden', mobile && !this.open ? 'true' : 'false');
        this.navTarget.setAttribute('role', mobile ? 'dialog' : 'navigation');
        if (mobile && this.open) this.navTarget.setAttribute('aria-modal', 'true');
        else this.navTarget.removeAttribute('aria-modal');
        this.toggleTarget.setAttribute('aria-expanded', String(expanded));
        this.toggleTarget.setAttribute('aria-label', mobile
            ? (this.open ? 'Menu commercial ouvert' : 'Ouvrir le menu commercial')
            : (this.expanded ? 'Réduire le menu commercial' : 'Développer le menu commercial'));
        this.openIconTarget.hidden = expanded;
        this.closeIconTarget.hidden = !expanded;
        document.body.classList.toggle('sb-commercial-nav-open', mobile && this.open);
    }
}
