import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['nav', 'toggle', 'openIcon', 'closeIcon', 'closeButton'];

    connect() {
        this.mobileQuery = window.matchMedia('(max-width: 767.98px)');
        this.shell = this.element.querySelector('.sb-app-shell');
        this.navigation = this.navTarget.closest('.sb-commercial-navigation');
        this.expanded = false;
        this.open = false;
        this.onViewportChange = () => this.updateViewport();
        this.onDialogClose = () => {
            if (!this.mobileQuery.matches || this.navTarget.open) return;
            this.open = false;
            this.render();
            this.opener?.focus();
        };
        this.mobileQuery.addEventListener('change', this.onViewportChange);
        this.navTarget.addEventListener('close', this.onDialogClose);
        this.updateViewport();
    }

    disconnect() {
        this.mobileQuery?.removeEventListener('change', this.onViewportChange);
        if (this.hasNavTarget) this.navTarget.removeEventListener('close', this.onDialogClose);
        document.body.classList.remove('sb-commercial-nav-open');
        this.shell?.classList.remove('is-commercial-nav-expanded');
    }

    updateViewport() {
        this.open = false;
        if (this.mobileQuery.matches) {
            if (this.navTarget.open) this.navTarget.close();
        } else if (!this.navTarget.open) {
            this.navTarget.setAttribute('open', '');
        }
        this.render();
    }

    toggle(event) {
        if (!this.mobileQuery.matches) {
            this.expanded = !this.expanded;
            this.render();
            return;
        }
        if (this.open) {
            this.close();
            return;
        }
        this.opener = event.currentTarget;
        this.open = true;
        this.navTarget.showModal();
        this.render();
        this.closeButtonTarget.focus();
    }

    close() {
        if (!this.mobileQuery.matches || !this.open) return;
        this.open = false;
        this.navTarget.close();
        this.render();
    }

    render() {
        const mobile = this.mobileQuery.matches;
        this.navigation.classList.toggle('is-open', mobile && this.open);
        this.navigation.classList.toggle('is-expanded', !mobile && this.expanded);
        this.shell.classList.toggle('is-commercial-nav-expanded', !mobile && this.expanded);
        for (const toggle of this.toggleTargets) {
            toggle.setAttribute('aria-expanded', String(mobile ? this.open : this.expanded));
        }
        for (const icon of this.openIconTargets) icon.hidden = mobile ? this.open : this.expanded;
        for (const icon of this.closeIconTargets) icon.hidden = mobile ? !this.open : !this.expanded;
        document.body.classList.toggle('sb-commercial-nav-open', mobile && this.open);
    }
}
