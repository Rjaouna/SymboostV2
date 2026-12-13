import { Controller } from '@hotwired/stimulus';
import { renderErrorState, safeFetch } from '../lib/error_state.js';
import { parseJson } from '../lib/async_ui.js';
import { chartTheme, drawBarChart } from '../lib/chart_theme.js';

export default class extends Controller {
    static targets = ['ordersCanvas', 'ordersFeedback', 'quotaCanvas', 'quotaFeedback', 'stockCanvas', 'stockFeedback'];

    static values = { ordersUrl: String, usersUrl: String, stockUrl: String };

    connect() {
        this.connected = true;
        this.drawings = new Map();
        this.chartStates = new Map();
        this.animationFrames = new Map();
        this.handleVisibilityChange = this.handleVisibilityChange.bind(this);
        document.addEventListener('visibilitychange', this.handleVisibilityChange);
        this.handleMutation = () => { if (document.visibilityState === 'visible') void this.loadCharts(); };
        document.addEventListener('sb:mutation', this.handleMutation);
        this.requestController = new AbortController();
        this.resizeObserver = new ResizeObserver(() => window.requestAnimationFrame(() => this.redrawCharts()));
        this.availableCanvases().forEach((canvas) => this.resizeObserver.observe(canvas.parentElement));
        this.renderLoadingStates();
        this.loadCharts();

        if (this.hasOrdersCanvasTarget) {
            this.refreshTimer = window.setInterval(() => {
                if (document.visibilityState === 'visible') this.loadOrdersChart();
            }, 30000);
        }
    }

    disconnect() {
        this.connected = false;
        window.clearInterval(this.refreshTimer);
        document.removeEventListener('visibilitychange', this.handleVisibilityChange);
        document.removeEventListener('sb:mutation', this.handleMutation);
        this.requestController?.abort();
        this.resizeObserver?.disconnect();
        this.animationFrames?.forEach((frame) => window.cancelAnimationFrame(frame));
        this.animationFrames?.clear();
        this.chartStates?.clear();
        this.drawings?.clear();
    }

    handleVisibilityChange() {
        if (document.visibilityState === 'visible') this.loadCharts();
    }

    async loadCharts() {
        if (this.loadingCharts) return;
        this.loadingCharts = true;
        try { await Promise.all([
            this.hasOrdersCanvasTarget ? this.loadOrdersChart() : Promise.resolve(),
            this.hasQuotaCanvasTarget ? this.loadQuotaChart() : Promise.resolve(),
            this.hasStockCanvasTarget ? this.loadStockChart() : Promise.resolve(),
        ]); } finally { this.loadingCharts = false; }
    }

    async loadOrdersChart() {
        try {
            const orders = await this.fetchJson(this.ordersUrlValue);
            if (!this.connected) return;

            const counts = orders?.counts || {};
            const values = {
                'Validées': Number(counts.validee || 0),
                'En attente': Number(counts.en_attente || 0),
                'En cours': Number(counts.en_cours || 0),
            };
            const pendingCount = document.getElementById('totalEnAttente');
            if (pendingCount) pendingCount.textContent = String(values['En attente']);

            this.updateBarChart(this.ordersCanvasTarget, this.ordersFeedbackTarget, {
                labels: Object.keys(values), data: Object.values(values), colors: [chartTheme().colors[2], chartTheme().colors[3], chartTheme().colors[0]],
                xAxisTitle: 'Statuts des commandes', yAxisTitle: 'Nombre de commandes',
            });
        } catch (error) {
            this.showUnavailable(this.ordersCanvasTarget, this.ordersFeedbackTarget, 'Les données de commandes sont temporairement indisponibles.', error, () => this.loadOrdersChart());
        }
    }

    async loadQuotaChart() {
        try {
            const statistics = await this.fetchJson(this.usersUrlValue);
            if (!this.connected) return;

            const quotaOrder = ['Starter', 'Advanced', 'Premium', 'Suprême'];
            const quotaCounts = statistics?.counts || {};
            this.updateBarChart(this.quotaCanvasTarget, this.quotaFeedbackTarget, {
                labels: quotaOrder, data: quotaOrder.map((quota) => Number(quotaCounts[quota] || 0)), colors: chartTheme().colors,
                xAxisTitle: 'Types de quotas', yAxisTitle: 'Nombre de quotas',
            });
        } catch (error) {
            this.showUnavailable(this.quotaCanvasTarget, this.quotaFeedbackTarget, 'Les statistiques de quotas sont temporairement indisponibles.', error, () => this.loadQuotaChart());
        }
    }

    async loadStockChart() {
        try {
            const statistics = await this.fetchJson(this.stockUrlValue);
            if (!this.connected) return;

            const labels = Array.isArray(statistics?.labels) ? statistics.labels : [];
            const data = Array.isArray(statistics?.data) ? statistics.data.map(Number) : [];
            if (labels.length === 0) {
                this.showUnavailable(this.stockCanvasTarget, this.stockFeedbackTarget, 'Aucune carte disponible en stock pour le moment.');
                return;
            }

            const palette = chartTheme().colors;
            this.updateBarChart(this.stockCanvasTarget, this.stockFeedbackTarget, {
                labels, data, colors: labels.map((_, index) => palette[index % palette.length]),
                xAxisTitle: 'Types de cartes SIM', yAxisTitle: 'Nombre de cartes en stock', wrapLabels: true,
            });
        } catch (error) {
            this.showUnavailable(this.stockCanvasTarget, this.stockFeedbackTarget, 'Les données de stock sont temporairement indisponibles.', error, () => this.loadStockChart());
        }
    }

    async fetchJson(url) {
        const response = await safeFetch(url, { headers: { Accept: 'application/json' }, signal: this.requestController.signal });
        if (!response.ok) throw new Error('Les données ne sont pas disponibles pour le moment.');
        return parseJson(response);
    }

    renderLoadingStates() {
        this.availableCanvases().forEach((canvas) => {
            canvas.hidden = true;
            const feedback = canvas.parentElement.querySelector('[role="status"]');
            if (feedback) {
                feedback.textContent = 'Chargement des données…';
                feedback.classList.remove('d-none', 'is-warning');
                feedback.setAttribute('aria-busy', 'true');
            }
        });
    }

    setBarChart(canvas, feedback, options) {
        canvas.hidden = false;
        feedback.textContent = '';
        feedback.classList.add('d-none');
        feedback.removeAttribute('aria-busy');
        feedback.classList.remove('is-warning');
        this.chartStates.set(canvas, options);
        this.drawings.set(canvas, () => this.drawBarChart(canvas, options));
        this.drawings.get(canvas)();
    }

    updateBarChart(canvas, feedback, options) {
        const previous = this.chartStates.get(canvas);
        if (!previous) {
            this.setBarChart(canvas, feedback, options);
            return;
        }

        window.cancelAnimationFrame(this.animationFrames.get(canvas));
        canvas.hidden = false;
        feedback.textContent = '';
        feedback.classList.add('d-none');
        feedback.removeAttribute('aria-busy');
        feedback.classList.remove('is-warning');

        const startingData = options.data.map((_, index) => Number(previous.data[index] ?? 0));
        const scaleMax = Math.max(...startingData, ...options.data, 1);
        const startedAt = performance.now();
        const duration = chartTheme().reducedMotion ? 0 : chartTheme().duration;

        const animate = (timestamp) => {
            if (!this.connected) return;

            const progress = (duration === 0 ? 1 : Math.min((timestamp - startedAt) / duration, 1));
            const easedProgress = 1 - ((1 - progress) ** 3);
            const data = options.data.map((value, index) => {
                const interpolated = startingData[index] + ((Number(value) - startingData[index]) * easedProgress);
                return progress === 1 ? Number(value) : interpolated;
            });
            const animatedOptions = { ...options, data, scaleMax };
            this.chartStates.set(canvas, animatedOptions);
            this.drawings.set(canvas, () => this.drawBarChart(canvas, this.chartStates.get(canvas)));
            this.drawings.get(canvas)();

            if (progress < 1) {
                this.animationFrames.set(canvas, window.requestAnimationFrame(animate));
                return;
            }

            this.chartStates.set(canvas, options);
            this.drawings.set(canvas, () => this.drawBarChart(canvas, options));
            this.drawings.get(canvas)();
            this.animationFrames.delete(canvas);
        };

        this.animationFrames.set(canvas, window.requestAnimationFrame(animate));
    }

    redrawCharts() {
        if (this.connected) this.drawings.forEach((draw) => draw());
    }

    drawBarChart(canvas, options) {
        drawBarChart(canvas, options);
    }

    showUnavailable(canvas, feedback, message, error = null, onRetry = null) {
        if (!this.connected) return;
        this.drawings.delete(canvas);
        canvas.hidden = true;
        feedback.removeAttribute('aria-busy');
        feedback.classList.remove('d-none');
        feedback.classList.toggle('is-warning', Boolean(error));
        if (error) {
            console.error(message, error);
            renderErrorState(feedback, error, { variant: 'compact', onRetry });
        } else feedback.textContent = message;
    }

    availableCanvases() {
        return [this.hasOrdersCanvasTarget ? this.ordersCanvasTarget : null, this.hasQuotaCanvasTarget ? this.quotaCanvasTarget : null, this.hasStockCanvasTarget ? this.stockCanvasTarget : null].filter(Boolean);
    }
}
