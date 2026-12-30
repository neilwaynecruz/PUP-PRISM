<script setup lang="ts">
import { BadgeAlert, ShieldCheck, TrendingUp } from 'lucide-vue-next';
import { computed } from 'vue';
import { formatDisplayDate } from '@/lib/dateFormatting';
import { statusLabel } from '@/lib/statusLabels';

type ForecastPoint = {
    date: string;
    qty: number;
};

type ProductForecast = {
    method: string;
    source: 'snapshot' | 'live';
    current_on_hand_qty: number;
    reorder_point_qty: number;
    predicted_daily_consumption: number;
    predicted_days_until_stockout: number | null;
    predicted_stockout_date: string | null;
    recommended_reorder_qty: number;
    confidence_score: number | null;
    generated_at: string;
    historical_daily: ForecastPoint[];
    forecast_daily: { date: string; predicted_qty: number }[];
    history_window_days: number;
    forecast_horizon_days: number;
    lead_time_days: number;
    safety_stock_days: number;
    has_sufficient_history: boolean;
};

const props = defineProps<{
    forecast: ProductForecast | null;
}>();

const chartWidth = 360;
const chartHeight = 144;
const chartPadding = 12;

const historicalPoints = computed(() =>
    props.forecast ? props.forecast.historical_daily.slice(-21) : [],
);

const projectedPoints = computed(() =>
    props.forecast ? props.forecast.forecast_daily.slice(0, 14) : [],
);

const chartSeries = computed(() => {
    const history = historicalPoints.value.map((point) => ({
        date: point.date,
        value: point.qty,
        type: 'history' as const,
    }));

    const forecast = projectedPoints.value.map((point) => ({
        date: point.date,
        value: point.predicted_qty,
        type: 'forecast' as const,
    }));

    return [...history, ...forecast];
});

const chartCoordinates = computed(() => {
    if (chartSeries.value.length === 0) {
        return [];
    }

    const values = chartSeries.value.map((point) => point.value);
    const maxValue = Math.max(1, ...values);
    const minValue = Math.min(0, ...values);
    const spread = Math.max(1, maxValue - minValue);
    const stepX =
        chartSeries.value.length > 1
            ? (chartWidth - chartPadding * 2) / (chartSeries.value.length - 1)
            : 0;

    return chartSeries.value.map((point, index) => {
        const x = chartPadding + index * stepX;
        const y =
            chartHeight -
            chartPadding -
            ((point.value - minValue) / spread) *
                (chartHeight - chartPadding * 2);

        return { ...point, x, y };
    });
});

const historyLine = computed(() =>
    chartCoordinates.value
        .filter((point) => point.type === 'history')
        .map((point) => `${point.x},${point.y}`)
        .join(' '),
);

const forecastLine = computed(() => {
    const coordinates = chartCoordinates.value;
    const forecastStart = coordinates.findIndex(
        (point) => point.type === 'forecast',
    );

    if (forecastStart === -1) {
        return '';
    }

    const points = coordinates.slice(Math.max(0, forecastStart - 1));

    return points.map((point) => `${point.x},${point.y}`).join(' ');
});

const forecastDividerX = computed(() => {
    const forecastStart = chartCoordinates.value.find(
        (point) => point.type === 'forecast',
    );

    return forecastStart ? forecastStart.x : null;
});

function formatDate(value: string | null): string {
    if (!value) {
        return 'No estimate';
    }

    return formatDisplayDate(value, 'No estimate');
}

function formatDateTime(value: string): string {
    return new Date(value).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

function formatDays(days: number): string {
    return `${days} ${days === 1 ? 'day' : 'days'}`;
}

function methodLabel(method: string): string {
    const labels: Record<string, string> = {
        moving_average: 'Simple average',
        exponential_smoothing: 'Recent trend',
        seasonal: 'Weekly pattern',
    };

    return labels[method] ?? statusLabel(method);
}
</script>

<template>
    <section class="prism-panel overflow-hidden">
        <div class="border-b border-border bg-muted/25 p-4 sm:px-6 sm:py-5">
            <div
                class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between"
            >
                <div class="min-w-0">
                    <h2 class="font-display text-xl font-semibold">
                        Usage forecast
                    </h2>
                    <p class="mt-1 max-w-2xl text-sm text-muted-foreground">
                        PRISM uses recent releases to estimate when this supply
                        may run out and how much to order.
                    </p>
                </div>

                <div
                    v-if="forecast"
                    class="flex flex-wrap items-center gap-2 lg:shrink-0"
                >
                    <span
                        class="prism-pill border-border bg-card text-muted-foreground"
                    >
                        {{
                            forecast.source === 'live'
                                ? 'Live preview'
                                : 'Saved daily forecast'
                        }}
                    </span>
                    <span
                        class="prism-pill border-primary/25 bg-primary/10 text-primary"
                    >
                        Method: {{ methodLabel(forecast.method) }}
                    </span>
                </div>
            </div>
        </div>

        <div
            v-if="!forecast"
            class="px-4 py-8 text-center text-sm text-muted-foreground sm:px-6"
        >
            <p class="font-semibold text-foreground">No forecast yet</p>
            <p class="mt-1">
                A forecast will appear here once this supply has enough usage
                history.
            </p>
        </div>

        <div v-else class="prism-panel-body flex flex-col gap-5">
            <div
                v-if="!forecast.has_sufficient_history"
                class="rounded-xl border border-status-warning/30 bg-status-warning/10 px-4 py-3 text-sm text-foreground"
            >
                There is not enough usage history for a reliable forecast yet.
                Use these figures as a rough guide when you decide what to
                order.
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div
                    class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                >
                    <div
                        class="flex items-center justify-between gap-2 text-sm font-medium text-muted-foreground"
                    >
                        Daily usage
                        <TrendingUp
                            aria-hidden="true"
                            class="size-4 shrink-0 text-primary"
                        />
                    </div>
                    <div
                        class="mt-2 font-display text-3xl font-semibold tabular-nums"
                    >
                        {{ forecast.predicted_daily_consumption.toFixed(2) }}
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">
                        Based on {{ formatDays(forecast.history_window_days) }}
                        of history
                    </div>
                </div>

                <div
                    class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                >
                    <div
                        class="flex items-center justify-between gap-2 text-sm font-medium text-muted-foreground"
                    >
                        Days of stock left
                        <BadgeAlert
                            aria-hidden="true"
                            class="size-4 shrink-0 text-status-danger"
                        />
                    </div>
                    <div
                        class="mt-2 font-display text-3xl font-semibold tabular-nums"
                    >
                        {{
                            forecast.predicted_days_until_stockout === null
                                ? '—'
                                : forecast.predicted_days_until_stockout
                        }}
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">
                        {{
                            forecast.predicted_stockout_date
                                ? `May run out around ${formatDate(forecast.predicted_stockout_date)}`
                                : 'No estimate available'
                        }}
                    </div>
                </div>

                <div
                    class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                >
                    <div
                        class="flex items-center justify-between gap-2 text-sm font-medium text-muted-foreground"
                    >
                        Quantity to order
                        <ShieldCheck
                            aria-hidden="true"
                            class="size-4 shrink-0 text-status-success"
                        />
                    </div>
                    <div
                        class="mt-2 font-display text-3xl font-semibold tabular-nums"
                    >
                        {{ forecast.recommended_reorder_qty }}
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">
                        Covers delivery time and reserve stock
                    </div>
                </div>

                <div
                    class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                >
                    <div class="text-sm font-medium text-muted-foreground">
                        Confidence
                    </div>
                    <div
                        class="mt-2 font-display text-3xl font-semibold tabular-nums"
                    >
                        {{
                            forecast.confidence_score === null ||
                            forecast.confidence_score === undefined
                                ? '—'
                                : `${forecast.confidence_score.toFixed(0)}%`
                        }}
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">
                        Updated {{ formatDateTime(forecast.generated_at) }}
                    </div>
                </div>
            </div>

            <div
                class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.25fr)_minmax(0,0.75fr)]"
            >
                <div
                    class="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-background/50 p-4"
                >
                    <div
                        class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-3"
                    >
                        <div class="min-w-0">
                            <div class="prism-section-title">
                                Past and expected usage
                            </div>
                            <div class="mt-1 text-xs text-muted-foreground">
                                The last 21 days and the next 14 days
                            </div>
                        </div>
                        <div
                            class="flex shrink-0 flex-wrap items-center gap-3 text-xs text-muted-foreground"
                        >
                            <span class="inline-flex items-center gap-1.5">
                                <span
                                    aria-hidden="true"
                                    class="size-2 rounded-full bg-muted-foreground"
                                />
                                Past usage
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span
                                    aria-hidden="true"
                                    class="size-2 rounded-full bg-primary"
                                />
                                Expected usage
                            </span>
                        </div>
                    </div>

                    <div
                        class="relative w-full min-w-0 overflow-hidden rounded-lg border border-border bg-card p-3"
                    >
                        <svg
                            :viewBox="`0 0 ${chartWidth} ${chartHeight}`"
                            preserveAspectRatio="none"
                            class="block h-44 w-full sm:h-52 xl:h-60"
                            role="img"
                            aria-label="Chart of past and expected usage"
                        >
                            <line
                                v-for="guide in [0.25, 0.5, 0.75]"
                                :key="guide"
                                :x1="chartPadding"
                                :x2="chartWidth - chartPadding"
                                :y1="
                                    chartPadding +
                                    (chartHeight - chartPadding * 2) * guide
                                "
                                :y2="
                                    chartPadding +
                                    (chartHeight - chartPadding * 2) * guide
                                "
                                stroke="currentColor"
                                class="text-border"
                                stroke-dasharray="4 6"
                                vector-effect="non-scaling-stroke"
                            />

                            <line
                                v-if="forecastDividerX !== null"
                                :x1="forecastDividerX"
                                :x2="forecastDividerX"
                                :y1="chartPadding"
                                :y2="chartHeight - chartPadding"
                                stroke="currentColor"
                                class="text-primary/50"
                                stroke-dasharray="6 4"
                                vector-effect="non-scaling-stroke"
                            />

                            <polyline
                                v-if="historyLine"
                                :points="historyLine"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.5"
                                class="text-muted-foreground"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                vector-effect="non-scaling-stroke"
                            />

                            <polyline
                                v-if="forecastLine"
                                :points="forecastLine"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="3"
                                class="text-primary"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                vector-effect="non-scaling-stroke"
                            />
                        </svg>
                    </div>
                </div>

                <div
                    class="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-1"
                >
                    <div
                        class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                    >
                        <div class="prism-section-title">Stock summary</div>
                        <div class="mt-4 grid grid-cols-1 gap-3 text-sm">
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span class="min-w-0 text-muted-foreground"
                                    >In stock</span
                                >
                                <span
                                    class="shrink-0 text-right font-semibold tabular-nums"
                                >
                                    {{ forecast.current_on_hand_qty }}
                                </span>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span class="min-w-0 text-muted-foreground"
                                    >Reorder level</span
                                >
                                <span
                                    class="shrink-0 text-right font-semibold tabular-nums"
                                >
                                    {{ forecast.reorder_point_qty }}
                                </span>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span class="min-w-0 text-muted-foreground"
                                    >Delivery time</span
                                >
                                <span
                                    class="shrink-0 text-right font-semibold tabular-nums"
                                >
                                    {{ formatDays(forecast.lead_time_days) }}
                                </span>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <span class="min-w-0 text-muted-foreground"
                                    >Reserve stock</span
                                >
                                <span
                                    class="shrink-0 text-right font-semibold tabular-nums"
                                >
                                    {{ formatDays(forecast.safety_stock_days) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div
                        class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                    >
                        <div class="prism-section-title">Recommendation</div>
                        <p class="mt-3 text-sm leading-6 text-muted-foreground">
                            {{
                                forecast.predicted_days_until_stockout !==
                                    null &&
                                forecast.predicted_days_until_stockout <=
                                    forecast.lead_time_days
                                    ? 'This supply may run out before a new order arrives. Give it priority in your next purchase.'
                                    : forecast.predicted_days_until_stockout ===
                                        null
                                      ? 'There is not enough usage data to estimate when this supply will run out. Check your stock before ordering.'
                                      : 'You have enough stock to last through the usual delivery time. Ordering the suggested quantity helps you avoid running out later.'
                            }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
