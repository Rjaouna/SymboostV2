import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    follow(event) {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || !event.target.closest('a[href]')) return;
        window.bootstrap?.Offcanvas.getInstance(this.element)?.hide();
    }
}
