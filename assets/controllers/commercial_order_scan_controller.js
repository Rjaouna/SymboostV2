import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['code', 'submit', 'status', 'lines', 'done'];

    async scan(event) {
        event.preventDefault();
        if (this.busy) return;
        this.busy = true;
        this.submitTarget.disabled = true;
        this.statusTarget.textContent = 'Enregistrement…';
        const form = event.currentTarget;
        try {
            const response = await fetch(window.location.href, {
                method: 'POST', body: new FormData(form), credentials: 'same-origin',
                headers: {Accept: 'application/json'},
            });
            if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Session expirée. Rouvrez la commande.');
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Le scan a échoué.');
            this.linesTarget.replaceChildren(...data.lines.map(line => {
                const row = document.createElement('div');
                row.textContent = line.name + ' · ' + line.validated + ' / ' + line.quantity + ' SIM';
                return row;
            }));
            this.statusTarget.textContent = data.complete ? 'Commande entièrement pointée.' : 'Chapelet enregistré.';
            this.codeTarget.value = '';
            if (data.complete) {
                this.codeTarget.disabled = true;
                this.doneTarget.hidden = false;
            } else this.codeTarget.focus();
            this.complete = data.complete;
        } catch (error) {
            this.statusTarget.textContent = error.message || 'Connexion interrompue. Vérifiez la commande avant de rescanner.';
        } finally {
            this.busy = false;
            this.submitTarget.disabled = !!this.complete;
        }
    }
}
