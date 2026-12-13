import { Controller } from '@hotwired/stimulus';
import { announce, confirmAction } from '../lib/async_ui.js';

export default class extends Controller {
    async confirm() {
        const accepted = await confirmAction('Démonstration de la confirmation commune. Aucune donnée ne sera modifiée.');
        if (this.element.isConnected && accepted) announce('Exemple confirmé. Aucune donnée modifiée.', 'success');
    }
}
