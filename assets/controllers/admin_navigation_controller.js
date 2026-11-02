import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['group', 'panel'];

    toggle(event) {
        const group = event.currentTarget;
        if (!group.open) return;
        this.groupTargets.forEach(other => {
            if (other !== group && other.className === group.className) other.open = false;
        });
        this.reposition();
    }

    reposition() {
        this.panelTargets.forEach(panel => {
            const group = panel.closest('details');
            if (!group.open) return;
            const trigger = group.querySelector('summary').getBoundingClientRect();
            const top = Math.max(16, Math.min(trigger.top, window.innerHeight - panel.offsetHeight - 16));
            panel.style.top = `${top}px`;
        });
    }

    close() {
        this.groupTargets.forEach(group => { group.open = false; });
    }

    dismiss(event) {
        const group = event.currentTarget.closest('details');
        group.open = false;
        group.querySelector('summary').focus();
    }

    outside(event) {
        if (!event.target.closest('.sb-admin-section')) {
            this.groupTargets.filter(group => group.classList.contains('sb-admin-section')).forEach(group => { group.open = false; });
        }
    }

    keydown(event) {
        if (event.key !== 'Escape') return;
        const group = this.groupTargets.find(group => group.open && group.classList.contains('sb-admin-section'));
        if (!group) return;
        event.preventDefault();
        group.open = false;
        group.querySelector('summary').focus();
    }

    follow(event) {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        this.close();
        window.bootstrap?.Offcanvas.getInstance(this.element.querySelector('#mobileNavigation'))?.hide();
    }

    confirmReset(event) {
        event.preventDefault();
        this.close();
        const mobile = this.element.querySelector('#mobileNavigation');
        const show = () => window.bootstrap?.Modal.getOrCreateInstance(this.element.querySelector('#confirmModal')).show();
        if (mobile.classList.contains('show')) {
            mobile.addEventListener('hidden.bs.offcanvas', show, { once: true });
            window.bootstrap?.Offcanvas.getInstance(mobile)?.hide();
        } else {
            show();
        }
    }

    disconnect() {
        this.close();
    }
}
