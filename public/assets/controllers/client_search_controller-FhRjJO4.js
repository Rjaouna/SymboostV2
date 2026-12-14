import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'select', 'results'];
    static values = {
        maxResults: { type: Number, default: 8 },
        minimumLength: { type: Number, default: 0 },
    };

    connect() {
        this.activeIndex = -1;
        this.options = Array.from(this.selectTarget.options)
            .filter((option) => option.value !== '')
            .map((option) => ({
                label: option.textContent.trim(),
                searchValue: this.normalize(option.dataset.clientSearchValue || option.textContent),
                value: option.value,
            }));

        const selectedOption = this.selectTarget.selectedOptions[0];
        if (selectedOption?.value) {
            this.inputTarget.value = selectedOption.textContent.trim();
        }
    }

    open() {
        if (this.inputTarget.value.trim().length < this.minimumLengthValue) {
            this.hideResults();
            return;
        }
        this.search();
    }

    search() {
        const query = this.normalize(this.inputTarget.value);
        if (query.length < this.minimumLengthValue) {
            this.hideResults();
            return;
        }
        const matches = this.options
            .filter((option) => query === '' || option.searchValue.includes(query))
            .slice(0, this.maxResultsValue);

        this.activeIndex = matches.length > 0 ? 0 : -1;
        this.matches = matches;
        this.renderResults();
    }

    handleKeydown(event) {
        if (event.key === 'Escape') {
            this.hideResults();
            this.inputTarget.blur();
            return;
        }

        if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) {
            return;
        }

        if (event.key === 'Enter' && this.activeIndex < 0) {
            return;
        }

        event.preventDefault();

        if (event.key === 'ArrowDown') {
            this.activeIndex = Math.min(this.activeIndex + 1, this.matches.length - 1);
        } else if (event.key === 'ArrowUp') {
            this.activeIndex = Math.max(this.activeIndex - 1, 0);
        } else {
            this.selectOption(this.matches[this.activeIndex]);
            return;
        }

        this.renderResults();
    }

    select(event) {
        const option = this.matches[Number(event.currentTarget.dataset.index)];
        if (option) {
            this.selectOption(option);
        }
    }

    close() {
        window.setTimeout(() => {
            this.hideResults();

            if (!this.selectTarget.value) {
                this.inputTarget.value = '';
            }
        }, 150);
    }

    selectOption(option) {
        this.selectTarget.value = option.value;
        this.selectTarget.dispatchEvent(new Event('change', { bubbles: true }));
        this.inputTarget.value = option.label;
        this.hideResults();
        this.inputTarget.focus();
    }

    renderResults() {
        this.resultsTarget.replaceChildren();

        if (this.matches.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'sb-client-search-empty';
            empty.textContent = 'Aucun client trouvé.';
            this.resultsTarget.append(empty);
        } else {
            this.matches.forEach((option, index) => {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'sb-client-search-option';
                item.classList.toggle('is-active', index === this.activeIndex);
                item.dataset.action = 'mousedown->client-search#select';
                item.dataset.index = String(index);
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(index === this.activeIndex));
                item.textContent = option.label;
                this.resultsTarget.append(item);
            });
        }

        this.resultsTarget.hidden = false;
        this.inputTarget.setAttribute('aria-expanded', 'true');
    }

    hideResults() {
        this.resultsTarget.hidden = true;
        this.inputTarget.setAttribute('aria-expanded', 'false');
    }

    normalize(value) {
        return String(value)
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLocaleLowerCase();
    }
}
