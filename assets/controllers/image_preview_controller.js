import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'preview', 'remove', 'caption'];
    static values = { fallback: String, current: String };

    connect() { this.original = this.hasCurrentValue ? this.currentValue : this.previewTarget.getAttribute('src'); }
    disconnect() { this.release(); }

    choose() { this.update(); }

    update() {
        this.release();
        this.resetPreview();
        const file = this.inputTarget.files?.[0];
        if (!file) return;
        if (!file.type.startsWith('image/')) return;
        if (this.hasFallbackValue && (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 5000000)) {
            if (this.hasCaptionTarget) this.captionTarget.textContent = 'Choisissez une image PNG, JPG ou WebP de 5 Mo maximum.';
            return;
        }
        if (this.hasRemoveTarget) this.removeTarget.checked = false;
        this.objectUrl = URL.createObjectURL(file);
        this.previewTarget.src = this.objectUrl;
        this.previewTarget.hidden = false;
        if (this.hasCaptionTarget) this.captionTarget.textContent = 'Aperçu du nouveau visuel';
    }

    restore() {
        this.release();
        this.inputTarget.value = '';
        this.resetPreview();
    }

    resetPreview() {
        const restored = this.hasRemoveTarget && this.removeTarget.checked;
        const source = restored ? this.fallbackValue : this.original;
        if (source) this.previewTarget.src = source;
        this.previewTarget.hidden = !source;
        if (this.hasCaptionTarget) this.captionTarget.textContent = restored ? 'Visuel SYM Boost' : 'Visuel actuel';
    }

    release() { if (this.objectUrl) URL.revokeObjectURL(this.objectUrl); this.objectUrl = null; }
}
