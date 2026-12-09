/* Pocketbook - Chart.js helpers (loaded only on pages that draw charts) */
(function () {
    var NAVY = '#0B1F3A', GREEN = '#3FCB8E', GRID = '#E8EDF4', MUTED = '#66758C';

    Chart.defaults.font.family = "'Manrope', system-ui, sans-serif";
    Chart.defaults.font.weight = 600;
    Chart.defaults.color = MUTED;

    function money(v) {
        return (window.PB_CURRENCY || '') + Number(v).toLocaleString(undefined, {
            minimumFractionDigits: 2, maximumFractionDigits: 2
        });
    }
    function shortMoney(v) {
        var n = Number(v);
        if (Math.abs(n) >= 1000) return (window.PB_CURRENCY || '') + (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1) + 'k';
        return (window.PB_CURRENCY || '') + n;
    }

    var tooltip = {
        backgroundColor: NAVY, padding: 10, cornerRadius: 8, titleFont: { weight: 700 },
        callbacks: { label: function (ctx) { return ' ' + ctx.dataset.label + ': ' + money(ctx.parsed.y !== undefined ? ctx.parsed.y : ctx.parsed); } }
    };
    var yAxis = {
        beginAtZero: true, grid: { color: GRID }, border: { display: false },
        ticks: { callback: function (v) { return shortMoney(v); } }
    };
    var xAxis = { grid: { display: false }, border: { display: false } };

    /** Grouped bars: income (green) vs expenses (navy). */
    window.renderIncomeExpenseChart = function (canvasId, labels, income, expense) {
        return new Chart(document.getElementById(canvasId), {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    { label: 'Income', data: income, backgroundColor: GREEN, borderRadius: 6, maxBarThickness: 28 },
                    { label: 'Expenses', data: expense, backgroundColor: NAVY, borderRadius: 6, maxBarThickness: 28 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 8 } }, tooltip: tooltip },
                scales: { x: xAxis, y: yAxis }
            }
        });
    };

    /** Doughnut for category breakdowns. */
    window.renderDoughnut = function (canvasId, labels, values, colors) {
        return new Chart(document.getElementById(canvasId), {
            type: 'doughnut',
            data: { labels: labels, datasets: [{ data: values, backgroundColor: colors, borderWidth: 3, borderColor: '#fff', hoverOffset: 6 }] },
            options: {
                responsive: true, maintainAspectRatio: false, cutout: '66%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: NAVY, padding: 10, cornerRadius: 8,
                        callbacks: { label: function (ctx) { return ' ' + ctx.label + ': ' + money(ctx.parsed); } }
                    }
                }
            }
        });
    };

    /** Single-series bar chart (weekly spending). */
    window.renderSimpleBar = function (canvasId, labels, values, label, color) {
        return new Chart(document.getElementById(canvasId), {
            type: 'bar',
            data: { labels: labels, datasets: [{ label: label, data: values, backgroundColor: color || NAVY, borderRadius: 6, maxBarThickness: 36 }] },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: tooltip },
                scales: { x: xAxis, y: yAxis }
            }
        });
    };
})();
