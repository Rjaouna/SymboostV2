import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['reserved', 'client'];
    connect() { this.toggle(); }
    toggle() {
        if (!this.hasReservedTarget || !this.hasClientTarget) return;
        const field = this.clientTarget.closest('.mb-3, .form-group') || this.clientTarget;
        field.hidden = !this.reservedTarget.checked;
        this.clientTarget.style.removeProperty('display');
    }
}
