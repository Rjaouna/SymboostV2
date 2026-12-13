import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';
import { mutation, parseJson } from '../lib/async_ui.js';

export default class extends Controller {
    static targets = [
        'input',
        'feedback',
        'typeOption',
        'typeInfo',
        'selectedTypeName',
        'lastPrefix',
        'scanInfo',
        'typeModal',
        'submit',
        'history',
        'historyCount',
        'emptyHistory',
        'lastScan',
    ];

    static values = {
        endpoint: String,
        token: String,
        codeFormats: Array,
        selectedTypeId: String,
    };

    connect() {
        this.busy = false;
        this.updateSelectedType();
    }

    handleInput() {
        const code = this.normalizeCode(this.inputTarget.value);
        this.inputTarget.value = code;

        if (this.busy) {
            return;
        }

        if (code.length === 0) {
            this.showFeedback('');
            return;
        }

        if (this.matchesActiveFormat(code)) {
            void this.processCode();
            return;
        }

        this.showFeedback(this.formatProgressMessage(code));
    }

    submit(event) {
        event.preventDefault();
        void this.processCode();
    }

    prepareTypeSelection() {
        const currentType = this.selectedTypeIdValue;
        const currentOption = this.typeOptionTargets.find((input) => input.value === currentType);

        if (currentOption) {
            currentOption.checked = true;
        }
    }

    confirmType() {
        const selectedOption = this.typeOptionTargets.find((input) => input.checked);

        if (!selectedOption) {
            this.showFeedback('Sélectionnez un type de carte.', 'error');
            return;
        }

        this.selectedTypeIdValue = selectedOption.value;
        this.updateSelectedType();
    }

    focusInput() {
        window.setTimeout(() => this.inputTarget.focus(), 0);
    }

    closeScanInfo(event) {
        if (!this.hasScanInfoTarget || !this.scanInfoTarget.open) return;
        if (event.type === 'click' && this.scanInfoTarget.contains(event.target)) return;

        this.scanInfoTarget.open = false;
        if (event.type === 'keydown') {
            event.preventDefault();
            event.stopPropagation();
            this.scanInfoTarget.querySelector('summary').focus();
        }
    }

    async processCode() {
        if (this.busy) {
            return;
        }

        const codeChapelet = this.normalizeCode(this.inputTarget.value);
        const selectedType = this.typeOptionTargets.find(
            (input) => input.value === this.selectedTypeIdValue,
        );

        this.inputTarget.value = codeChapelet;

        if (!selectedType) {
            this.showFeedback('Sélectionnez un type de carte avant de scanner.', 'error');
            return;
        }

        this.setBusy(true);
        this.showFeedback('Ajout du chapelet au stock en cours…', 'pending');

        try {
            const response = await safeFetch(this.endpointValue, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.tokenValue,
                },
                body: JSON.stringify({
                    codeChapelet,
                    typeCarteId: selectedType.value,
                }),
            });
            const payload = await parseJson(response);

            if (!response.ok) {
                throw new Error(payload.error || payload.message || 'Le scan n’a pas pu être terminé. Vérifiez son résultat avant de réessayer.');
            }

            this.showFeedback(payload.message || 'Le chapelet a été ajouté au stock.', 'success');
            this.prependHistoryEntry(payload.chapelet);
            this.updateLastPrefix(payload.chapelet?.codeChapelet);
            this.renderLastScan(payload.lastScan);
            mutation({ source: 'stock-scan' });
        } catch (error) {
            this.showFeedback(error.message || 'Une erreur est survenue pendant le scan.', 'error');
        } finally {
            this.inputTarget.value = '';
            this.setBusy(false);
            this.inputTarget.focus();
        }
    }

    updateSelectedType() {
        const selectedType = this.typeOptionTargets.find(
            (input) => input.value === this.selectedTypeIdValue,
        );

        if (!selectedType) {
            this.typeInfoTarget.textContent = 'Sélectionnez un type de carte.';
            return;
        }

        const typeName = document.createElement('strong');
        typeName.textContent = selectedType.dataset.name;
        this.typeInfoTarget.replaceChildren(document.createTextNode('Type sélectionné : '), typeName);
        this.selectedTypeNameTarget.textContent = selectedType.dataset.name;
    }

    prependHistoryEntry(chapelet) {
        if (!this.hasHistoryTarget || !chapelet) {
            return;
        }

        if (this.hasEmptyHistoryTarget) {
            this.emptyHistoryTarget.remove();
        }

        const row = document.createElement('tr');
        row.dataset.historyEntry = '';

        const codeCell = document.createElement('td');
        const code = document.createElement('span');
        code.className = 'sb-code-value';
        code.textContent = chapelet.codeChapelet;
        codeCell.append(code);

        const typeCell = document.createElement('td');
        typeCell.className = 'sb-scan-history-type';
        const typeName = document.createElement('strong');
        typeName.textContent = chapelet.type?.nom || 'Type non renseigné';
        const typeCode = document.createElement('small');
        typeCode.textContent = chapelet.type?.code || '—';
        typeCell.append(typeName, typeCode);

        const cardsCell = document.createElement('td');
        const cards = document.createElement('span');
        cards.className = 'sb-status sb-status-success';
        cards.textContent = `${chapelet.cardCount ?? '—'} cartes`;
        cardsCell.append(cards);

        const dateCell = document.createElement('td');
        const time = document.createElement('time');
        time.dateTime = chapelet.createdAt;
        time.textContent = this.formatDateTime(chapelet.createdAt);
        dateCell.append(time);

        row.append(codeCell, typeCell, cardsCell, dateCell);
        this.historyTarget.prepend(row);

        const entries = [...this.historyTarget.querySelectorAll('[data-history-entry]')];
        entries.slice(20).forEach((entry) => entry.remove());

        if (this.hasHistoryCountTarget) {
            this.historyCountTarget.textContent = String(Math.min(entries.length, 20));
        }
    }

    renderLastScan(lastScan) {
        if (!lastScan || !this.hasLastScanTarget) {
            return;
        }

        const cards = Array.isArray(lastScan.cards) ? lastScan.cards : [];
        const panel = this.lastScanTarget;
        panel.hidden = false;
        const cardsDisclosure = panel.querySelector('[data-last-scan-cards-disclosure]');
        if (cardsDisclosure) cardsDisclosure.open = false;
        panel.querySelector('[data-last-scan-type]').textContent = lastScan.type || 'Type non renseigné';
        panel.querySelector('[data-last-scan-code]').textContent = lastScan.code || '—';
        panel.querySelector('[data-last-scan-count]').textContent = `${cards.length} carte${cards.length > 1 ? 's' : ''}`;

        const cardsContainer = panel.querySelector('[data-last-scan-cards]');
        cardsContainer.replaceChildren(...cards.map((card) => {
            const item = document.createElement('span');
            item.className = 'sb-code-value';
            item.textContent = card;
            return item;
        }));
    }

    formatDateTime(value) {
        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return 'À l’instant';
        }

        return new Intl.DateTimeFormat('fr-FR', {
            dateStyle: 'short',
            timeStyle: 'short',
        }).format(date);
    }

    normalizeCode(value) {
        return value.replace(/\s+/g, '').toUpperCase();
    }

    matchesActiveFormat(code) {
        return this.activeFormats().some(({ prefix, digits }) => (
            code.length === prefix.length + digits
            && code.startsWith(prefix)
            && /^\d+$/.test(code.slice(prefix.length))
        ));
    }

    formatProgressMessage(code) {
        const formats = this.activeFormats();

        if (formats.length === 0) {
            return 'Aucun format de chapelet actif n’est configuré.';
        }

        const format = formats.find(({ prefix }) => code.startsWith(prefix));

        if (!format) {
            const partialPrefix = formats.find(({ prefix }) => prefix.startsWith(code));
            if (partialPrefix) {
                return `Lecture du préfixe ${code}…`;
            }

            return `Préfixe non reconnu. Formats autorisés : ${formats.map(({ prefix }) => prefix).join(', ')}.`;
        }

        const suffix = code.slice(format.prefix.length);
        if (!/^\d*$/.test(suffix)) {
            return `Le format ${format.prefix} doit être suivi de ${format.digits} chiffres.`;
        }

        if (suffix.length > format.digits) {
            return `Le format ${format.prefix} accepte exactement ${format.digits} chiffres après le préfixe.`;
        }

        return `Format ${format.prefix} : ${suffix.length}/${format.digits} chiffres lus.`;
    }

    activeFormats() {
        return this.codeFormatsValue
            .map((format) => ({
                prefix: String(format.prefix || '').toUpperCase(),
                digits: Number(format.digits),
            }))
            .filter(({ prefix, digits }) => prefix !== '' && Number.isInteger(digits) && digits > 0)
            .sort((left, right) => right.prefix.length - left.prefix.length);
    }

    updateLastPrefix(code) {
        if (!this.hasLastPrefixTarget || !code) {
            return;
        }

        const prefix = this.activeFormats().find((format) => code.startsWith(format.prefix))?.prefix;
        this.lastPrefixTarget.textContent = prefix || 'Format non reconnu';
    }

    setBusy(busy) {
        this.busy = busy;
        this.inputTarget.disabled = busy;
        this.submitTarget.disabled = busy;
        this.element.setAttribute('aria-busy', String(busy));
    }

    showFeedback(message, state = '') {
        this.feedbackTarget.textContent = state === 'error' ? userErrorMessage(message, 'Le scan n’a pas pu être confirmé. Vérifiez son résultat avant de réessayer.') : message;
        this.feedbackTarget.className = `sb-scan-feedback${state ? ` is-${state}` : ''}`;
    }
}
