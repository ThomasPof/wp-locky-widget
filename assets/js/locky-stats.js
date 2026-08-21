(function () {
    if (typeof Chart === 'undefined' || typeof lockyStatsData === 'undefined') return;

    var PALETTE = [
        '#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6',
        '#ec4899', '#14b8a6', '#f97316', '#6366f1', '#84cc16'
    ];

    function buildChart(canvasId, chartData) {
        var ctx = document.getElementById(canvasId);
        if (!ctx || !chartData || !chartData.labels || !chartData.labels.length) return;

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: chartData.labels,
                datasets: chartData.datasets.map(function (ds, i) {
                    return {
                        label: ds.label,
                        data: ds.data,
                        backgroundColor: PALETTE[i % PALETTE.length] + 'cc',
                        borderColor: PALETTE[i % PALETTE.length],
                        borderWidth: 1,
                        borderRadius: 3,
                    };
                })
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: chartData.datasets.length > 1,
                        position: 'top'
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                return ' ' + ctx.dataset.label + ' : ' + ctx.parsed.y + ' jour' + (ctx.parsed.y > 1 ? 's' : '');
                            }
                        }
                    }
                },
                scales: {
                    x: { stacked: false },
                    y: {
                        beginAtZero: true,
                        title: { display: true, text: 'Jours' },
                        ticks: { stepSize: 1 }
                    }
                }
            }
        });
    }

    buildChart('chartLocks',   lockyStatsData.locks);
    buildChart('chartPersons', lockyStatsData.persons);
})();
