import Chart from 'chart.js/auto';

const PALETTE = {
    ink: '#241A15',
    roast: '#1B130F',
    burgundy: '#6B1D23',
    burgundySoft: 'rgba(107, 29, 35, 0.14)',
    khaki: '#C9B294',
    khakiSoft: 'rgba(201, 178, 148, 0.28)',
    khakiLine: 'rgba(201, 178, 148, 0.72)',
    sand: '#EFE7D8',
    ivory: '#FFFDFA',
    muted: '#6E6259',
    grid: 'rgba(36, 26, 21, 0.08)',
    success: '#065F46',
    successSoft: 'rgba(6, 95, 70, 0.16)',
    warning: '#B45309',
    warningSoft: 'rgba(180, 83, 9, 0.18)',
    danger: '#9F1239',
    dangerSoft: 'rgba(159, 18, 57, 0.18)',
    series: ['#6B1D23', '#241A15', '#B08968', '#065F46', '#92400E', '#6E6259'],
};

const FONT_SANS = "'Plus Jakarta Sans', system-ui, -apple-system, sans-serif";
const FONT_MONO = "'JetBrains Mono', ui-monospace, SFMono-Regular, monospace";

Chart.defaults.font.family = FONT_SANS;
Chart.defaults.font.size = 12;
Chart.defaults.color = PALETTE.muted;

export function formatIdr(value) {
    return 'Rp ' + Math.round(Number(value || 0)).toLocaleString('id-ID');
}

export function formatCompactIdr(value) {
    const n = Number(value || 0);
    if (Math.abs(n) >= 1_000_000) {
        return 'Rp ' + (n / 1_000_000).toFixed(1).replace(/\.0$/, '') + ' jt';
    }
    if (Math.abs(n) >= 1_000) {
        return 'Rp ' + Math.round(n / 1_000) + ' rb';
    }
    return 'Rp ' + Math.round(n);
}

function getCanvas(canvasOrId) {
    if (typeof canvasOrId === 'string') {
        return document.getElementById(canvasOrId);
    }
    return canvasOrId;
}

function create(canvasOrId, config) {
    const canvas = getCanvas(canvasOrId);
    if (!canvas) return null;
    const existing = Chart.getChart(canvas);
    if (existing) existing.destroy();

    const defaultPlugins = {
        legend: {
            position: 'bottom',
            labels: {
                usePointStyle: true,
                pointStyle: 'circle',
                boxWidth: 8,
                padding: 16,
                color: PALETTE.ink,
                font: { family: FONT_SANS, size: 12, weight: '500' },
            },
        },
        tooltip: {
            backgroundColor: PALETTE.roast,
            titleColor: '#F6F1E7',
            bodyColor: '#F6F1E7',
            borderColor: 'rgba(201, 178, 148, 0.25)',
            borderWidth: 1,
            padding: 10,
            cornerRadius: 10,
            titleFont: { family: FONT_SANS, size: 12, weight: '600' },
            bodyFont: { family: FONT_MONO, size: 12 },
        },
    };

    const mergedConfig = {
        ...config,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            ...config.options,
            plugins: {
                ...defaultPlugins,
                ...(config.options?.plugins || {}),
                legend: {
                    ...defaultPlugins.legend,
                    ...(config.options?.plugins?.legend || {}),
                },
                tooltip: {
                    ...defaultPlugins.tooltip,
                    ...(config.options?.plugins?.tooltip || {}),
                },
            },
        },
    };

    return new Chart(canvas, mergedConfig);
}

/** Manager 1: 7-day revenue vs previous 7 days (line + soft area) */
function lineComparison(canvasOrId, payload) {
    if (!payload?.labels?.length) return null;
    return create(canvasOrId, {
        type: 'line',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    label: '7 Hari Terakhir',
                    data: payload.current,
                    borderColor: PALETTE.burgundy,
                    backgroundColor: PALETTE.burgundySoft,
                    borderWidth: 2.5,
                    tension: 0.32,
                    fill: true,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                },
                {
                    label: '7 Hari Sebelumnya',
                    data: payload.previous,
                    borderColor: PALETTE.khaki,
                    backgroundColor: 'transparent',
                    borderWidth: 2,
                    borderDash: [5, 4],
                    tension: 0.32,
                    fill: false,
                    pointRadius: 2,
                    pointHoverRadius: 4,
                },
            ],
        },
        options: {
            interaction: { mode: 'index', intersect: false },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: (ctx) => `${ctx.dataset.label}: ${formatIdr(ctx.parsed.y)}`,
                    },
                },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { color: PALETTE.muted, callback: (v) => formatCompactIdr(v) },
                    grid: { color: PALETTE.grid },
                },
                x: {
                    ticks: { color: PALETTE.muted },
                    grid: { display: false },
                },
            },
        },
    });
}

/** Manager 2: Peak hours today (vertical bar) */
function peakHoursBar(canvasOrId, payload) {
    if (!payload?.labels?.length) return null;
    const maxVal = Math.max(...payload.counts, 0);
    return create(canvasOrId, {
        type: 'bar',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    label: 'Transaksi',
                    data: payload.counts,
                    backgroundColor: payload.counts.map((v) =>
                        v > 0 && v === maxVal ? PALETTE.burgundy : PALETTE.khaki
                    ),
                    borderRadius: 6,
                    maxBarThickness: 28,
                },
            ],
        },
        options: {
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => {
                            const rev = payload.revenues?.[ctx.dataIndex] ?? 0;
                            return [
                                `Transaksi: ${ctx.parsed.y}`,
                                `Omset: ${formatIdr(rev)}`,
                            ];
                        },
                    },
                },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { precision: 0, color: PALETTE.muted },
                    grid: { color: PALETTE.grid },
                },
                x: {
                    ticks: { color: PALETTE.muted },
                    grid: { display: false },
                },
            },
        },
    });
}

/** Manager 3: Top 5 best-selling menu items (horizontal bar) */
function topMenusBar(canvasOrId, payload) {
    if (!payload?.labels?.length) return null;
    return create(canvasOrId, {
        type: 'bar',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    label: 'Porsi Terjual',
                    data: payload.quantities,
                    backgroundColor: payload.quantities.map((_, idx) =>
                        idx === 0 ? PALETTE.burgundy : PALETTE.ink
                    ),
                    borderRadius: 6,
                    barThickness: 18,
                },
            ],
        },
        options: {
            indexAxis: 'y',
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => {
                            const rev = payload.revenues?.[ctx.dataIndex] ?? 0;
                            return [
                                `Terjual: ${ctx.parsed.x} porsi`,
                                `Omset: ${formatIdr(rev)}`,
                            ];
                        },
                    },
                },
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: { precision: 0, color: PALETTE.muted },
                    grid: { color: PALETTE.grid },
                },
                y: {
                    ticks: { color: PALETTE.ink, font: { weight: '600', size: 12 } },
                    grid: { display: false },
                },
            },
        },
    });
}

/** Manager 4: Critical ingredients stock vs ROP (bullet-style horizontal bar) */
function bulletRop(canvasOrId, payload) {
    if (!payload?.labels?.length) return null;
    const stockPct = payload.stockPct || [];
    return create(canvasOrId, {
        type: 'bar',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    label: 'Batas Pesan Ulang (100%)',
                    data: payload.labels.map(() => 100),
                    backgroundColor: 'rgba(201, 178, 148, 0.32)',
                    borderColor: 'rgba(36, 26, 21, 0.25)',
                    borderWidth: 1,
                    borderRadius: 6,
                    barThickness: 22,
                    grouped: false,
                    order: 2,
                },
                {
                    label: 'Stok Saat Ini (% dari Batas)',
                    data: stockPct,
                    backgroundColor: stockPct.map((pct) =>
                        pct <= 75 ? PALETTE.danger : pct <= 100 ? PALETTE.warning : PALETTE.success
                    ),
                    borderRadius: 4,
                    barThickness: 11,
                    grouped: false,
                    order: 1,
                },
            ],
        },
        options: {
            indexAxis: 'y',
            plugins: {
                tooltip: {
                    callbacks: {
                        label: (ctx) => {
                            if (ctx.datasetIndex === 0) {
                                const rop = payload.rops?.[ctx.dataIndex] ?? 0;
                                const unit = payload.units?.[ctx.dataIndex] ?? '';
                                return `Batas pesan ulang: ${Number(rop).toLocaleString('id-ID')} ${unit}`;
                            }
                            const stock = payload.stocks?.[ctx.dataIndex] ?? 0;
                            const unit = payload.units?.[ctx.dataIndex] ?? '';
                            return `Stok saat ini: ${Number(stock).toLocaleString('id-ID')} ${unit} (${ctx.parsed.x}%)`;
                        },
                    },
                },
            },
            scales: {
                x: {
                    beginAtZero: true,
                    suggestedMax: 130,
                    ticks: { color: PALETTE.muted, callback: (v) => v + '%' },
                    grid: { color: PALETTE.grid },
                },
                y: {
                    ticks: { color: PALETTE.ink, font: { weight: '600', size: 12 } },
                    grid: { display: false },
                },
            },
        },
    });
}

/** Doughnut chart (room occupancy or menu revenue share) */
function doughnut(canvasOrId, payload, options = {}) {
    if (!payload?.labels?.length) return null;
    const isCurrency = Boolean(options.isCurrency);
    const unit = options.unit || '';
    const colors = payload.colors || PALETTE.series;
    return create(canvasOrId, {
        type: 'doughnut',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    data: payload.values,
                    backgroundColor: colors,
                    borderColor: PALETTE.ivory,
                    borderWidth: 2,
                    hoverOffset: 4,
                },
            ],
        },
        options: {
            cutout: '64%',
            plugins: {
                tooltip: {
                    callbacks: {
                        label: (ctx) => {
                            const total = ctx.dataset.data.reduce((a, b) => a + Number(b || 0), 0);
                            const val = Number(ctx.parsed || 0);
                            const pct = total > 0 ? Math.round((val / total) * 100) : 0;
                            const formatted = isCurrency
                                ? formatIdr(val)
                                : `${val.toLocaleString('id-ID')}${unit ? ' ' + unit : ''}`;
                            return `${ctx.label}: ${formatted} (${pct}%)`;
                        },
                    },
                },
            },
        },
    });
}

/** Owner 1: 30-day revenue forecast fan chart (plain language) */
function quantileFan(canvasOrId, payload) {
    if (!payload?.labels?.length) return null;
    return create(canvasOrId, {
        type: 'line',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    label: 'Omset Aktual',
                    data: payload.historical,
                    borderColor: PALETTE.ink,
                    backgroundColor: PALETTE.ink,
                    borderWidth: 2.5,
                    tension: 0.3,
                    pointRadius: 2.5,
                    spanGaps: false,
                },
                {
                    label: 'Rentang Atas',
                    data: payload.q90,
                    borderColor: 'rgba(201, 178, 148, 0.55)',
                    backgroundColor: PALETTE.khakiSoft,
                    borderWidth: 1,
                    borderDash: [4, 4],
                    pointRadius: 0,
                    tension: 0.3,
                    fill: '+2',
                    spanGaps: false,
                },
                {
                    label: 'Perkiraan Utama',
                    data: payload.q50,
                    borderColor: PALETTE.burgundy,
                    backgroundColor: PALETTE.burgundy,
                    borderWidth: 2.5,
                    borderDash: [6, 4],
                    tension: 0.3,
                    pointRadius: 2,
                    fill: false,
                    spanGaps: false,
                },
                {
                    label: 'Rentang Bawah',
                    data: payload.q10,
                    borderColor: 'rgba(201, 178, 148, 0.55)',
                    backgroundColor: 'transparent',
                    borderWidth: 1,
                    borderDash: [4, 4],
                    pointRadius: 0,
                    tension: 0.3,
                    fill: false,
                    spanGaps: false,
                },
            ],
        },
        options: {
            interaction: { mode: 'index', intersect: false },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: (ctx) =>
                            ctx.parsed.y === null
                                ? null
                                : `${ctx.dataset.label}: ${formatIdr(ctx.parsed.y)}`,
                    },
                },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { color: PALETTE.muted, callback: (v) => formatCompactIdr(v) },
                    grid: { color: PALETTE.grid },
                },
                x: {
                    ticks: { color: PALETTE.muted, maxRotation: 0, autoSkipPadding: 14 },
                    grid: { display: false },
                },
            },
        },
    });
}

/** Owner 2: Weekly revenue (bar) vs gross margin % (line) combo */
function revenueMarginCombo(canvasOrId, payload) {
    if (!payload?.labels?.length) return null;
    return create(canvasOrId, {
        type: 'bar',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    type: 'bar',
                    label: 'Omset Mingguan',
                    data: payload.revenues,
                    backgroundColor: PALETTE.khaki,
                    hoverBackgroundColor: PALETTE.ink,
                    borderRadius: 6,
                    maxBarThickness: 32,
                    yAxisID: 'y',
                    order: 2,
                },
                {
                    type: 'line',
                    label: 'Margin Kotor (%)',
                    data: payload.margins,
                    borderColor: PALETTE.burgundy,
                    backgroundColor: PALETTE.burgundy,
                    borderWidth: 2.5,
                    tension: 0.3,
                    pointRadius: 3.5,
                    yAxisID: 'y1',
                    order: 1,
                },
            ],
        },
        options: {
            interaction: { mode: 'index', intersect: false },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: (ctx) =>
                            ctx.dataset.yAxisID === 'y1'
                                ? `${ctx.dataset.label}: ${ctx.parsed.y}%`
                                : `${ctx.dataset.label}: ${formatIdr(ctx.parsed.y)}`,
                    },
                },
            },
            scales: {
                y: {
                    beginAtZero: true,
                    position: 'left',
                    ticks: { color: PALETTE.muted, callback: (v) => formatCompactIdr(v) },
                    grid: { color: PALETTE.grid },
                },
                y1: {
                    beginAtZero: true,
                    suggestedMax: 100,
                    position: 'right',
                    ticks: { color: PALETTE.burgundy, callback: (v) => v + '%' },
                    grid: { drawOnChartArea: false },
                },
                x: {
                    ticks: { color: PALETTE.muted },
                    grid: { display: false },
                },
            },
        },
    });
}

/** Owner 3: Menu engineering matrix (popularity x margin % bubble chart) */
function menuEngineeringBubble(canvasOrId, payload) {
    if (!payload?.points?.length) return null;
    const avgQty = Number(payload.avgQty || 0);
    const avgMargin = Number(payload.avgMargin || 0);

    const groups = {
        star: { label: 'Unggulan (Laris & Margin Tinggi)', color: PALETTE.success, data: [] },
        puzzle: { label: 'Potensial (Margin Tinggi)', color: PALETTE.burgundy, data: [] },
        plowhorse: { label: 'Ramai (Margin Tipis)', color: PALETTE.warning, data: [] },
        dog: { label: 'Perlu Evaluasi', color: PALETTE.muted, data: [] },
    };

    for (const pt of payload.points) {
        const highQty = pt.x >= avgQty;
        const highMargin = pt.y >= avgMargin;
        const key =
            highQty && highMargin
                ? 'star'
                : !highQty && highMargin
                  ? 'puzzle'
                  : highQty && !highMargin
                    ? 'plowhorse'
                    : 'dog';
        groups[key].data.push(pt);
    }

    return create(canvasOrId, {
        type: 'bubble',
        data: {
            datasets: Object.values(groups)
                .filter((g) => g.data.length > 0)
                .map((g) => ({
                    label: g.label,
                    data: g.data,
                    backgroundColor: g.color + 'B8',
                    borderColor: g.color,
                    borderWidth: 1.5,
                })),
        },
        options: {
            plugins: {
                tooltip: {
                    callbacks: {
                        label: (ctx) => {
                            const raw = ctx.raw;
                            return [
                                raw.name,
                                `Terjual: ${raw.x} porsi`,
                                `Margin: ${raw.y}%`,
                                `Omset: ${formatIdr(raw.revenue)}`,
                            ];
                        },
                    },
                },
            },
            scales: {
                x: {
                    beginAtZero: true,
                    title: { display: true, text: 'Jumlah Terjual (30 Hari)', color: PALETTE.muted },
                    ticks: { precision: 0, color: PALETTE.muted },
                    grid: { color: PALETTE.grid },
                },
                y: {
                    beginAtZero: true,
                    suggestedMax: 90,
                    title: { display: true, text: 'Margin Kotor (%)', color: PALETTE.muted },
                    ticks: { color: PALETTE.muted, callback: (v) => v + '%' },
                    grid: { color: PALETTE.grid },
                },
            },
        },
    });
}

/** Owner 4: Supplier PO pipeline (horizontal stacked bar) */
function stackedPoPipeline(canvasOrId, payload) {
    if (!payload?.stages?.length) return null;
    const colorMap = {
        draft: PALETTE.khaki,
        sent_by_ai: PALETTE.warning,
        confirmed_by_supplier: PALETTE.success,
        delivered: PALETTE.ink,
        issue: PALETTE.danger,
    };
    return create(canvasOrId, {
        type: 'bar',
        data: {
            labels: ['Status PO'],
            datasets: payload.stages.map((s) => ({
                label: `${s.label} (${s.count})`,
                data: [s.count],
                backgroundColor: colorMap[s.key] || PALETTE.muted,
                borderRadius: 6,
                barThickness: 30,
            })),
        },
        options: {
            indexAxis: 'y',
            plugins: {
                tooltip: {
                    callbacks: {
                        label: (ctx) => `${ctx.dataset.label}`,
                    },
                },
            },
            scales: {
                x: {
                    stacked: true,
                    beginAtZero: true,
                    ticks: { precision: 0, color: PALETTE.muted },
                    grid: { color: PALETTE.grid },
                },
                y: {
                    stacked: true,
                    display: false,
                },
            },
        },
    });
}

export const briseChart = {
    palette: PALETTE,
    formatIdr,
    formatCompactIdr,
    create,
    lineComparison,
    peakHoursBar,
    topMenusBar,
    bulletRop,
    doughnut,
    quantileFan,
    revenueMarginCombo,
    menuEngineeringBubble,
    stackedPoPipeline,
};
