import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'preview'];
    connect() { this.original = this.previewTarget.getAttribute('src'); }
    disconnect() { if (this.objectUrl) URL.revokeObjectURL(this.objectUrl); }
    update() {
        if (this.objectUrl) URL.revokeObjectURL(this.objectUrl);
        const file = this.inputTarget.files?.[0];
        if (!file || !file.type.startsWith('image/')) {
            if (this.original) this.previewTarget.src = this.original;
            this.previewTarget.hidden = !this.original;
            return;
        }
        this.objectUrl = URL.createObjectURL(file);
        this.previewTarget.src = this.objectUrl;
        this.previewTarget.hidden = false;
    }
}
