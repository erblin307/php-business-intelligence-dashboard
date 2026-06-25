(function () {
    const dashboardCharts = window.dashboardCharts || {};
    const dashboardCurrency = window.dashboardCurrency || 'USD';

    const palette = {
        primary: '#1e3a8a',
        accent: '#10b981',
        warning: '#f59e0b',
        danger: '#ef4444',
        text: '#0f172a',
        muted: '#64748b',
        grid: 'rgba(100, 116, 139, 0.18)',
    };

    const seriesColors = [
        palette.primary,
        palette.accent,
        palette.warning,
        palette.danger,
        '#2563eb',
        '#14b8a6',
        '#8b5cf6',
    ];
    const currencyFormatter = new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: dashboardCurrency,
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

    const hasData = (dataset) => {
        return Array.isArray(dataset?.labels)
            && Array.isArray(dataset?.values)
            && dataset.labels.length > 0
            && dataset.values.some((value) => Number(value) !== 0);
    };

    const showEmptyState = (canvas, message) => {
        const container = canvas.closest('.chart-container');

        if (!container) {
            return;
        }

        canvas.hidden = true;
        const empty = document.createElement('div');
        empty.className = 'chart-empty';
        empty.textContent = message;
        container.appendChild(empty);
    };

    const chartOptions = (currency = true) => ({
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                labels: {
                    color: palette.muted,
                    usePointStyle: true,
                    boxWidth: 8,
                },
            },
            tooltip: {
                callbacks: {
                    label(context) {
                        const value = Number(context.raw || 0);
                        return currency
                            ? `${context.dataset.label || context.label}: ${currencyFormatter.format(value)}`
                            : `${context.dataset.label || context.label}: ${value.toLocaleString()}`;
                    },
                },
            },
        },
        scales: {
            x: {
                ticks: { color: palette.muted },
                grid: { display: false },
            },
            y: {
                beginAtZero: true,
                ticks: { color: palette.muted },
                grid: { color: palette.grid },
            },
        },
    });

    const renderChart = (canvasId, type, dataset, label, options = {}) => {
        const canvas = document.getElementById(canvasId);

        if (!canvas) {
            return;
        }

        if (typeof Chart === 'undefined') {
            showEmptyState(canvas, 'Charts are unavailable. Please check that Chart.js is loaded.');
            return;
        }

        if (!hasData(dataset)) {
            showEmptyState(canvas, 'No chart data available for this period.');
            return;
        }

        const isCircular = type === 'doughnut' || type === 'pie';
        const baseOptions = isCircular
            ? {
                responsive: true,
                maintainAspectRatio: false,
                plugins: chartOptions(options.currency !== false).plugins,
            }
            : chartOptions(options.currency !== false);

        new Chart(canvas, {
            type,
            data: {
                labels: dataset.labels,
                datasets: [{
                    label,
                    data: dataset.values,
                    borderColor: options.borderColor || palette.primary,
                    backgroundColor: isCircular ? seriesColors : (options.backgroundColor || 'rgba(30, 58, 138, 0.12)'),
                    borderWidth: 2,
                    fill: options.fill ?? true,
                    tension: 0.35,
                    borderRadius: type === 'bar' ? 6 : 0,
                }],
            },
            options: baseOptions,
        });
    };

    renderChart('monthlyRevenueChart', 'line', dashboardCharts.monthlyRevenue, 'Revenue', {
        borderColor: palette.primary,
    });
    renderChart('monthlyProfitChart', 'line', dashboardCharts.monthlyProfit, 'Profit', {
        borderColor: palette.accent,
        backgroundColor: 'rgba(16, 185, 129, 0.12)',
    });
    renderChart('salesByCategoryChart', 'doughnut', dashboardCharts.salesByCategory, 'Sales by category');
    renderChart('topCustomersChart', 'bar', dashboardCharts.topCustomers, 'Revenue', {
        backgroundColor: 'rgba(16, 185, 129, 0.65)',
    });
    renderChart('invoiceStatusChart', 'doughnut', dashboardCharts.invoiceStatus, 'Invoices', {
        currency: false,
    });
    renderChart('expenseByCategoryChart', 'bar', dashboardCharts.expenseByCategory, 'Expenses', {
        backgroundColor: 'rgba(245, 158, 11, 0.68)',
    });
    renderChart('salesAgentPerformanceChart', 'bar', dashboardCharts.salesAgentPerformance, 'Revenue', {
        backgroundColor: 'rgba(30, 58, 138, 0.68)',
    });
}());
