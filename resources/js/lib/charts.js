/**
 * Chart.js registration for CRM charts (funnel/bar, donut, bar).
 * Obsidian & Butter palette — butter / navy / espresso; emerald for positive only.
 */

import {
    Chart,
    ArcElement,
    BarElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
    DoughnutController,
    BarController,
    Title,
} from 'chart.js';

Chart.register(
    ArcElement,
    BarElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
    DoughnutController,
    BarController,
    Title,
);

function token(name) {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
}

export function crmChartColors() {
    return {
        primary: token('--accent'),
        secondary: token('--text-secondary'),
        success: token('--success'),
        warning: token('--warning'),
        error: token('--danger'),
        info: token('--info'),
        violet: token('--info'),
        violetBright: token('--text-secondary'),
        muted: token('--text-muted'),
        text: token('--text'),
        series: [1, 2, 3, 4, 5, 6, 7].map((index) => token(`--chart-${index}`)),
    };
}

function defaultOptions() {
    const colors = crmChartColors();

    return {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                labels: {
                    color: colors.text,
                    font: { family: 'Inter, ui-sans-serif, system-ui, sans-serif', size: 12 },
                },
            },
            title: {
                color: colors.text,
                font: { family: 'Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif', size: 14, weight: '600' },
            },
        },
        scales: {
            x: {
                ticks: { color: colors.muted },
                grid: { color: token('--border') },
            },
            y: {
                ticks: { color: colors.muted },
                grid: { color: token('--border') },
            },
        },
    };
}

/**
 * @param {HTMLCanvasElement|string} canvasOrSelector
 * @param {import('chart.js').ChartConfiguration} config
 * @returns {Chart}
 */
export function createCrmChart(canvasOrSelector, config) {
    const canvas =
        typeof canvasOrSelector === 'string'
            ? document.querySelector(canvasOrSelector)
            : canvasOrSelector;

    if (! (canvas instanceof HTMLCanvasElement)) {
        throw new Error('createCrmChart: canvas element not found');
    }

    const defaults = defaultOptions();

    return new Chart(canvas, {
        ...config,
        options: {
            ...defaults,
            ...(config.options || {}),
            plugins: {
                ...defaults.plugins,
                ...(config.options?.plugins || {}),
                legend: {
                    ...defaults.plugins.legend,
                    ...(config.options?.plugins?.legend || {}),
                    labels: {
                        ...defaults.plugins.legend.labels,
                        ...(config.options?.plugins?.legend?.labels || {}),
                    },
                },
            },
            scales: {
                ...defaults.scales,
                ...(config.options?.scales || {}),
                x: {
                    ...defaults.scales.x,
                    ...(config.options?.scales?.x || {}),
                    grid: {
                        ...defaults.scales.x.grid,
                        ...(config.options?.scales?.x?.grid || {}),
                    },
                    ticks: {
                        ...defaults.scales.x.ticks,
                        ...(config.options?.scales?.x?.ticks || {}),
                    },
                },
                y: {
                    ...defaults.scales.y,
                    ...(config.options?.scales?.y || {}),
                    grid: {
                        ...defaults.scales.y.grid,
                        ...(config.options?.scales?.y?.grid || {}),
                    },
                    ticks: {
                        ...defaults.scales.y.ticks,
                        ...(config.options?.scales?.y?.ticks || {}),
                    },
                },
            },
        },
    });
}

/**
 * @param {HTMLCanvasElement} canvas
 * @param {{ labels: string[], values: number[], label?: string }} config
 */
export function createDonutChart(canvas, config) {
    return createCrmChart(canvas, {
        type: 'doughnut',
        data: {
            labels: config.labels || [],
            datasets: [
                {
                    label: config.label || 'Series',
                    data: config.values || [],
                    backgroundColor: crmChartColors().series,
                    borderWidth: 0,
                },
            ],
        },
        options: {
            plugins: {
                legend: { position: 'bottom' },
            },
            scales: {},
        },
    });
}

/**
 * @param {HTMLCanvasElement} canvas
 * @param {{ labels: string[], values: number[], label?: string }} config
 */
export function createFunnelChart(canvas, config) {
    return createCrmChart(canvas, {
        type: 'bar',
        data: {
            labels: config.labels || [],
            datasets: [
                {
                    label: config.label || 'Pipeline',
                    data: config.values || [],
                    backgroundColor: crmChartColors().series,
                    borderWidth: 0,
                },
            ],
        },
        options: {
            indexAxis: 'y',
            plugins: {
                legend: { display: false },
            },
        },
    });
}

window.crm = window.crm || {};
window.crm.charts = {
    create: createCrmChart,
    donut: createDonutChart,
    funnel: createFunnelChart,
    colors: crmChartColors,
};
