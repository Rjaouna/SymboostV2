import { Controller } from '@hotwired/stimulus';
import { renderErrorState, safeFetch } from '../lib/error_state.js';

export default class extends Controller {
    static targets = ['form', 'rangeButton', 'rangeLabel', 'rangePanel', 'from', 'to', 'status', 'rows', 'loadMore', 'resultCount'];

    connect() {
        this.searchTimeout = null;
        this.isLoadingMore = false;
        this.canLoadMore = false;
        this.closeOnOutsideClick = this.closeOnOutsideClick.bind(this);
        this.armLoadMore = this.armLoadMore.bind(this);
        document.addEventListener('click', this.closeOnOutsideClick);
        window.addEventListener('scroll', this.armLoadMore, { passive: true });
        this.loadMoreObserver = 'IntersectionObserver' in window
            ? new IntersectionObserver((entries) => {
                if (this.canLoadMore && entries.some((entry) => entry.isIntersecting)) {
                    this.canLoadMore = false;
                    this.loadMore();
                }
            }, { rootMargin: '240px 0px' })
            : null;
        this.observeLoadMore();
        this.updateRangeLabel();
    }

    disconnect() {
        window.clearTimeout(this.searchTimeout);
        this.abortController?.abort();
        this.loadMoreAbortController?.abort();
        this.loadMoreObserver?.disconnect();
        document.removeEventListener('click', this.closeOnOutsideClick);
        window.removeEventListener('scroll', this.armLoadMore);
    }

    schedule(event) {
        window.clearTimeout(this.searchTimeout);
        const search = event.currentTarget;
        const selectionStart = search.selectionStart;
        const selectionEnd = search.selectionEnd;

        this.searchTimeout = window.setTimeout(() => this.apply({
            focusSearch: true,
            searchValue: search.value,
            selectionStart,
            selectionEnd,
        }), 750);
    }

    submit(event) {
        event.preventDefault();
        this.apply();
    }

    reset() {
        window.clearTimeout(this.searchTimeout);
        this.formTarget.querySelectorAll('input, select').forEach((field) => {
            if (field.type !== 'hidden') {
                field.value = '';
            }
        });
        this.updateRangeLabel();
        this.apply();
    }

    toggleRange(event) {
        event.preventDefault();
        this.rangePanelTarget.hidden = !this.rangePanelTarget.hidden;
        this.rangeButtonTarget.setAttribute('aria-expanded', String(!this.rangePanelTarget.hidden));

        if (!this.rangePanelTarget.hidden) {
            (this.fromTarget.value ? this.toTarget : this.fromTarget).focus();
        }
    }

    updateRange() {
        this.updateRangeLabel();

        if (this.fromTarget.value && this.toTarget.value) {
            this.rangePanelTarget.hidden = true;
            this.rangeButtonTarget.setAttribute('aria-expanded', 'false');
            this.apply();
            return;
        }

        if (!this.fromTarget.value && !this.toTarget.value) {
            this.apply();
        }
    }

    async apply({ focusSearch = false, searchValue = null, selectionStart = null, selectionEnd = null } = {}) {
        this.abortController?.abort();
        const abortController = new AbortController();
        this.abortController = abortController;
        const url = this.buildUrl();
        this.element.setAttribute('aria-busy', 'true');
        this.statusTarget.classList.add('visually-hidden');
        this.statusTarget.textContent = 'Mise à jour des commandes…';

        try {
            const response = await safeFetch(url, {
                headers: {
                    Accept: 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: abortController.signal,
            });

            if (!response.ok) {
                throw new Error('Impossible de mettre à jour les commandes.');
            }

            const documentResponse = new DOMParser().parseFromString(await response.text(), 'text/html');
            const replacement = documentResponse.getElementById(this.element.id);

            if (!replacement) {
                throw new Error('Réponse serveur incomplète.');
            }

            if (this.abortController !== abortController) {
                return;
            }

            window.history.replaceState({}, '', url);
            this.element.replaceWith(replacement);

            if (focusSearch) {
                const replacementSearch = replacement.querySelector('#order-search');

                if (replacementSearch && replacementSearch.value === searchValue) {
                    window.requestAnimationFrame(() => {
                        replacementSearch.focus();
                        const length = replacementSearch.value.length;
                        replacementSearch.setSelectionRange(
                            Math.min(selectionStart ?? length, length),
                            Math.min(selectionEnd ?? length, length),
                        );
                    });
                }
            }
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            this.statusTarget.classList.remove('visually-hidden');
            renderErrorState(this.statusTarget, error, {
                variant: 'compact',
                fallback: 'Les commandes n’ont pas pu être chargées.',
                onRetry: () => this.apply({ focusSearch, searchValue, selectionStart, selectionEnd }),
            });
        } finally {
            if (this.abortController === abortController) {
                this.abortController = null;
                this.element.removeAttribute('aria-busy');
            }
        }
    }

    async loadMore(event) {
        event?.preventDefault();

        if (this.isLoadingMore || !this.hasLoadMoreTarget) {
            return;
        }

        const trigger = this.loadMoreTarget;
        const nextUrl = trigger.dataset.nextUrl;

        if (!nextUrl) {
            return;
        }

        this.isLoadingMore = true;
        trigger.classList.add('is-loading');
        trigger.setAttribute('aria-busy', 'true');
        this.loadMoreObserver?.unobserve(trigger);

        const abortController = new AbortController();
        this.loadMoreAbortController = abortController;

        try {
            const response = await safeFetch(nextUrl, {
                headers: {
                    Accept: 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: abortController.signal,
            });

            if (!response.ok) {
                throw new Error('Impossible de charger les commandes suivantes.');
            }

            const documentResponse = new DOMParser().parseFromString(await response.text(), 'text/html');
            const replacement = documentResponse.getElementById(this.element.id);
            const nextRows = replacement?.querySelector('[data-orders-filter-target="rows"]');

            if (!nextRows) {
                throw new Error('Réponse serveur incomplète.');
            }

            if (this.loadMoreAbortController !== abortController) {
                return;
            }

            this.rowsTarget.insertAdjacentHTML('beforeend', nextRows.innerHTML);
            const nextCount = replacement.querySelector('[data-orders-filter-target="resultCount"]');

            if (nextCount && this.hasResultCountTarget) {
                this.resultCountTarget.textContent = nextCount.textContent;
            }

            const nextTrigger = replacement.querySelector('[data-orders-filter-target="loadMore"]');
            trigger.replaceWith(nextTrigger ?? document.createDocumentFragment());
            this.statusTarget.replaceChildren();
            this.statusTarget.classList.add('visually-hidden');
            this.observeLoadMore();
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            this.statusTarget.classList.remove('visually-hidden');
            renderErrorState(this.statusTarget, error, {
                variant: 'compact',
                fallback: 'Les commandes suivantes n’ont pas pu être chargées.',
                onRetry: () => this.loadMore(),
            });
            trigger.classList.remove('is-loading');
            trigger.removeAttribute('aria-busy');
        } finally {
            if (this.loadMoreAbortController === abortController) {
                this.loadMoreAbortController = null;
                this.isLoadingMore = false;
            }
        }
    }

    observeLoadMore() {
        this.loadMoreObserver?.disconnect();

        if (this.hasLoadMoreTarget) {
            this.loadMoreObserver?.observe(this.loadMoreTarget);
        }
    }

    armLoadMore() {
        this.canLoadMore = true;
    }

    buildUrl() {
        const url = new URL(this.formTarget.action, window.location.origin);
        const parameters = new URLSearchParams();

        new FormData(this.formTarget).forEach((value, key) => {
            if (String(value).trim() !== '') {
                parameters.set(key, String(value));
            }
        });

        url.search = parameters.toString();

        return url.toString();
    }

    updateRangeLabel() {
        if (!this.fromTarget.value && !this.toTarget.value) {
            this.rangeLabelTarget.textContent = 'Toutes les dates';
            return;
        }

        const format = (value) => new Intl.DateTimeFormat('fr-FR').format(new Date(`${value}T12:00:00`));
        const from = this.fromTarget.value ? format(this.fromTarget.value) : 'Début';
        const to = this.toTarget.value ? format(this.toTarget.value) : 'Aujourd’hui';
        this.rangeLabelTarget.textContent = `${from} - ${to}`;
    }

    closeOnOutsideClick(event) {
        if (!this.hasRangePanelTarget || this.rangePanelTarget.hidden) {
            return;
        }

        if (!this.rangePanelTarget.contains(event.target) && !this.rangeButtonTarget.contains(event.target)) {
            this.rangePanelTarget.hidden = true;
            this.rangeButtonTarget.setAttribute('aria-expanded', 'false');
        }
    }
}
