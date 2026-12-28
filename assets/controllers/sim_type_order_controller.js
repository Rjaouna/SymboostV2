import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = { url: String, token: String };

    connect() {
        this.items = () => [...this.element.querySelectorAll('[data-order-item]')];
        this.ids = () => this.items().map(item => Number(item.dataset.orderItem));
        this.start = this.start.bind(this);
        this.over = this.over.bind(this);
        this.end = this.end.bind(this);
        this.element.addEventListener('dragstart', this.start);
        this.element.addEventListener('dragover', this.over);
        this.element.addEventListener('dragend', this.end);
        this.element.addEventListener('drop', this.end);
    }

    disconnect() {
        this.element.removeEventListener('dragstart', this.start);
        this.element.removeEventListener('dragover', this.over);
        this.element.removeEventListener('dragend', this.end);
        this.element.removeEventListener('drop', this.end);
    }

    start(event) {
        if (this.busy || !event.target.closest('[data-order-handle]')) { event.preventDefault(); return; }
        this.dragged = event.target.closest('[data-order-item]');
        if (!this.dragged) return;
        this.before = this.ids();
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', this.dragged.dataset.orderItem);
        this.dragged.classList.add('is-dragging');
    }

    over(event) {
        const target = event.target.closest('[data-order-item]');
        if (!this.dragged || !target || target === this.dragged) return;
        event.preventDefault();
        const rect = target.getBoundingClientRect();
        target.parentNode.insertBefore(this.dragged, event.clientY < rect.top + rect.height / 2 ? target : target.nextSibling);
    }

    end(event) {
        if (!this.dragged) return;
        if (event.type === 'drop') event.preventDefault();
        this.dragged.classList.remove('is-dragging');
        this.dragged = null;
        if (event.type === 'drop') {
            void this.save(this.before);
        } else {
            const byId = new Map(this.items().map(item => [Number(item.dataset.orderItem), item]));
            const parent = this.items()[0]?.parentNode;
            if (parent) for (const id of this.before) if (byId.has(id)) parent.appendChild(byId.get(id));
        }
    }

    up(event) { this.move(event, -1); }
    down(event) { this.move(event, 1); }

    move(event, direction) {
        if (this.busy) return;
        const item = event.currentTarget.closest('[data-order-item]');
        const items = this.items();
        const index = items.indexOf(item);
        const target = items[index + direction];
        if (!target) return;
        const before = this.ids();
        target.parentNode.insertBefore(item, direction < 0 ? target : target.nextSibling);
        event.currentTarget.focus();
        void this.save(before);
    }

    feedback(message) {
        let status = this.element.querySelector('[data-order-feedback]') || this.feedbackElement;
        if (!status) {
            status = document.createElement('span');
            status.className = 'sb-order-feedback';
            status.setAttribute('role', 'status');
            this.element.closest('.table-responsive')?.after(status);
            this.feedbackElement = status;
        }
        status.textContent = message;
    }

    async save(before) {
        const after = this.ids();
        if (!before || before.join() === after.join()) return;
        this.busy = true;
        this.feedback('Enregistrement…');
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.tokenValue },
                body: JSON.stringify({ before, after }),
            });
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Enregistrement impossible.');
            this.feedback('Ordre enregistré.');
        } catch (error) {
            const byId = new Map(this.items().map(item => [Number(item.dataset.orderItem), item]));
            const parent = this.items()[0]?.parentNode;
            if (parent) for (const id of before) if (byId.has(id)) parent.appendChild(byId.get(id));
            this.feedback(error.message || 'Enregistrement impossible. Rechargez la page.');
        } finally {
            this.busy = false;
        }
    }
}
