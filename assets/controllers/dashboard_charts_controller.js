import { Controller } from '@hotwired/stimulus';
import { parseJson } from '../lib/async_ui.js';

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
        this.renderLoadingPreviews();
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
                labels: Object.keys(values), data: Object.values(values), colors: ['#72c59a', '#d99479', '#84a8ec'],
                xAxisTitle: 'Statuts des commandes', yAxisTitle: 'Nombre de commandes',
            });
        } catch (error) {
            this.showUnavailable(this.ordersCanvasTarget, this.ordersFeedbackTarget, 'Les données de commandes sont temporairement indisponibles.', error);
        }
    }

    async loadQuotaChart() {
        try {
            const statistics = await this.fetchJson(this.usersUrlValue);
            if (!this.connected) return;

            const quotaOrder = ['Starter', 'Advanced', 'Premium', 'Suprême'];
            const quotaCounts = statistics?.counts || {};
            this.updateBarChart(this.quotaCanvasTarget, this.quotaFeedbackTarget, {
                labels: quotaOrder, data: quotaOrder.map((quota) => Number(quotaCounts[quota] || 0)), colors: ['#ca68e5', '#d98a78', '#84a8ec', '#72c7e7'],
                xAxisTitle: 'Types de quotas', yAxisTitle: 'Nombre de quotas',
            });
        } catch (error) {
            this.showUnavailable(this.quotaCanvasTarget, this.quotaFeedbackTarget, 'Les statistiques de quotas sont temporairement indisponibles.', error);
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

            const palette = ['#ca68e5', '#d98a78', '#84a8ec', '#72c7e7', '#9ecb75', '#e5a861'];
            this.updateBarChart(this.stockCanvasTarget, this.stockFeedbackTarget, {
                labels, data, colors: labels.map((_, index) => palette[index % palette.length]),
                xAxisTitle: 'Types de cartes SIM', yAxisTitle: 'Nombre de cartes en stock', wrapLabels: true,
            });
        } catch (error) {
            this.showUnavailable(this.stockCanvasTarget, this.stockFeedbackTarget, 'Les données de stock sont temporairement indisponibles.', error);
        }
    }

    async fetchJson(url) {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: this.requestController.signal });
        if (!response.ok) throw new Error(`La requête ${url} a échoué (${response.status}).`);
        return parseJson(response);
    }

    renderLoadingPreviews() {
        if (this.hasOrdersCanvasTarget) {
            this.setBarChart(this.ordersCanvasTarget, this.ordersFeedbackTarget, {
                labels: ['Validées', 'En attente', 'En cours'],
                data: this.previewValues(3, 1, 4),
                colors: ['#72c59a', '#d99479', '#84a8ec'],
                xAxisTitle: 'Statuts des commandes',
                yAxisTitle: 'Nombre de commandes',
            });
        }

        if (this.hasQuotaCanvasTarget) {
            this.setBarChart(this.quotaCanvasTarget, this.quotaFeedbackTarget, {
                labels: ['Starter', 'Advanced', 'Premium', 'Suprême'],
                data: this.previewValues(4, 1, 5),
                colors: ['#ca68e5', '#d98a78', '#84a8ec', '#72c7e7'],
                xAxisTitle: 'Types de quotas',
                yAxisTitle: 'Nombre de quotas',
            });
        }

        if (this.hasStockCanvasTarget) {
            this.setBarChart(this.stockCanvasTarget, this.stockFeedbackTarget, {
                labels: ['Carte SIM 5', 'Carte SIM 10', 'Carte SIM 20'],
                data: this.previewValues(3, 3, 12),
                colors: ['#ca68e5', '#d98a78', '#84a8ec'],
                xAxisTitle: 'Types de cartes SIM',
                yAxisTitle: 'Nombre de cartes en stock',
                wrapLabels: true,
            });
        }
    }

    previewValues(count, minimum, maximum) {
        const safeMinimum = Math.max(0, Math.min(Number(minimum) || 0, 9999));
        const safeMaximum = Math.max(safeMinimum, Math.min(Number(maximum) || safeMinimum, 9999));

        return Array.from(
            { length: count },
            () => safeMinimum + Math.floor(Math.random() * (safeMaximum - safeMinimum + 1)),
        );
    }

    setBarChart(canvas, feedback, options) {
        canvas.hidden = false;
        feedback.textContent = '';
        feedback.classList.add('d-none');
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

        const startingData = options.data.map((_, index) => Number(previous.data[index] ?? this.previewValues(1, 1, 5)[0]));
        const scaleMax = Math.max(...startingData, ...options.data, 1);
        const startedAt = performance.now();
        const duration = 560;

        const animate = (timestamp) => {
            if (!this.connected) return;

            const progress = Math.min((timestamp - startedAt) / duration, 1);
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

    drawBarChart(canvas, { labels, data, colors, xAxisTitle, yAxisTitle, scaleMax = null, wrapLabels = false }) {
        const bounds = canvas.getBoundingClientRect();
        const width = Math.max(Math.floor(bounds.width), 240);
        const height = Math.max(Math.floor(bounds.height), 220);
        const pixelRatio = window.devicePixelRatio || 1;
        canvas.width = width * pixelRatio;
        canvas.height = height * pixelRatio;

        const context = canvas.getContext('2d');
        context.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0);
        context.clearRect(0, 0, width, height);

        const margin = { top: 12, right: 12, bottom: wrapLabels ? 66 : 46, left: 42 };
        const chartWidth = width - margin.left - margin.right;
        const chartHeight = height - margin.top - margin.bottom;
        const maximum = Math.max(scaleMax ?? 0, ...data, 0);
        const yMax = Math.max(1, Math.ceil(maximum / 5) * 5);
        const ticks = 5;

        context.strokeStyle = 'rgba(96, 96, 103, 0.16)';
        context.lineWidth = 1;
        context.fillStyle = '#6d6d73';
        context.textAlign = 'right';
        context.font = '11px Arial, sans-serif';
        for (let tick = 0; tick <= ticks; tick += 1) {
            const value = (yMax / ticks) * tick;
            const y = margin.top + chartHeight - (chartHeight / ticks) * tick;
            context.beginPath();
            context.moveTo(margin.left, y);
            context.lineTo(margin.left + chartWidth, y);
            context.stroke();
            context.fillText(String(Math.round(value)), margin.left - 8, y + 4);
        }

        context.save();
        context.translate(13, margin.top + chartHeight / 2);
        context.rotate(-Math.PI / 2);
        context.textAlign = 'center';
        context.fillText(yAxisTitle, 0, 0);
        context.restore();

        const step = chartWidth / Math.max(labels.length, 1);
        const barWidth = Math.max(12, Math.min(72, step - Math.max(10, chartWidth * 0.045)));
        context.textAlign = 'center';
        labels.forEach((label, index) => {
            const value = Math.max(0, Number(data[index] || 0));
            const barHeight = (value / yMax) * chartHeight;
            const x = margin.left + step * index + (step - barWidth) / 2;
            const y = margin.top + chartHeight - barHeight;
            context.fillStyle = colors[index] || '#ef233c';
            context.fillRect(x, y, barWidth, barHeight);

            context.fillStyle = '#16161a';
            context.font = '600 11px Arial, sans-serif';
            context.fillText(String(Math.round(value)), x + barWidth / 2, Math.max(margin.top + 11, y - 6));
            context.fillStyle = '#6d6d73';
            context.font = '11px Arial, sans-serif';
            const labelLines = wrapLabels ? this.wrapLabel(label) : [this.truncateLabel(label, 14)];
            labelLines.forEach((line, lineIndex) => {
                context.fillText(line, x + barWidth / 2, margin.top + chartHeight + 18 + (lineIndex * 13));
            });
        });

        context.fillStyle = '#6d6d73';
        context.font = '11px Arial, sans-serif';
        context.fillText(xAxisTitle, margin.left + chartWidth / 2, height - 7);
    }

    truncateLabel(label, length) {
        return label.length > length ? `${label.slice(0, length - 1)}…` : label;
    }

    wrapLabel(label, lineLength = 11) {
        const words = String(label).trim().split(/\s+/).filter(Boolean);
        if (words.length === 0) return [''];

        const lines = [''];
        words.forEach((word) => {
            const currentLine = lines[lines.length - 1];
            const nextLine = currentLine ? `${currentLine} ${word}` : word;

            if (nextLine.length <= lineLength || currentLine === '') {
                lines[lines.length - 1] = nextLine;
            } else if (lines.length < 2) {
                lines.push(word);
            } else {
                lines[1] = `${lines[1]} ${word}`;
            }
        });

        return lines.map((line) => this.truncateLabel(line, lineLength));
    }

    showUnavailable(canvas, feedback, message, error = null) {
        if (!this.connected) return;
        this.drawings.delete(canvas);
        canvas.hidden = true;
        feedback.textContent = message;
        feedback.classList.remove('d-none');
        feedback.classList.add('is-warning');
        if (error) console.error(message, error);
    }

    availableCanvases() {
        return [this.hasOrdersCanvasTarget ? this.ordersCanvasTarget : null, this.hasQuotaCanvasTarget ? this.quotaCanvasTarget : null, this.hasStockCanvasTarget ? this.stockCanvasTarget : null].filter(Boolean);
    }
}
