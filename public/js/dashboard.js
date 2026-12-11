/* Dashboard charts (Chart.js 4, local copy in public/vendor/chartjs). The data
 * comes from the page (#dashboard-data); each chart also has a table view. */
(function () {
    const source = document.getElementById('dashboard-data');
    if (!source || !window.Chart) return;

    const data = JSON.parse(source.textContent);
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    // Verdict palette, validated for colour-blind separation and 3:1 against white
    // (docs/design.md). Single-series charts use the brand blue.
    const verdictColor = {
        reduzir_de_oficio: '#047857',
        aguardar_pedido: '#D97706',
        sem_efeito: '#4F46E5',
        faltam_dados: '#E11D48',
    };
    const brand = '#2563EB';
    const ink = '#475569';
    const grid = '#E2E8F0';
    const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
    const compact = new Intl.NumberFormat('pt-BR', { notation: 'compact', maximumFractionDigits: 1 });

    Chart.defaults.font.family = '"Inter Variable", Inter, system-ui, sans-serif';
    Chart.defaults.font.size = 12;
    Chart.defaults.color = ink;
    Chart.defaults.animation = reduced ? false : Chart.defaults.animation;
    Chart.defaults.plugins.legend.display = false;
    Chart.defaults.plugins.tooltip.backgroundColor = '#0B1B3F';
    Chart.defaults.plugins.tooltip.padding = 10;
    Chart.defaults.plugins.tooltip.cornerRadius = 10;
    Chart.defaults.maintainAspectRatio = false;

    const el = (id) => document.getElementById(id);
    const axis = (extra) => Object.assign({ grid: { color: grid, drawTicks: false }, border: { display: false }, ticks: { padding: 6 } }, extra || {});

    if (el('chart-verdicts')) {
        new Chart(el('chart-verdicts'), {
            type: 'doughnut',
            data: {
                labels: data.verdicts.map((v) => v.label),
                datasets: [{
                    data: data.verdicts.map((v) => v.count),
                    backgroundColor: data.verdicts.map((v) => verdictColor[v.category]),
                    borderColor: '#FFFFFF',
                    borderWidth: 2,
                    hoverOffset: 6,
                }],
            },
            options: {
                cutout: '68%',
                plugins: { tooltip: { callbacks: { label: (c) => ` ${c.label}: ${c.raw} contrato(s)` } } },
            },
        });
    }

    if (el('chart-top')) {
        new Chart(el('chart-top'), {
            type: 'bar',
            data: {
                labels: data.top.map((r) => r.label),
                datasets: [{
                    data: data.top.map((r) => Math.abs(Number(r.amount))),
                    backgroundColor: data.top.map((r) => verdictColor[r.category]),
                    borderRadius: 4,
                    borderSkipped: 'start',
                    maxBarThickness: 18,
                }],
            },
            options: {
                indexAxis: 'y',
                scales: {
                    x: axis({ beginAtZero: true, ticks: { maxRotation: 0, autoSkipPadding: 12, callback: (v) => 'R$ ' + compact.format(v) } }),
                    y: axis({ grid: { display: false } }),
                },
                onClick: (event, items) => {
                    if (items.length) window.location.href = data.contractUrl + '/' + data.top[items[0].index].contract_id;
                },
                onHover: (event, items) => { event.native.target.style.cursor = items.length ? 'pointer' : 'default'; },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (c) => {
                                const row = data.top[c.dataIndex];
                                const sign = Number(row.amount) < 0 ? '−' : '+';
                                return ` ${sign}${money.format(Math.abs(Number(row.amount)))} (${row.category === 'reduzir_de_oficio' ? 'reduzir de ofício' : 'aguardar pedido'})`;
                            },
                        },
                    },
                },
            },
        });
    }

    if (el('chart-monthly')) {
        new Chart(el('chart-monthly'), {
            type: 'line',
            data: {
                labels: data.monthly.map((m) => m.label),
                datasets: [{
                    data: data.monthly.map((m) => m.count),
                    borderColor: brand,
                    backgroundColor: brand,
                    borderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBorderColor: '#FFFFFF',
                    pointBorderWidth: 2,
                    tension: 0.3,
                }],
            },
            options: {
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: axis({ grid: { display: false } }),
                    y: axis({ beginAtZero: true, ticks: { precision: 0 } }),
                },
                plugins: { tooltip: { callbacks: { label: (c) => ` ${c.raw} contrato(s) analisado(s)` } } },
            },
        });
    }

    if (el('chart-regimes')) {
        new Chart(el('chart-regimes'), {
            type: 'bar',
            data: {
                labels: data.regimes.map((r) => r.label),
                datasets: [{ data: data.regimes.map((r) => r.count), backgroundColor: brand, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 44 }],
            },
            options: {
                scales: {
                    x: axis({ grid: { display: false } }),
                    y: axis({ beginAtZero: true, ticks: { precision: 0 } }),
                },
                plugins: { tooltip: { callbacks: { label: (c) => ` ${c.raw} contrato(s)` } } },
            },
        });
    }
})();
