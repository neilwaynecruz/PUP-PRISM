<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import type { Chart as ChartInstance } from 'chart.js';
import {
    AlertOctagon,
    AlertTriangle,
    Calendar,
    Download,
    FileText,
    PackageCheck,
    ShoppingCart,
    Truck,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import RecentlyDeletedPanel from '@/components/dashboard/RecentlyDeletedPanel.vue';
import RecommendedActionsPanel from '@/components/dashboard/RecommendedActionsPanel.vue';
import SystemAlertsPanel from '@/components/dashboard/SystemAlertsPanel.vue';
import Heading from '@/components/Heading.vue';
import ForecastWidget from '@/components/inventory/ForecastWidget.vue';
import { Button } from '@/components/ui/button';
import { statusLabel } from '@/lib/statusLabels';
import { dashboard } from '@/routes';

type Alert = { id: number; type: string; message: string; detected_at: string };
type TrendData = { labels: string[]; data: number[] };
type SummaryData = Record<string, number>;
type ForecastSummary = {
    forecast_date: string | null;
    last_generated_at: string | null;
    urgent_count: number;
    at_risk_count: number;
    average_confidence: number | null;
    items: {
        product_id: number;
        product_name: string;
        sku: string;
        current_on_hand_qty: number;
        reorder_point_qty: number;
        predicted_daily_consumption: number;
        predicted_days_until_stockout: number | null;
        predicted_stockout_date: string | null;
        recommended_reorder_qty: number;
        confidence_score: number | null;
    }[];
};
type RecentlyDeleted = {
    id: number;
    type: string;
    name: string;
    deleted_at: string;
    deleted_by: string;
    restore_url: string;
};
type SupplierPerformanceRow = {
    id: number;
    name: string;
    total_pos: number;
    open_pos: number;
    avg_lead_time_days: number | null;
};

type KpiSummary = {
    issued_today_count?: number;
    near_expiry_batch_count?: number;
    low_stock_count?: number;
    pending_requisitions_count?: number;
    pending_bookings_count?: number;
    active_alerts_count?: number;
    open_purchase_orders_count?: number;
    my_open_requisitions?: number;
    my_upcoming_bookings?: number;
    pending_handovers?: number;
    assigned_assets?: number;
};

type NearExpiryLot = {
    id: number;
    product_name: string;
    sku: string;
    qty_remaining: number;
    expires_at: string;
};

type CustodianSummary = {
    my_open_requisitions: number;
    my_upcoming_bookings: number;
    assigned_assets: number;
    pending_handovers: number;
};

const props = defineProps<{
    dashboardVariant: 'admin' | 'supply_head' | 'custodian';
    canViewForecasting: boolean;
    dateRange: { from: string | null; to: string | null };
    alerts: Alert[];
    forecastSummary: ForecastSummary;
    lowStock: {
        id: number;
        sku: string;
        name: string;
        category: string | null;
        on_hand_qty: number | null;
        reorder_threshold: number;
    }[];
    unserviceableAssets: {
        id: number;
        tag_code: string;
        status: string;
        name: string | null;
    }[];
    assetStatusCounts: { labels: string[]; data: number[] };
    receivingTrends: TrendData;
    issuingTrends: TrendData;
    requisitionSummary: SummaryData;
    bookingSummary: SummaryData;
    purchaseOrderSummary: SummaryData;
    supplierPerformance: SupplierPerformanceRow[];
    assetConditionSummary: SummaryData;
    recentlyDeleted: RecentlyDeleted[];
    kpiSummary: KpiSummary;
    nearExpiryLots: NearExpiryLot[];
    custodianSummary: CustodianSummary | null;
    exportUrls: {
        assetConditionsCsv: string;
        assetConditionsPdf: string;
    } | null;
}>();

defineOptions({
    name: 'DashboardPage',
    inheritAttrs: false,
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const isAdmin = computed(() => props.dashboardVariant === 'admin');
const isSupplyHead = computed(() => props.dashboardVariant === 'supply_head');
const isCustodian = computed(() => props.dashboardVariant === 'custodian');
const canViewProcurement = computed(() => isAdmin.value || isSupplyHead.value);
const canUseDateRange = computed(() => isAdmin.value || isSupplyHead.value);
const dashboardDescription = computed(() => {
    if (isAdmin.value) {
        return 'See stock activity, pending approvals, and items that need your attention.';
    }

    if (isSupplyHead.value) {
        return 'Track stock levels, pending requests, and purchase orders.';
    }

    return 'Check your requests, upcoming bookings, assigned assets, and handovers.';
});

const custodianPeriodLabel = computed(() =>
    props.dateRange.from || props.dateRange.to
        ? 'Grouped by status for the selected dates'
        : 'Grouped by status for this month',
);

const pendingRequisitionsCount = computed(
    () =>
        props.kpiSummary.pending_requisitions_count ??
        (() => {
            const summary = props.requisitionSummary ?? {};
            const key = Object.keys(summary).find(
                (k) => k.toLowerCase() === 'submitted',
            );

            return key ? Number(summary[key]) : 0;
        })(),
);

const pendingBookingsCount = computed(
    () =>
        props.kpiSummary.pending_bookings_count ??
        (() => {
            const summary = props.bookingSummary ?? {};
            const key = Object.keys(summary).find(
                (k) => k.toLowerCase() === 'requested',
            );

            return key ? Number(summary[key]) : 0;
        })(),
);

const openPurchaseOrdersCount = computed(() => {
    const summary = props.purchaseOrderSummary ?? {};

    return ['draft', 'sent', 'partial'].reduce(
        (total, key) => total + Number(summary[key] ?? 0),
        0,
    );
});

const fromDate = ref(props.dateRange.from ?? '');
const toDate = ref(props.dateRange.to ?? '');
const dateRangeError = computed(() => {
    if (!fromDate.value || !toDate.value || fromDate.value <= toDate.value) {
        return null;
    }

    return 'The end date must be on or after the start date.';
});

function applyDateRange(): void {
    if (dateRangeError.value) {
        return;
    }

    router.get(
        dashboard(),
        {
            from: fromDate.value || null,
            to: toDate.value || null,
        },
        { preserveScroll: true },
    );
}

function setPreset(preset: 'today' | 'week' | 'month'): void {
    const today = new Date();
    const yyyy = today.getFullYear();
    const mm = String(today.getMonth() + 1).padStart(2, '0');
    const dd = String(today.getDate()).padStart(2, '0');

    if (preset === 'today') {
        fromDate.value = `${yyyy}-${mm}-${dd}`;
        toDate.value = `${yyyy}-${mm}-${dd}`;
    } else if (preset === 'week') {
        const start = new Date(today);
        start.setDate(today.getDate() - today.getDay());
        fromDate.value = formatDate(start);
        toDate.value = `${yyyy}-${mm}-${dd}`;
    } else if (preset === 'month') {
        fromDate.value = `${yyyy}-${mm}-01`;
        toDate.value = `${yyyy}-${mm}-${dd}`;
    }

    applyDateRange();
}

function formatDate(d: Date): string {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function formatDayCount(value: number | null): string {
    if (value === null) {
        return '—';
    }

    return `${value} ${value === 1 ? 'day' : 'days'}`;
}

function chartAriaLabel(trend: TrendData, metric: string): string {
    if (trend.labels.length === 0 || trend.data.every((value) => value === 0)) {
        return `${metric}: no activity in this date range.`;
    }

    return `${metric}: ${trend.labels
        .map((label, index) => `${label}, ${trend.data[index] ?? 0}`)
        .join('; ')}.`;
}

function assetConditionChartLabel(): string {
    if (props.assetStatusCounts.labels.length === 0) {
        return 'Assets that need attention: no data available.';
    }

    return `Assets that need attention: ${props.assetStatusCounts.labels
        .map(
            (label, index) =>
                `${statusLabel(label)}, ${props.assetStatusCounts.data[index] ?? 0}`,
        )
        .join('; ')}.`;
}

function pluralize(count: number, singular: string, plural: string): string {
    return `${count} ${count === 1 ? singular : plural}`;
}

const assetStatusCanvas = ref<HTMLCanvasElement | null>(null);
const receivingCanvas = ref<HTMLCanvasElement | null>(null);
const issuingCanvas = ref<HTMLCanvasElement | null>(null);

function getThemeChartPalette(): string[] {
    return [
        getCssVar('--chart-1'),
        getCssVar('--chart-2'),
        getCssVar('--chart-3'),
        getCssVar('--chart-4'),
        getCssVar('--chart-5'),
        getCssVar('--status-danger'),
        getCssVar('--brand-gold'),
        getCssVar('--status-info'),
    ];
}

function getCssVar(name: string): string {
    return (
        getComputedStyle(document.documentElement)
            .getPropertyValue(name)
            .trim() || '#7d1438'
    );
}

function hexToRgba(hex: string, alpha: number): string {
    const clean = hex.replace('#', '').trim();

    if (!/^[0-9a-fA-F]{6}$/.test(clean)) {
        return hex;
    }

    const r = Number.parseInt(clean.slice(0, 2), 16);
    const g = Number.parseInt(clean.slice(2, 4), 16);
    const b = Number.parseInt(clean.slice(4, 6), 16);

    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

function createAreaGradient(
    canvas: HTMLCanvasElement,
    color: string,
): CanvasGradient | string {
    const context = canvas.getContext('2d');

    if (!context) {
        return hexToRgba(color, 0.14);
    }

    const gradient = context.createLinearGradient(
        0,
        0,
        0,
        canvas.height || 200,
    );
    gradient.addColorStop(0, hexToRgba(color, 0.14));
    gradient.addColorStop(1, hexToRgba(color, 0.01));

    return gradient;
}

function renderBarChart(
    Chart: typeof ChartInstance,
    canvas: HTMLCanvasElement,
    labels: string[],
    data: number[],
    label: string,
): ChartInstance {
    const textColor = getCssVar('--foreground');
    const gridColor = getCssVar('--border');
    const mutedColor = getCssVar('--muted-foreground');
    const palette = getThemeChartPalette();
    const barColors = labels.map((_, i) => palette[i % palette.length]);

    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label,
                    data,
                    backgroundColor: barColors,
                    hoverBackgroundColor: barColors,
                    borderRadius: 10,
                    borderSkipped: false,
                    barPercentage: 0.58,
                    categoryPercentage: 0.78,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: getCssVar('--popover'),
                    titleColor: textColor,
                    bodyColor: textColor,
                    borderColor: gridColor,
                    borderWidth: 1,
                    cornerRadius: 10,
                    padding: 12,
                },
            },
            scales: {
                x: {
                    ticks: {
                        color: mutedColor,
                        font: {
                            family: "'Inter', sans-serif",
                            size: 11,
                            weight: 500,
                        },
                    },
                    grid: { display: false },
                    border: { display: false },
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        color: mutedColor,
                        font: { family: "'Inter', sans-serif", size: 11 },
                        padding: 8,
                        precision: 0,
                    },
                    grid: { color: gridColor, lineWidth: 1 },
                    border: { display: false },
                },
            },
            interaction: { mode: 'index', intersect: false },
            onHover: (event, activeElements) => {
                if (event.native?.target instanceof HTMLElement) {
                    event.native.target.style.cursor =
                        activeElements.length > 0 ? 'pointer' : 'default';
                }
            },
        },
    });
}

function renderLineChart(
    Chart: typeof ChartInstance,
    canvas: HTMLCanvasElement,
    labels: string[],
    data: number[],
    label: string,
    color: string,
): ChartInstance {
    const textColor = getCssVar('--foreground');
    const gridColor = getCssVar('--border');
    const mutedColor = getCssVar('--muted-foreground');

    return new Chart(canvas, {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label,
                    data,
                    borderColor: color,
                    borderWidth: 2.5,
                    backgroundColor: createAreaGradient(canvas, color),
                    fill: true,
                    tension: 0.38,
                    pointRadius: 3,
                    pointHoverRadius: 6,
                    pointBackgroundColor: getCssVar('--card'),
                    pointBorderColor: color,
                    pointBorderWidth: 2,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: getCssVar('--popover'),
                    titleColor: textColor,
                    bodyColor: textColor,
                    borderColor: gridColor,
                    borderWidth: 1,
                    cornerRadius: 10,
                    padding: 12,
                },
            },
            scales: {
                x: {
                    ticks: {
                        color: mutedColor,
                        font: { family: "'Inter', sans-serif", size: 11 },
                        maxRotation: 45,
                        maxTicksLimit: 10,
                    },
                    grid: { display: false },
                    border: { display: false },
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        color: mutedColor,
                        font: { family: "'Inter', sans-serif", size: 11 },
                        padding: 8,
                        precision: 0,
                    },
                    grid: { color: gridColor, lineWidth: 1 },
                    border: { display: false },
                },
            },
            interaction: { mode: 'index', intersect: false },
            onHover: (event, activeElements) => {
                if (event.native?.target instanceof HTMLElement) {
                    event.native.target.style.cursor =
                        activeElements.length > 0 ? 'pointer' : 'default';
                }
            },
        },
    });
}

watch(
    [
        isAdmin,
        assetStatusCanvas,
        receivingCanvas,
        issuingCanvas,
        () => props.receivingTrends,
        () => props.issuingTrends,
        () => props.assetStatusCounts,
    ],
    async (_, __, onCleanup) => {
        if (
            !isAdmin.value ||
            !(
                assetStatusCanvas.value ||
                receivingCanvas.value ||
                issuingCanvas.value
            )
        ) {
            return;
        }

        let cancelled = false;
        const charts: ChartInstance[] = [];
        onCleanup(() => {
            cancelled = true;
            charts.forEach((chart) => chart.destroy());
        });

        const {
            Chart,
            BarController,
            BarElement,
            CategoryScale,
            Filler,
            Legend,
            LineController,
            LineElement,
            LinearScale,
            PointElement,
            Tooltip,
        } = await import('chart.js');

        if (cancelled) {
            return;
        }

        Chart.register(
            BarController,
            BarElement,
            CategoryScale,
            Filler,
            Legend,
            LineController,
            LineElement,
            LinearScale,
            PointElement,
            Tooltip,
        );

        if (assetStatusCanvas.value) {
            charts.push(
                renderBarChart(
                    Chart,
                    assetStatusCanvas.value,
                    props.assetStatusCounts.labels.map((label) =>
                        statusLabel(label),
                    ),
                    props.assetStatusCounts.data,
                    'Assets',
                ),
            );
        }

        if (receivingCanvas.value) {
            charts.push(
                renderLineChart(
                    Chart,
                    receivingCanvas.value,
                    props.receivingTrends.labels,
                    props.receivingTrends.data,
                    'Received',
                    getCssVar('--chart-2'),
                ),
            );
        }

        if (issuingCanvas.value) {
            charts.push(
                renderLineChart(
                    Chart,
                    issuingCanvas.value,
                    props.issuingTrends.labels,
                    props.issuingTrends.data,
                    'Released',
                    getCssVar('--chart-1'),
                ),
            );
        }
    },
    { flush: 'post' },
);

function summaryEntries(
    summary: SummaryData,
): { key: string; value: number }[] {
    return Object.entries(summary).map(([key, value]) => ({ key, value }));
}

function todayRange(): { from: string; to: string } {
    const today = new Date();
    const value = formatDate(today);

    return { from: value, to: value };
}

function weekRange(): { from: string; to: string } {
    const today = new Date();
    const start = new Date(today);
    start.setDate(today.getDate() - today.getDay());

    return { from: formatDate(start), to: formatDate(today) };
}

function monthRange(): { from: string; to: string } {
    const today = new Date();
    const yyyy = today.getFullYear();
    const mm = String(today.getMonth() + 1).padStart(2, '0');

    return { from: `${yyyy}-${mm}-01`, to: formatDate(today) };
}

function isPresetActive(preset: 'today' | 'week' | 'month'): boolean {
    const range =
        preset === 'today'
            ? todayRange()
            : preset === 'week'
              ? weekRange()
              : monthRange();

    return fromDate.value === range.from && toDate.value === range.to;
}

function presetButtonClass(preset: 'today' | 'week' | 'month'): string {
    return isPresetActive(preset)
        ? 'border-foreground/30 bg-secondary text-foreground font-semibold dark:border-foreground/40 dark:bg-secondary'
        : 'border-border bg-transparent text-muted-foreground hover:border-foreground/20 hover:bg-muted/60 hover:text-foreground';
}

function kpiCardClass(
    tone: 'blue' | 'amber' | 'rose' | 'purple' | 'cyan',
    staggerIndex?: number,
): string {
    const tones = {
        blue: 'border-border hover:border-foreground/25',
        amber: 'border-border hover:border-foreground/25',
        rose: 'border-border hover:border-foreground/25',
        purple: 'border-border hover:border-foreground/25',
        cyan: 'border-border hover:border-foreground/25',
    };
    const staggerClass = staggerIndex
        ? `prism-enter prism-stagger-${staggerIndex}`
        : '';

    return `group prism-surface-interactive flex min-w-0 flex-col justify-between rounded-xl border p-4 sm:p-5 ${staggerClass} ${tones[tone]}`;
}

function iconBubbleClass(
    tone: 'blue' | 'amber' | 'rose' | 'purple' | 'cyan',
): string {
    const tones = {
        blue: 'bg-muted/70 text-status-info',
        amber: 'bg-muted/70 text-status-warning',
        rose: 'bg-muted/70 text-status-danger',
        purple: 'bg-muted/70 text-primary',
        cyan: 'bg-muted/70 text-chart-2',
    };

    return `flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-border/70 ${tones[tone]}`;
}

function summaryToneClass(key: string): string {
    const value = key.toLowerCase();

    if (
        value.includes('approved') ||
        value.includes('completed') ||
        value.includes('received')
    ) {
        return 'border-status-success/25 bg-status-success/10 text-status-success';
    }

    if (
        value.includes('pending') ||
        value.includes('submitted') ||
        value.includes('requested') ||
        value.includes('draft')
    ) {
        return 'border-status-warning/30 bg-status-warning/10 text-status-warning';
    }

    if (
        value.includes('rejected') ||
        value.includes('cancel') ||
        value.includes('condemned') ||
        value.includes('unserviceable')
    ) {
        return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
    }

    if (
        value.includes('sent') ||
        value.includes('partial') ||
        value.includes('issued')
    ) {
        return 'border-status-info/25 bg-status-info/10 text-status-info';
    }

    return 'border-border bg-muted/60 text-muted-foreground';
}
</script>

<template>
    <Head title="Dashboard" />

    <div data-testid="dashboard-page" class="prism-page flex-1">
        <!-- Editorial Masthead -->
        <div
            class="prism-enter prism-page-header border-b border-border pb-5 sm:pb-6"
        >
            <div class="min-w-0">
                <p
                    class="mb-1.5 text-xs font-semibold tracking-wide text-brand-gold"
                >
                    PUP San Juan Campus
                </p>
                <Heading
                    variant="small"
                    title="Dashboard"
                    :description="dashboardDescription"
                />
            </div>

            <div v-if="props.exportUrls" class="prism-actions">
                <Button variant="outline" size="sm" as-child>
                    <a
                        :href="props.exportUrls.assetConditionsCsv"
                        class="gap-2"
                    >
                        <Download aria-hidden="true" class="h-3.5 w-3.5" />
                        Export asset report (CSV)
                    </a>
                </Button>
                <Button variant="outline" size="sm" as-child>
                    <a
                        :href="props.exportUrls.assetConditionsPdf"
                        class="gap-2"
                    >
                        <Download aria-hidden="true" class="h-3.5 w-3.5" />
                        Export asset report (PDF)
                    </a>
                </Button>
            </div>
        </div>

        <!-- Date Range Filter -->
        <fieldset
            v-if="canUseDateRange"
            class="prism-panel flex flex-col gap-4 p-4 sm:px-6 xl:flex-row xl:flex-wrap xl:items-end xl:justify-between"
        >
            <legend class="sr-only">Dashboard date range</legend>
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <span
                    class="w-full text-xs font-medium text-muted-foreground sm:mr-1 sm:w-auto"
                    >Date range</span
                >
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="flex-1 px-3 transition-colors sm:flex-none sm:text-xs"
                    :class="presetButtonClass('today')"
                    :aria-pressed="isPresetActive('today')"
                    @click="setPreset('today')"
                    >Today</Button
                >
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="flex-1 px-3 transition-colors sm:flex-none sm:text-xs"
                    :class="presetButtonClass('week')"
                    :aria-pressed="isPresetActive('week')"
                    @click="setPreset('week')"
                    >This week</Button
                >
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="flex-1 px-3 transition-colors sm:flex-none sm:text-xs"
                    :class="presetButtonClass('month')"
                    :aria-pressed="isPresetActive('month')"
                    @click="setPreset('month')"
                    >This month</Button
                >
            </div>
            <div
                class="flex min-w-0 flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end"
            >
                <label
                    class="grid min-w-0 gap-1 text-xs font-medium text-muted-foreground sm:min-w-40 sm:flex-1 xl:flex-none"
                >
                    From
                    <input
                        v-model="fromDate"
                        name="dashboard_from"
                        type="date"
                        :aria-invalid="Boolean(dateRangeError)"
                        :aria-describedby="
                            dateRangeError
                                ? 'dashboard-date-range-error'
                                : undefined
                        "
                        class="prism-field tabular-nums"
                    />
                </label>
                <label
                    class="grid min-w-0 gap-1 text-xs font-medium text-muted-foreground sm:min-w-40 sm:flex-1 xl:flex-none"
                >
                    To
                    <input
                        v-model="toDate"
                        name="dashboard_to"
                        type="date"
                        :aria-invalid="Boolean(dateRangeError)"
                        :aria-describedby="
                            dateRangeError
                                ? 'dashboard-date-range-error'
                                : undefined
                        "
                        class="prism-field tabular-nums"
                    />
                </label>
                <Button
                    type="button"
                    variant="default"
                    size="sm"
                    :disabled="Boolean(dateRangeError)"
                    class="px-4 font-semibold sm:h-9"
                    @click="applyDateRange"
                    >Apply date range</Button
                >
            </div>
            <p
                v-if="dateRangeError"
                id="dashboard-date-range-error"
                role="alert"
                class="text-sm font-medium text-destructive xl:basis-full"
            >
                {{ dateRangeError }}
            </p>
        </fieldset>

        <!-- KPI Stats Row -->
        <div
            v-if="isAdmin"
            class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 2xl:grid-cols-6"
        >
            <div :class="kpiCardClass('blue', 1)">
                <div
                    class="flex flex-col-reverse items-start gap-2 lg:flex-row lg:justify-between 2xl:flex-col-reverse 2xl:justify-start"
                >
                    <span
                        class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                        >Released today</span
                    >
                    <div :class="iconBubbleClass('blue')">
                        <PackageCheck aria-hidden="true" class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-4">
                    <div
                        class="font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                    >
                        {{ kpiSummary.issued_today_count ?? 0 }}
                    </div>
                    <div class="mt-2 text-xs text-muted-foreground">
                        Stock releases recorded
                    </div>
                </div>
            </div>
            <div :class="kpiCardClass('amber', 2)">
                <div
                    class="flex flex-col-reverse items-start gap-2 lg:flex-row lg:justify-between 2xl:flex-col-reverse 2xl:justify-start"
                >
                    <span
                        class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                        >Low stock</span
                    >
                    <div :class="iconBubbleClass('amber')">
                        <AlertTriangle aria-hidden="true" class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-4">
                    <div
                        class="font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                    >
                        {{ lowStock.length }}
                    </div>
                    <div class="mt-2 text-xs text-muted-foreground">
                        At or below reorder level
                    </div>
                </div>
            </div>
            <div :class="kpiCardClass('rose', 3)">
                <div
                    class="flex flex-col-reverse items-start gap-2 lg:flex-row lg:justify-between 2xl:flex-col-reverse 2xl:justify-start"
                >
                    <span
                        class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                        >Expiring soon</span
                    >
                    <div :class="iconBubbleClass('rose')">
                        <Calendar aria-hidden="true" class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-4">
                    <div
                        class="font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                    >
                        {{ kpiSummary.near_expiry_batch_count ?? 0 }}
                    </div>
                    <div class="mt-2 text-xs text-muted-foreground">
                        Batches expiring in 30 days
                    </div>
                </div>
            </div>
            <div :class="kpiCardClass('purple', 4)">
                <div
                    class="flex flex-col-reverse items-start gap-2 lg:flex-row lg:justify-between 2xl:flex-col-reverse 2xl:justify-start"
                >
                    <span
                        class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                        >Pending requests</span
                    >
                    <div :class="iconBubbleClass('purple')">
                        <FileText aria-hidden="true" class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-4">
                    <div
                        class="font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                    >
                        {{ pendingRequisitionsCount }}
                    </div>
                    <div class="mt-2 text-xs text-muted-foreground">
                        Waiting for approval
                    </div>
                </div>
            </div>
            <div :class="kpiCardClass('cyan', 5)">
                <div
                    class="flex flex-col-reverse items-start gap-2 lg:flex-row lg:justify-between 2xl:flex-col-reverse 2xl:justify-start"
                >
                    <span
                        class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                        >Pending bookings</span
                    >
                    <div :class="iconBubbleClass('cyan')">
                        <Calendar aria-hidden="true" class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-4">
                    <div
                        class="font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                    >
                        {{ pendingBookingsCount }}
                    </div>
                    <div class="mt-2 text-xs text-muted-foreground">
                        Waiting for review
                    </div>
                </div>
            </div>
            <div :class="kpiCardClass('rose', 6)">
                <div
                    class="flex flex-col-reverse items-start gap-2 lg:flex-row lg:justify-between 2xl:flex-col-reverse 2xl:justify-start"
                >
                    <span
                        class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                        >Active alerts</span
                    >
                    <div :class="iconBubbleClass('rose')">
                        <AlertOctagon aria-hidden="true" class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-4">
                    <div
                        class="font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                    >
                        {{ alerts.length }}
                    </div>
                    <div class="mt-2 text-xs text-muted-foreground">
                        Need your attention
                    </div>
                </div>
            </div>
        </div>

        <!-- Recommended Actions -->
        <RecommendedActionsPanel
            v-if="isAdmin"
            :low-stock-count="lowStock.length"
            :first-low-stock-name="lowStock[0]?.name ?? null"
            :near-expiry-batch-count="kpiSummary.near_expiry_batch_count ?? 0"
            :pending-requisitions-count="pendingRequisitionsCount"
            :pending-bookings-count="pendingBookingsCount"
        />

        <div
            v-if="isSupplyHead"
            class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4"
        >
            <div :class="kpiCardClass('blue', 1)">
                <div
                    class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                >
                    Open purchase orders
                </div>
                <div
                    class="mt-4 font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                >
                    {{
                        kpiSummary.open_purchase_orders_count ??
                        openPurchaseOrdersCount
                    }}
                </div>
            </div>
            <div :class="kpiCardClass('amber', 2)">
                <div
                    class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                >
                    Low stock
                </div>
                <div
                    class="mt-4 font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                >
                    {{ lowStock.length }}
                </div>
            </div>
            <div :class="kpiCardClass('purple', 3)">
                <div
                    class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                >
                    Pending requests
                </div>
                <div
                    class="mt-4 font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                >
                    {{ pendingRequisitionsCount }}
                </div>
            </div>
            <div :class="kpiCardClass('rose', 4)">
                <div
                    class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                >
                    Running out within 7 days
                </div>
                <div
                    class="mt-4 font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                >
                    {{ forecastSummary.urgent_count }}
                </div>
            </div>
        </div>

        <div
            v-if="isCustodian && custodianSummary"
            class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4"
        >
            <div :class="kpiCardClass('purple', 1)">
                <div
                    class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                >
                    My open requests
                </div>
                <div
                    class="mt-4 font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                >
                    {{ custodianSummary.my_open_requisitions }}
                </div>
            </div>
            <div :class="kpiCardClass('cyan', 2)">
                <div
                    class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                >
                    Upcoming bookings
                </div>
                <div
                    class="mt-4 font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                >
                    {{ custodianSummary.my_upcoming_bookings }}
                </div>
            </div>
            <div :class="kpiCardClass('blue', 3)">
                <div
                    class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                >
                    Assets assigned to me
                </div>
                <div
                    class="mt-4 font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                >
                    {{ custodianSummary.assigned_assets }}
                </div>
            </div>
            <div :class="kpiCardClass('amber', 4)">
                <div
                    class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                >
                    Pending handovers
                </div>
                <div
                    class="mt-4 font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                >
                    {{ custodianSummary.pending_handovers }}
                </div>
            </div>
        </div>

        <div
            v-if="isCustodian"
            class="grid grid-cols-1 gap-5 sm:gap-6 lg:grid-cols-2"
        >
            <div class="prism-panel prism-panel-body">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box">
                            <FileText aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">My requests</div>
                            <div class="text-xs text-muted-foreground">
                                {{ custodianPeriodLabel }}
                            </div>
                        </div>
                    </div>
                </div>
                <ul
                    v-if="summaryEntries(requisitionSummary).length"
                    class="scrollbar-thin max-h-60 space-y-2 overflow-y-auto overscroll-contain pr-1.5 text-sm"
                >
                    <li
                        v-for="entry in summaryEntries(requisitionSummary)"
                        :key="entry.key"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25 hover:bg-muted/40"
                    >
                        <span
                            class="min-w-0 font-medium wrap-break-word text-foreground"
                            >{{ statusLabel(entry.key) }}</span
                        >
                        <span
                            class="prism-pill font-mono font-semibold"
                            :class="summaryToneClass(entry.key)"
                            >{{ entry.value }}</span
                        >
                    </li>
                </ul>
                <div
                    v-else
                    class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    You have no requests for this period. New requests you
                    submit will appear here.
                </div>
            </div>
            <div class="prism-panel prism-panel-body">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box text-brand-gold">
                            <Calendar aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">My bookings</div>
                            <div class="text-xs text-muted-foreground">
                                {{ custodianPeriodLabel }}
                            </div>
                        </div>
                    </div>
                </div>
                <ul
                    v-if="summaryEntries(bookingSummary).length"
                    class="scrollbar-thin max-h-60 space-y-2 overflow-y-auto overscroll-contain pr-1.5 text-sm"
                >
                    <li
                        v-for="entry in summaryEntries(bookingSummary)"
                        :key="entry.key"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25 hover:bg-muted/40"
                    >
                        <span
                            class="min-w-0 font-medium wrap-break-word text-foreground"
                            >{{ statusLabel(entry.key) }}</span
                        >
                        <span
                            class="prism-pill font-mono font-semibold"
                            :class="summaryToneClass(entry.key)"
                            >{{ entry.value }}</span
                        >
                    </li>
                </ul>
                <div
                    v-else
                    class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    You have no bookings for this period. New bookings you make
                    will appear here.
                </div>
            </div>
        </div>

        <!-- Trends -->
        <div
            v-if="isAdmin"
            class="grid grid-cols-1 gap-5 sm:gap-6 lg:grid-cols-2"
        >
            <div class="prism-panel prism-panel-body">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box text-chart-2">
                            <Truck aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Stock received
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Number of deliveries recorded each day
                            </div>
                        </div>
                    </div>
                    <div
                        class="prism-pill hidden bg-muted/50 text-muted-foreground sm:inline-flex"
                    >
                        Received
                    </div>
                </div>
                <div
                    v-if="
                        receivingTrends.data.length === 0 ||
                        receivingTrends.data.every((v) => v === 0)
                    "
                    class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    No stock was received in this date range. Try choosing a
                    different range.
                </div>
                <div v-else class="relative h-48 w-full min-w-0 sm:h-56">
                    <canvas
                        ref="receivingCanvas"
                        role="img"
                        :aria-label="
                            chartAriaLabel(
                                receivingTrends,
                                'Deliveries received',
                            )
                        "
                    />
                </div>
            </div>
            <div class="prism-panel prism-panel-body">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box">
                            <PackageCheck aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Stock released
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Number of releases recorded each day
                            </div>
                        </div>
                    </div>
                    <div
                        class="prism-pill hidden bg-muted/50 text-muted-foreground sm:inline-flex"
                    >
                        Released
                    </div>
                </div>
                <div
                    v-if="
                        issuingTrends.data.length === 0 ||
                        issuingTrends.data.every((v) => v === 0)
                    "
                    class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    No stock was released in this date range. Try choosing a
                    different range.
                </div>
                <div v-else class="relative h-48 w-full min-w-0 sm:h-56">
                    <canvas
                        ref="issuingCanvas"
                        role="img"
                        :aria-label="
                            chartAriaLabel(issuingTrends, 'Stock releases')
                        "
                    />
                </div>
            </div>
        </div>

        <!-- Summaries -->
        <div
            v-if="isAdmin"
            class="grid grid-cols-1 gap-5 sm:gap-6 lg:grid-cols-2 xl:grid-cols-3"
        >
            <div class="prism-panel prism-panel-body">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box">
                            <FileText aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Requests by status
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Requests created in this date range
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    v-if="summaryEntries(requisitionSummary).length === 0"
                    class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    No requests in this date range.
                </div>
                <ul
                    v-else
                    class="scrollbar-thin max-h-60 space-y-2 overflow-y-auto overscroll-contain pr-1.5 text-sm"
                >
                    <li
                        v-for="entry in summaryEntries(requisitionSummary)"
                        :key="entry.key"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25 hover:bg-muted/40"
                    >
                        <span
                            class="min-w-0 font-medium wrap-break-word text-foreground"
                            >{{ statusLabel(entry.key) }}</span
                        >
                        <span
                            class="prism-pill font-mono font-semibold"
                            :class="summaryToneClass(entry.key)"
                            >{{ entry.value }}</span
                        >
                    </li>
                </ul>
            </div>
            <div class="prism-panel prism-panel-body">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box text-brand-gold">
                            <Calendar aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Bookings by status
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Bookings created in this date range
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    v-if="summaryEntries(bookingSummary).length === 0"
                    class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    No bookings in this date range.
                </div>
                <ul
                    v-else
                    class="scrollbar-thin max-h-60 space-y-2 overflow-y-auto overscroll-contain pr-1.5 text-sm"
                >
                    <li
                        v-for="entry in summaryEntries(bookingSummary)"
                        :key="entry.key"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25 hover:bg-muted/40"
                    >
                        <span
                            class="min-w-0 font-medium wrap-break-word text-foreground"
                            >{{ statusLabel(entry.key) }}</span
                        >
                        <span
                            class="prism-pill font-mono font-semibold"
                            :class="summaryToneClass(entry.key)"
                            >{{ entry.value }}</span
                        >
                    </li>
                </ul>
            </div>
            <div
                class="prism-panel prism-panel-body lg:col-span-2 xl:col-span-1"
            >
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box text-destructive">
                            <AlertOctagon aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Assets by status
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Current status of all assets
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    v-if="summaryEntries(assetConditionSummary).length === 0"
                    class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    No assets yet.
                </div>
                <ul
                    v-else
                    class="scrollbar-thin max-h-60 space-y-2 overflow-y-auto overscroll-contain pr-1.5 text-sm"
                >
                    <li
                        v-for="entry in summaryEntries(assetConditionSummary)"
                        :key="entry.key"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25 hover:bg-muted/40"
                    >
                        <span
                            class="min-w-0 font-medium wrap-break-word text-foreground"
                            >{{ statusLabel(entry.key) }}</span
                        >
                        <span
                            class="prism-pill font-mono font-semibold"
                            :class="summaryToneClass(entry.key)"
                            >{{ entry.value }}</span
                        >
                    </li>
                </ul>
            </div>
        </div>

        <div
            v-if="canViewProcurement"
            class="grid grid-cols-1 gap-5 sm:gap-6 xl:grid-cols-12"
        >
            <div class="prism-panel prism-panel-body xl:col-span-5">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box">
                            <ShoppingCart aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Purchase orders by status
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Orders created in this date range
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    class="mb-4 rounded-lg border border-border bg-muted/40 p-4"
                >
                    <div
                        class="min-w-0 text-sm leading-snug font-medium wrap-break-word text-muted-foreground"
                    >
                        Open purchase orders
                    </div>
                    <div
                        class="mt-2 font-display text-[1.75rem] leading-none font-normal tracking-tight text-foreground tabular-nums sm:text-[2rem]"
                    >
                        {{ openPurchaseOrdersCount }}
                    </div>
                </div>
                <ul
                    v-if="summaryEntries(purchaseOrderSummary).length > 0"
                    class="scrollbar-thin max-h-72 space-y-2 overflow-y-auto overscroll-contain pr-1.5 text-sm"
                >
                    <li
                        v-for="entry in summaryEntries(purchaseOrderSummary)"
                        :key="entry.key"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25 hover:bg-muted/40"
                    >
                        <span
                            class="min-w-0 font-medium wrap-break-word text-foreground"
                            >{{ statusLabel(entry.key) }}</span
                        >
                        <span
                            class="prism-pill font-mono font-semibold"
                            :class="summaryToneClass(entry.key)"
                            >{{ entry.value }}</span
                        >
                    </li>
                </ul>
                <div
                    v-else
                    class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    No purchase orders in this date range.
                </div>
            </div>

            <div class="prism-panel prism-panel-body xl:col-span-7">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box text-chart-2">
                            <Truck aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Supplier performance
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Open orders and average delivery time
                            </div>
                        </div>
                    </div>
                    <span
                        v-if="supplierPerformance.length > 0"
                        class="prism-pill bg-muted/60 font-mono font-semibold text-muted-foreground"
                        >{{ supplierPerformance.length }}</span
                    >
                </div>
                <div
                    v-if="supplierPerformance.length === 0"
                    class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    No suppliers yet. Add a supplier to start tracking orders
                    and delivery times.
                </div>
                <div
                    v-else
                    class="scrollbar-thin grid max-h-[25rem] grid-cols-1 gap-3 overflow-y-auto overscroll-contain pr-1.5"
                >
                    <div
                        v-for="supplier in supplierPerformance"
                        :key="supplier.id"
                        class="min-w-0 rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25 sm:p-4"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div class="min-w-0 font-medium wrap-break-word">
                                {{ supplier.name }}
                            </div>
                            <div
                                class="prism-pill border-status-success/25 bg-status-success/10 font-semibold text-status-success"
                            >
                                {{
                                    pluralize(
                                        supplier.total_pos,
                                        'purchase order',
                                        'purchase orders',
                                    )
                                }}
                            </div>
                        </div>
                        <div
                            class="mt-3 grid grid-cols-1 gap-2 text-sm text-muted-foreground sm:grid-cols-2"
                        >
                            <div class="rounded-lg bg-muted/40 px-3 py-2.5">
                                Open orders:
                                <span
                                    class="font-semibold text-foreground tabular-nums"
                                    >{{ supplier.open_pos }}</span
                                >
                            </div>
                            <div class="rounded-lg bg-muted/40 px-3 py-2.5">
                                Average delivery time:
                                <span
                                    class="font-semibold whitespace-nowrap text-foreground tabular-nums"
                                    >{{
                                        formatDayCount(
                                            supplier.avg_lead_time_days,
                                        )
                                    }}</span
                                >
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Existing widgets -->
        <div
            v-if="isAdmin"
            class="grid grid-cols-1 gap-5 sm:gap-6 xl:grid-cols-12"
        >
            <div class="prism-panel prism-panel-body xl:col-span-7">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box text-destructive">
                            <AlertOctagon aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Assets that need attention
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Number of assets marked unusable or for disposal
                            </div>
                        </div>
                    </div>
                </div>
                <div class="relative h-64 w-full min-w-0">
                    <canvas
                        ref="assetStatusCanvas"
                        role="img"
                        :aria-label="assetConditionChartLabel()"
                    />
                </div>
            </div>

            <div class="prism-panel prism-panel-body xl:col-span-5">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box text-brand-gold">
                            <AlertTriangle aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Low-stock supplies
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Supplies at or below their reorder level
                            </div>
                        </div>
                    </div>
                    <span
                        v-if="lowStock.length > 0"
                        class="prism-pill bg-muted/60 font-mono font-semibold text-muted-foreground"
                        >{{ lowStock.length }}</span
                    >
                </div>
                <div
                    v-if="lowStock.length === 0"
                    class="rounded-lg border border-dashed border-status-success/30 bg-status-success/5 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    All supplies are above their reorder level.
                </div>
                <ul
                    v-else
                    class="scrollbar-thin max-h-64 space-y-2 overflow-y-auto overscroll-contain pr-1.5 text-sm"
                >
                    <li
                        v-for="p in lowStock"
                        :key="p.id"
                        class="flex flex-col gap-2 rounded-lg border border-border bg-background/50 px-3 py-2.5 transition-colors hover:border-status-warning/40 min-[400px]:flex-row min-[400px]:items-center min-[400px]:justify-between min-[400px]:gap-3"
                    >
                        <div class="min-w-0">
                            <div
                                class="truncate leading-tight font-medium"
                                :title="p.name"
                            >
                                {{ p.name }}
                            </div>
                            <div
                                class="mt-1 flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <span
                                    class="min-w-0 truncate"
                                    :title="p.category ?? undefined"
                                    >{{ p.category ?? 'No category' }}</span
                                >
                                <span aria-hidden="true">&middot;</span>
                                <span
                                    class="min-w-0 truncate font-mono text-[11px]"
                                    :title="`Product code: ${p.sku}`"
                                    >{{ p.sku }}</span
                                >
                            </div>
                        </div>
                        <div
                            class="flex shrink-0 flex-wrap items-center gap-x-2 gap-y-1 min-[400px]:flex-col min-[400px]:items-end"
                        >
                            <div
                                class="prism-pill border-status-warning/30 bg-status-warning/10 font-semibold text-status-warning"
                            >
                                {{ p.on_hand_qty ?? 0 }} in stock
                            </div>
                            <div
                                class="text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                Reorder level: {{ p.reorder_threshold ?? 0 }}
                            </div>
                        </div>
                    </li>
                </ul>
            </div>
        </div>

        <ForecastWidget v-if="canViewForecasting" :summary="forecastSummary" />

        <!-- Unusable Assets & Active Alerts -->
        <div
            v-if="isAdmin"
            class="grid grid-cols-1 gap-5 sm:gap-6 lg:grid-cols-2"
        >
            <div class="prism-panel prism-panel-body">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="prism-icon-box text-destructive">
                            <AlertOctagon aria-hidden="true" class="h-4 w-4" />
                        </div>
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Assets to review
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Assets that need repair, disposal, or review
                            </div>
                        </div>
                    </div>
                    <span
                        v-if="unserviceableAssets.length > 0"
                        class="prism-pill bg-muted/60 font-mono font-semibold text-muted-foreground"
                        >{{ unserviceableAssets.length }}</span
                    >
                </div>
                <div
                    v-if="unserviceableAssets.length === 0"
                    class="rounded-lg border border-dashed border-status-success/30 bg-status-success/5 px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    No assets are marked unusable or for disposal.
                </div>
                <ul
                    v-else
                    class="scrollbar-thin max-h-72 space-y-2 overflow-y-auto overscroll-contain pr-1.5 text-sm"
                >
                    <li
                        v-for="a in unserviceableAssets"
                        :key="a.id"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25 hover:bg-muted/40"
                    >
                        <div class="min-w-0">
                            <div
                                class="truncate font-medium"
                                :title="a.name ?? 'Asset'"
                            >
                                {{ a.name ?? 'Asset' }}
                            </div>
                            <div
                                class="mt-0.5 truncate font-mono text-[11px] text-muted-foreground"
                                :title="`Asset tag: ${a.tag_code}`"
                            >
                                {{ a.tag_code }}
                            </div>
                        </div>
                        <span
                            class="prism-pill font-semibold"
                            :class="summaryToneClass(a.status)"
                            >{{ statusLabel(a.status) }}</span
                        >
                    </li>
                </ul>
            </div>

            <div class="min-w-0">
                <SystemAlertsPanel :alerts="alerts" />
            </div>
        </div>

        <!-- Recently Deleted Widget -->
        <RecentlyDeletedPanel
            v-if="isAdmin && recentlyDeleted.length > 0"
            :items="recentlyDeleted"
        />
    </div>
</template>
