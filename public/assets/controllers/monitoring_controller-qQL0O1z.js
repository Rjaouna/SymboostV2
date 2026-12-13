import { Controller } from '@hotwired/stimulus';
import { safeFetch, userErrorMessage } from '../lib/error_state.js';

const SVG_NS = 'http://www.w3.org/2000/svg';

export default class extends Controller {
    static targets = ['filters', 'events', 'detail', 'autoRefresh', 'announcement', 'exportLink'];
    static values = { eventsUrl: String, dataUrl: String, autoRefresh: Number };

    connect() {
        this.connected = true;
        this.page = 1;
        this.currentEventUrl = null;
        this.drawTrend();
        this.handleClicks = this.handleClicks.bind(this);
        this.element.addEventListener('click', this.handleClicks);
        this.handleVisibility = () => { if (!document.hidden && this.isAutoRefreshEnabled()) void this.refresh(); };
        document.addEventListener('visibilitychange', this.handleVisibility);
        this.scheduleRefresh();
    }

    disconnect() {
        this.connected = false;
        this.element.removeEventListener('click', this.handleClicks);
        document.removeEventListener('visibilitychange', this.handleVisibility);
        window.clearInterval(this.refreshTimer);
    }

    isAutoRefreshEnabled() {
        return !this.hasAutoRefreshTarget || this.autoRefreshTarget.checked;
    }

    scheduleRefresh() {
        window.clearInterval(this.refreshTimer);
        if (this.isAutoRefreshEnabled() && this.autoRefreshValue > 0) {
            this.refreshTimer = window.setInterval(() => {
                if (!document.hidden) void this.refresh();
            }, this.autoRefreshValue);
        }
    }

    async filter(event) {
        event.preventDefault();
        this.page = 1;
        await this.loadEvents();
    }

    async refresh() {
        await Promise.allSettled([this.loadEvents(), this.loadDashboard()]);
    }

    async loadEvents() {
        if (!this.hasFiltersTarget || !this.hasEventsTarget) return;
        const query = new URLSearchParams(new FormData(this.filtersTarget));
        for (const [key, value] of [...query.entries()]) if (!value) query.delete(key);
        query.set('page', String(this.page));
        if (this.hasExportLinkTarget) {
            const exportQuery = new URLSearchParams(query);
            exportQuery.delete('page');
            this.exportLinkTarget.href = `${this.exportLinkTarget.pathname}?${exportQuery}`;
        }
        try {
            const response = await safeFetch(`${this.eventsUrlValue}?${query}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Journal indisponible');
            const result = await response.json();
            if (!this.connected || typeof result.html !== 'string') return;
            this.eventsTarget.innerHTML = result.html;
            if (this.hasAnnouncementTarget) this.announcementTarget.textContent = `${result.total} événement(s) chargés.`;
        } catch (error) {
            if (this.hasAnnouncementTarget) this.announcementTarget.textContent = userErrorMessage(error);
        }
    }

    async loadDashboard() {
        try {
            const response = await safeFetch(this.dataUrlValue, { headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const data = await response.json();
            if (!this.connected) return;
            for (const [key, value] of Object.entries(data.stats || {})) {
                this.element.querySelectorAll(`[data-monitoring-stat="${key}"]`).forEach((element) => {
                    element.textContent = `${value}${element.dataset.suffix || ''}`;
                });
            }
            const chart = this.element.querySelector('[data-monitoring-chart]');
            if (chart && Array.isArray(data.trend)) {
                chart.dataset.series = JSON.stringify(data.trend);
                this.drawTrend();
            }
            const dot = this.element.querySelector('.monitoring-system-status');
            if (dot) {
                dot.classList.add('is-ready');
                dot.classList.remove('is-unavailable');
                dot.innerHTML = '<i class="bi bi-database-check" aria-hidden="true"></i> Journal opérationnel';
            }
        } catch {
            // Background refresh failures remain in the technical diagnostics and do not interrupt the operator.
        }
    }

    async openEvent(url) {
        if (!this.hasDetailTarget || !url) return;
        this.currentEventUrl = url;
        this.detailTarget.innerHTML = '<div class="monitoring-mini-empty"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Chargement du détail…</div>';
        const panel = document.getElementById('monitoringEventPanel');
        window.bootstrap?.Offcanvas.getOrCreateInstance(panel).show();
        try {
            const response = await safeFetch(url, { headers: { Accept: 'application/json' } });
            const result = await response.json();
            if (!response.ok || typeof result.html !== 'string') throw new Error(result.message || 'Détail indisponible');
            if (this.connected && this.currentEventUrl === url) this.detailTarget.innerHTML = result.html;
        } catch {
            if (this.connected) this.detailTarget.textContent = 'Le détail de cet événement est momentanément indisponible.';
        }
    }

    async resolve(event) {
        event.preventDefault();
        const form = event.currentTarget;
        await this.submitIncidentAction(form, 'Incident marqué comme résolu.', true);
    }

    async addNote(event) {
        event.preventDefault();
        const form = event.currentTarget;
        await this.submitIncidentAction(form, 'Note ajoutée.', false);
    }

    async updateStatus(event) {
        event.preventDefault();
        const form = event.currentTarget;
        await this.submitIncidentAction(form, 'Incident pris en charge.', true);
    }

    async submitIncidentAction(form, successMessage, refreshJournal) {
        const button = form.querySelector('button[type="submit"]');
        if (button) { button.disabled = true; button.setAttribute('aria-busy', 'true'); }
        try {
            const response = await safeFetch(form.dataset.resolveUrl || form.dataset.noteUrl || form.dataset.statusUrl, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const result = await response.json();
            if (!response.ok || result.success !== true) throw new Error(result.message || 'Action impossible.');
            window.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message: result.message || successMessage, level: 'success' } }));
            if (refreshJournal) {
                await Promise.all([this.loadEvents(), this.loadDashboard()]);
                if (this.currentEventUrl) await this.openEvent(this.currentEventUrl);
            } else if (this.currentEventUrl) {
                await this.openEvent(this.currentEventUrl);
            }
        } catch (error) {
            window.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message: userErrorMessage(error), level: 'error' } }));
        } finally {
            if (button?.isConnected) { button.disabled = false; button.removeAttribute('aria-busy'); }
        }
    }

    async handleClicks(event) {
        const detailButton = event.target.closest('[data-event-url]');
        if (detailButton) {
            event.preventDefault();
            await this.openEvent(detailButton.dataset.eventUrl);
            return;
        }
        const pageButton = event.target.closest('[data-monitor-page]');
        if (pageButton && !pageButton.disabled) {
            this.page = Math.max(1, Number(pageButton.dataset.monitorPage) || 1);
            await this.loadEvents();
        }
        const refreshButton = event.target.closest('[data-monitoring-refresh]');
        if (refreshButton) await this.refresh();
        const copyButton = event.target.closest('[data-copy-monitoring-detail]');
        if (copyButton && this.hasDetailTarget) {
            try {
                await navigator.clipboard.writeText(this.detailTarget.innerText.trim());
                window.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message: 'Détail copié.', level: 'success' } }));
            } catch {
                window.dispatchEvent(new CustomEvent('sb:ajax-feedback', { detail: { message: 'La copie n’est pas disponible dans ce navigateur.', level: 'warning' } }));
            }
        }
        const sortButton = event.target.closest('[data-monitor-sort]');
        if (sortButton && this.hasFiltersTarget) {
            const sortInput = this.filtersTarget.querySelector('[name="sort"]');
            const directionInput = this.filtersTarget.querySelector('[name="direction"]');
            const nextSort = sortButton.dataset.monitorSort;
            directionInput.value = sortInput.value === nextSort && directionInput.value === 'asc' ? 'desc' : 'asc';
            sortInput.value = nextSort;
            this.page = 1;
            await this.loadEvents();
        }
        if (event.target === this.autoRefreshTarget || event.target.closest('[data-monitoring-target="autoRefresh"]')) this.scheduleRefresh();
    }

    drawTrend() {
        const chart = this.element.querySelector('[data-monitoring-chart]');
        if (!chart) return;
        let rows = [];
        try { rows = JSON.parse(chart.dataset.series || '[]'); } catch { rows = []; }
        const width = 900;
        const height = 220;
        const padding = { top: 16, right: 12, bottom: 28, left: 36 };
        const plotWidth = width - padding.left - padding.right;
        const plotHeight = height - padding.top - padding.bottom;
        const maxValue = Math.max(1, ...rows.flatMap((row) => [Number(row.total) || 0, Number(row.errors) || 0, Number(row.network) || 0]));
        const svg = document.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        svg.setAttribute('preserveAspectRatio', 'none');
        svg.setAttribute('aria-hidden', 'true');

        for (let tick = 0; tick <= 3; tick += 1) {
            const y = padding.top + plotHeight * tick / 3;
            const line = document.createElementNS(SVG_NS, 'line');
            line.setAttribute('x1', String(padding.left)); line.setAttribute('x2', String(width - padding.right));
            line.setAttribute('y1', String(y)); line.setAttribute('y2', String(y)); line.setAttribute('class', 'monitoring-gridline');
            svg.append(line);
        }

        const series = [
            ['total', 'monitoring-line-total', 'Événements'],
            ['errors', 'monitoring-line-errors', 'Erreurs'],
            ['network', 'monitoring-line-network', 'Réseau'],
        ];
        for (const [key, cssClass, label] of series) {
            const points = rows.map((row, index) => {
                const x = rows.length <= 1 ? padding.left + plotWidth / 2 : padding.left + plotWidth * index / (rows.length - 1);
                const y = padding.top + plotHeight * (1 - (Number(row[key]) || 0) / maxValue);
                return { x, y, row };
            });
            const path = document.createElementNS(SVG_NS, 'polyline');
            path.setAttribute('points', points.map((point) => `${point.x},${point.y}`).join(' '));
            path.setAttribute('class', cssClass);
            svg.append(path);
            points.forEach((point) => {
                const dot = document.createElementNS(SVG_NS, 'circle');
                dot.setAttribute('cx', String(point.x)); dot.setAttribute('cy', String(point.y)); dot.setAttribute('r', key === 'total' ? '3' : '2.5');
                dot.setAttribute('class', `${cssClass}-point`);
                const title = document.createElementNS(SVG_NS, 'title');
                title.textContent = `${point.row.label} · ${label} : ${point.row[key]}`;
                dot.append(title); svg.append(dot);
            });
        }
        chart.replaceChildren(svg);
        chart.setAttribute('aria-label', rows.length ? `Tendance des événements sur ${rows.length} heures.` : 'Aucun événement enregistré sur cette période.');
    }
}
