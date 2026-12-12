import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['giftOnly', 'quotas'];

    connect() { this.update(); }

    update() {
        const giftOnly = this.giftOnlyTarget.checked;
        this.quotasTarget.hidden = giftOnly;
        this.quotasTarget.disabled = giftOnly;
        // Symfony may have disabled the fields after a rejected gift-only submission.
        // Re-enable them if the administrator switches back to an ordinary type.
        this.quotasTarget.querySelectorAll('input').forEach((input) => { input.disabled = giftOnly; });
    }
}
