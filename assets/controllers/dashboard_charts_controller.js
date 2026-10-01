import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = [
        'ordersCanvas',
        'ordersFeedback',
        'quotaCanvas',
        'quotaFeedback',
        'salesCanvas',
        'salesFeedback',
    ];

    static values = {
        ordersUrl: String,
        usersUrl: String,
        salesUrl: String,
    };

    connect() {
        this.connected = true;
        this.loadCharts();

        if (this.hasOrdersCanvasTarget) {
            this.refreshTimer = window.setInterval(() => this.loadOrdersChart(), 30000);
        }
    }

    disconnect() {
        this.connected = false;
        window.clearInterval(this.refreshTimer);

        this.availableCanvases().forEach((canvas) => window.Chart?.getChart(canvas)?.destroy());
    }

    async loadCharts() {
        if (!window.Chart) {
            this.showAllUnavailable();
            return;
        }

        await Promise.all([
            this.hasOrdersCanvasTarget ? this.loadOrdersChart() : Promise.resolve(),
            this.hasQuotaCanvasTarget ? this.loadQuotaChart() : Promise.resolve(),
            this.hasSalesCanvasTarget ? this.loadSalesChart() : Promise.resolve(),
        ]);
    }

    async loadOrdersChart() {
        try {
            const orders = await this.fetchJson(this.ordersUrlValue);

            if (!this.connected || !Array.isArray(orders)) {
                return;
            }

            const values = {
                'Validées': orders.filter((order) => order.status === 'validee').length,
                'En attente': orders.filter((order) => order.status === 'en_attente').length,
                'En cours': orders.filter((order) => order.status === 'en_cours').length,
            };

            const pendingCount = document.getElementById('totalEnAttente');
            if (pendingCount) {
                pendingCount.textContent = String(values['En attente']);
            }

            this.renderBarChart(this.ordersCanvasTarget, this.ordersFeedbackTarget, {
                labels: Object.keys(values),
                data: Object.values(values),
                colors: ['#72c59a', '#d99479', '#84a8ec'],
                datasetLabel: 'Statistiques des commandes par statut',
                xAxisTitle: 'Statuts des commandes',
                yAxisTitle: 'Nombre de commandes',
            });
        } catch (error) {
            this.showUnavailable(
                this.ordersCanvasTarget,
                this.ordersFeedbackTarget,
                'Les données de commandes sont temporairement indisponibles.',
                error,
            );
        }
    }

    async loadQuotaChart() {
        try {
            const users = await this.fetchJson(this.usersUrlValue);

            if (!this.connected || !Array.isArray(users)) {
                return;
            }

            const quotaOrder = ['Starter', 'Advanced', 'Premium', 'Suprême'];
            const clients = users.filter((user) => user.type === 'Revendeur');
            const quotaCounts = clients.reduce((counts, user) => {
                const quotaName = user?.quotas?.nom;

                if (quotaName) {
                    counts[quotaName] = (counts[quotaName] || 0) + 1;
                }

                return counts;
            }, {});

            this.renderBarChart(this.quotaCanvasTarget, this.quotaFeedbackTarget, {
                labels: quotaOrder,
                data: quotaOrder.map((quota) => quotaCounts[quota] || 0),
                colors: ['#ca68e5', '#d98a78', '#84a8ec', '#72c7e7'],
                datasetLabel: 'Statistiques des quotas attribués',
                xAxisTitle: 'Types de quotas',
                yAxisTitle: 'Nombre de quotas',
            });
        } catch (error) {
            this.showUnavailable(
                this.quotaCanvasTarget,
                this.quotaFeedbackTarget,
                'Les statistiques de quotas sont temporairement indisponibles.',
                error,
            );
        }
    }

    async loadSalesChart() {
        try {
            const statistics = await this.fetchJson(this.salesUrlValue);

            if (!this.connected) {
                return;
            }

            const labels = Array.isArray(statistics?.labels) ? statistics.labels : [];
            const data = Array.isArray(statistics?.data) ? statistics.data : [];

            if (labels.length === 0) {
                this.showUnavailable(
                    this.salesCanvasTarget,
                    this.salesFeedbackTarget,
                    'Aucune vente validée pour le moment.',
                );
                return;
            }

            const palette = ['#ca68e5', '#d98a78', '#84a8ec', '#72c7e7', '#9ecb75', '#e5a861'];
            this.renderBarChart(this.salesCanvasTarget, this.salesFeedbackTarget, {
                labels,
                data,
                colors: labels.map((_, index) => palette[index % palette.length]),
                datasetLabel: 'Statistiques des cartes SIM vendues',
                xAxisTitle: 'Types de cartes SIM',
                yAxisTitle: 'Nombre de cartes SIM',
            });
        } catch (error) {
            this.showUnavailable(
                this.salesCanvasTarget,
                this.salesFeedbackTarget,
                'Les statistiques de vente sont temporairement indisponibles.',
                error,
            );
        }
    }

    async fetchJson(url) {
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error(`La requête ${url} a échoué (${response.status}).`);
        }

        return response.json();
    }

    renderBarChart(canvas, feedback, {
        labels,
        data,
        colors,
        datasetLabel,
        xAxisTitle,
        yAxisTitle,
    }) {
        window.Chart.getChart(canvas)?.destroy();
        canvas.hidden = false;
        feedback.textContent = '';
        feedback.classList.add('d-none');

        new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: datasetLabel,
                    data,
                    backgroundColor: colors,
                    borderWidth: 0,
                    borderRadius: 0,
                    categoryPercentage: 0.76,
                    barPercentage: 0.82,
                    maxBarThickness: 72,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 350 },
                layout: {
                    padding: { top: 2, right: 6, bottom: 0, left: 0 },
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        align: 'center',
                        labels: {
                            boxWidth: 40,
                            boxHeight: 10,
                            color: '#6d6d73',
                            padding: 12,
                            font: { size: 12, weight: '400' },
                        },
                    },
                    tooltip: {
                        backgroundColor: '#242427',
                        titleColor: '#ffffff',
                        bodyColor: '#ffffff',
                        padding: 10,
                        displayColors: true,
                    },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grace: '8%',
                        ticks: {
                            precision: 0,
                            color: '#6d6d73',
                            padding: 7,
                            font: { size: 11 },
                        },
                        grid: { color: 'rgba(96, 96, 103, 0.16)' },
                        border: { color: '#d8d8dc' },
                        title: {
                            display: true,
                            text: yAxisTitle,
                            color: '#6d6d73',
                            font: { size: 12, weight: '400' },
                        },
                    },
                    x: {
                        ticks: {
                            color: '#6d6d73',
                            maxRotation: 0,
                            minRotation: 0,
                            font: { size: 11 },
                        },
                        grid: { color: 'rgba(96, 96, 103, 0.12)' },
                        border: { color: '#d8d8dc' },
                        title: {
                            display: true,
                            text: xAxisTitle,
                            color: '#6d6d73',
                            font: { size: 12, weight: '400' },
                            padding: { top: 8 },
                        },
                    },
                },
            },
        });
    }

    showAllUnavailable() {
        if (this.hasOrdersCanvasTarget) {
            this.showUnavailable(
                this.ordersCanvasTarget,
                this.ordersFeedbackTarget,
                'Les données de commandes sont temporairement indisponibles.',
            );
        }

        if (this.hasQuotaCanvasTarget) {
            this.showUnavailable(
                this.quotaCanvasTarget,
                this.quotaFeedbackTarget,
                'Les statistiques de quotas sont temporairement indisponibles.',
            );
        }

        if (this.hasSalesCanvasTarget) {
            this.showUnavailable(
                this.salesCanvasTarget,
                this.salesFeedbackTarget,
                'Les statistiques de vente sont temporairement indisponibles.',
            );
        }
    }

    showUnavailable(canvas, feedback, message, error = null) {
        if (!this.connected) {
            return;
        }

        window.Chart?.getChart(canvas)?.destroy();
        canvas.hidden = true;
        feedback.textContent = message;
        feedback.classList.remove('d-none');

        if (error) {
            console.error(message, error);
        }
    }

    availableCanvases() {
        return [
            this.hasOrdersCanvasTarget ? this.ordersCanvasTarget : null,
            this.hasQuotaCanvasTarget ? this.quotaCanvasTarget : null,
            this.hasSalesCanvasTarget ? this.salesCanvasTarget : null,
        ].filter(Boolean);
    }
}
