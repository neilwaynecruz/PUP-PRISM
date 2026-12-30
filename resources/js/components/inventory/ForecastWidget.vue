<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    AlertCircle,
    AlertTriangle,
    ArrowUpRight,
    Calendar,
    CalendarClock,
    Clock,
    Eye,
    Gauge,
    ListOrdered,
    PackageSearch,
    Radar,
    TrendingUp,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { formatDisplayDate } from '@/lib/dateFormatting';
import { show as productsShow } from '@/routes/inventory/products';
import { create as purchaseOrdersCreate } from '@/routes/inventory/purchase-orders';

type ForecastItem = {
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
};

const props = defineProps<{
    summary: {
        forecast_date: string | null;
        last_generated_at: string | null;
        urgent_count: number;
        at_risk_count: number;
        average_confidence: number | null;
        items: ForecastItem[];
    };
}>();

const activeFilter = ref<'all' | 'urgent' | 'at_risk'>('all');

const urgentItems = computed(() =>
    props.summary.items.filter(
        (item) =>
            item.predicted_days_until_stockout !== null &&
            item.predicted_days_until_stockout <= 7,
    ),
);

const atRiskItems = computed(() =>
    props.summary.items.filter(
        (item) =>
            item.predicted_days_until_stockout !== null &&
            item.predicted_days_until_stockout > 7 &&
            item.predicted_days_until_stockout <= 14,
    ),
);

const filteredItems = computed(() => {
    if (activeFilter.value === 'urgent') {
        return urgentItems.value;
    }

    if (activeFilter.value === 'at_risk') {
        return atRiskItems.value;
    }

    return props.summary.items;
});

function formatDate(value: string | null): string {
    if (!value) {
        return 'Not available';
    }

    return formatDisplayDate(value, 'Not available');
}

function formatDateTime(value: string | null): string {
    if (!value) {
        return 'Not yet';
    }

    return new Date(value).toLocaleString('en-PH', {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

function formatConfidence(score: number | null | undefined): string {
    return score === null || score === undefined ? '—' : `${score.toFixed(0)}%`;
}

function bufferPercentage(onHand: number, reorderPoint: number): number {
    if (reorderPoint <= 0) {
        return onHand > 0 ? 100 : 0;
    }

    return Math.min(
        100,
        Math.max(0, Math.round((onHand / reorderPoint) * 100)),
    );
}

function bufferBarColor(days: number | null): string {
    if (days === null) {
        return 'bg-muted-foreground';
    }

    if (days <= 7) {
        return 'bg-status-danger';
    }

    if (days <= 14) {
        return 'bg-status-warning';
    }

    return 'bg-status-success';
}

function daysLeftTone(days: number): string {
    if (days <= 7) {
        return 'border-status-danger/30 bg-status-danger/10 text-status-danger';
    }

    if (days <= 14) {
        return 'border-status-warning/30 bg-status-warning/10 text-status-warning';
    }

    return 'border-status-success/30 bg-status-success/10 text-status-success';
}

function confidenceTier(score: number | null): {
    label: string;
    colorClass: string;
    badgeClass: string;
} {
    if (score === null || score === undefined) {
        return {
            label: 'Not available',
            colorClass: 'text-muted-foreground',
            badgeClass: 'border-border bg-muted text-muted-foreground',
        };
    }

    if (score >= 80) {
        return {
            label: 'High',
            colorClass: 'text-status-success',
            badgeClass:
                'border-status-success/30 bg-status-success/10 text-status-success',
        };
    }

    if (score >= 60) {
        return {
            label: 'Moderate',
            colorClass: 'text-status-info',
            badgeClass:
                'border-status-info/30 bg-status-info/10 text-status-info',
        };
    }

    return {
        label: 'Low',
        colorClass: 'text-status-warning',
        badgeClass:
            'border-status-warning/30 bg-status-warning/10 text-status-warning',
    };
}
</script>

<template>
    <section
        class="prism-surface min-w-0 overflow-hidden rounded-xl border border-border"
        aria-labelledby="demand-intelligence-title"
    >
        <header class="border-b border-border bg-muted/25 p-4 sm:px-6 sm:py-5">
            <div
                class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between"
            >
                <div class="min-w-0 space-y-1.5">
                    <div
                        class="inline-flex items-center gap-2 text-xs font-semibold text-brand-gold"
                    >
                        <Radar aria-hidden="true" class="size-3.5" />
                        <span>Restocking outlook</span>
                    </div>
                    <h2
                        id="demand-intelligence-title"
                        class="font-display text-2xl font-normal tracking-tight text-foreground"
                    >
                        Usage and stock forecast
                    </h2>
                    <p
                        class="max-w-2xl text-sm leading-relaxed text-muted-foreground"
                    >
                        See how quickly supplies are used so you can reorder
                        before they run out.
                    </p>
                </div>

                <div
                    class="flex min-w-0 flex-wrap items-center gap-2 text-xs xl:shrink-0 xl:justify-end"
                >
                    <div
                        class="inline-flex max-w-full items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-muted-foreground"
                    >
                        <Calendar
                            aria-hidden="true"
                            class="size-3.5 shrink-0 text-primary"
                        />
                        <div class="min-w-0">
                            <span class="font-medium text-muted-foreground">
                                Forecast date:
                            </span>
                            <span
                                class="font-semibold text-foreground tabular-nums"
                            >
                                {{ formatDate(summary.forecast_date) }}
                            </span>
                        </div>
                    </div>
                    <div
                        class="inline-flex max-w-full items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-muted-foreground"
                    >
                        <Clock
                            aria-hidden="true"
                            class="size-3.5 shrink-0 text-primary"
                        />
                        <div class="min-w-0">
                            <span class="font-medium text-muted-foreground">
                                Last updated:
                            </span>
                            <span
                                class="font-semibold text-foreground tabular-nums"
                            >
                                {{ formatDateTime(summary.last_generated_at) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- Summary cards -->
        <div
            class="grid grid-cols-1 gap-4 border-b border-border p-4 sm:p-6 lg:grid-cols-3"
        >
            <div
                class="min-w-0 rounded-xl border p-4 transition-colors duration-200"
                :class="
                    summary.urgent_count > 0
                        ? 'border-destructive/35 bg-destructive/[0.05]'
                        : 'border-border bg-background/50'
                "
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="min-w-0 text-sm font-medium"
                        :class="
                            summary.urgent_count > 0
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                    >
                        Urgent
                    </span>
                    <div
                        class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-border bg-card"
                        :class="
                            summary.urgent_count > 0
                                ? 'text-destructive'
                                : 'text-muted-foreground'
                        "
                    >
                        <AlertTriangle aria-hidden="true" class="size-4" />
                    </div>
                </div>
                <div
                    class="mt-3 font-display text-[2rem] leading-none font-normal tracking-tight tabular-nums"
                    :class="
                        summary.urgent_count > 0
                            ? 'text-destructive'
                            : 'text-foreground'
                    "
                >
                    {{ summary.urgent_count }}
                </div>
                <p class="mt-2 text-xs leading-relaxed text-muted-foreground">
                    Supplies expected to run out within
                    <strong class="font-semibold text-foreground">7 days</strong
                    >. Order these now.
                </p>
            </div>

            <div
                class="min-w-0 rounded-xl border p-4 transition-colors duration-200"
                :class="
                    summary.at_risk_count > 0
                        ? 'border-brand-gold/35 bg-brand-gold/[0.06]'
                        : 'border-border bg-background/50'
                "
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="min-w-0 text-sm font-medium"
                        :class="
                            summary.at_risk_count > 0
                                ? 'text-brand-gold'
                                : 'text-muted-foreground'
                        "
                    >
                        At risk
                    </span>
                    <div
                        class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-border bg-card"
                        :class="
                            summary.at_risk_count > 0
                                ? 'text-brand-gold'
                                : 'text-muted-foreground'
                        "
                    >
                        <TrendingUp aria-hidden="true" class="size-4" />
                    </div>
                </div>
                <div
                    class="mt-3 font-display text-[2rem] leading-none font-normal tracking-tight tabular-nums"
                    :class="
                        summary.at_risk_count > 0
                            ? 'text-brand-gold'
                            : 'text-foreground'
                    "
                >
                    {{ summary.at_risk_count }}
                </div>
                <p class="mt-2 text-xs leading-relaxed text-muted-foreground">
                    Supplies expected to run out in
                    <strong class="font-semibold text-foreground"
                        >8 to 14 days</strong
                    >. Plan your next order.
                </p>
            </div>

            <div
                class="min-w-0 rounded-xl border border-border bg-background/50 p-4 transition-colors duration-200"
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="min-w-0 text-sm font-medium text-muted-foreground"
                    >
                        Average confidence
                    </span>
                    <div
                        class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-primary"
                    >
                        <Gauge aria-hidden="true" class="size-4" />
                    </div>
                </div>
                <div
                    class="mt-3 flex flex-wrap items-baseline gap-x-2 gap-y-1 font-display text-[2rem] leading-none font-normal tracking-tight text-foreground tabular-nums"
                >
                    <span>{{
                        formatConfidence(summary.average_confidence)
                    }}</span>
                    <span
                        class="font-sans text-xs font-medium text-muted-foreground"
                    >
                        {{ confidenceTier(summary.average_confidence).label }}
                    </span>
                </div>
                <div
                    class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-muted"
                >
                    <div
                        class="h-full rounded-full bg-primary transition-[width] duration-500"
                        :style="{
                            width: `${Math.min(100, Math.max(0, summary.average_confidence ?? 0))}%`,
                        }"
                    />
                </div>
                <p class="mt-2 text-xs leading-relaxed text-muted-foreground">
                    How reliable the forecasts are across all supplies.
                </p>
            </div>
        </div>

        <div
            v-if="summary.urgent_count > 0"
            role="alert"
            class="flex flex-col gap-2 border-b border-status-danger/25 bg-status-danger/10 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6"
        >
            <div
                class="flex min-w-0 items-center gap-2.5 text-sm text-foreground"
            >
                <AlertCircle
                    aria-hidden="true"
                    class="size-4.5 shrink-0 text-status-danger"
                />
                <span>
                    <strong class="font-semibold tabular-nums"
                        >{{ summary.urgent_count }}
                        {{
                            summary.urgent_count === 1 ? 'supply' : 'supplies'
                        }}</strong
                    >
                    may run out within 7 days.
                </span>
            </div>
            <button
                type="button"
                class="inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-1 self-start rounded-lg text-sm font-semibold text-foreground underline underline-offset-4 hover:text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8 sm:self-auto"
                @click="activeFilter = 'urgent'"
            >
                <span>Show urgent supplies</span>
                <ArrowUpRight aria-hidden="true" class="size-3.5" />
            </button>
        </div>

        <div class="p-4 sm:p-6">
            <div
                class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <div class="prism-icon-box">
                        <ListOrdered aria-hidden="true" class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="prism-section-title">
                            Supplies to restock next
                        </h3>
                        <p class="text-sm text-muted-foreground">
                            Supplies with the fewest days of stock left appear
                            first.
                        </p>
                    </div>
                </div>

                <div
                    v-if="summary.items.length > 0"
                    class="flex min-w-0 flex-wrap items-center gap-1 rounded-lg border border-border bg-muted/40 p-1 text-xs lg:shrink-0"
                    role="tablist"
                    aria-label="Filter supplies to restock"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeFilter === 'all'"
                        class="min-h-11 flex-auto cursor-pointer rounded-md px-2.5 py-1 font-medium whitespace-nowrap tabular-nums transition-[background-color,color,box-shadow] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8"
                        :class="
                            activeFilter === 'all'
                                ? 'bg-card font-semibold text-foreground shadow-2xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="activeFilter = 'all'"
                    >
                        All ({{ summary.items.length }})
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeFilter === 'urgent'"
                        class="min-h-11 flex-auto cursor-pointer rounded-md px-2.5 py-1 font-medium whitespace-nowrap tabular-nums transition-[background-color,color,box-shadow] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8"
                        :class="
                            activeFilter === 'urgent'
                                ? 'bg-card font-semibold text-status-danger shadow-2xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="activeFilter = 'urgent'"
                    >
                        Urgent ({{ urgentItems.length }})
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeFilter === 'at_risk'"
                        class="min-h-11 flex-auto cursor-pointer rounded-md px-2.5 py-1 font-medium whitespace-nowrap tabular-nums transition-[background-color,color,box-shadow] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8"
                        :class="
                            activeFilter === 'at_risk'
                                ? 'bg-card font-semibold text-status-warning shadow-2xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="activeFilter = 'at_risk'"
                    >
                        At risk ({{ atRiskItems.length }})
                    </button>
                </div>
            </div>

            <div
                v-if="summary.items.length === 0"
                class="rounded-xl border border-dashed border-border bg-background/50 px-4 py-10 text-center sm:px-6"
            >
                <div class="prism-icon-box mx-auto mb-3">
                    <CalendarClock aria-hidden="true" class="size-5" />
                </div>
                <h4 class="font-display text-lg font-normal text-foreground">
                    No forecasts yet
                </h4>
                <p
                    class="mx-auto mt-1.5 max-w-md text-sm text-muted-foreground"
                >
                    PRISM updates forecasts every night. Check back after the
                    next update to see which supplies need restocking.
                </p>
            </div>

            <div
                v-else-if="filteredItems.length === 0"
                class="rounded-xl border border-dashed border-border px-4 py-8 text-center sm:px-6"
            >
                <PackageSearch
                    aria-hidden="true"
                    class="mx-auto mb-2 size-8 text-muted-foreground"
                />
                <p class="text-sm font-semibold text-foreground">
                    No matching supplies
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        activeFilter === 'urgent'
                            ? 'No supplies in this list are urgent.'
                            : 'No supplies in this list are at risk.'
                    }}
                    Clear your filters to see all of them.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="mt-3"
                    @click="activeFilter = 'all'"
                >
                    Clear filters
                </Button>
            </div>

            <div
                v-else
                class="prism-scroll-area scrollbar-thin grid grid-cols-1 gap-4 pr-1.5"
            >
                <article
                    v-for="item in filteredItems"
                    :key="item.product_id"
                    class="group prism-surface-interactive relative min-w-0 rounded-xl border p-3 sm:p-4"
                    :class="
                        item.predicted_days_until_stockout !== null &&
                        item.predicted_days_until_stockout <= 7
                            ? 'border-status-danger/30 hover:border-status-danger/50'
                            : item.predicted_days_until_stockout !== null &&
                                item.predicted_days_until_stockout <= 14
                              ? 'border-status-warning/30 hover:border-status-warning/50'
                              : 'border-border hover:border-primary/35'
                    "
                >
                    <div
                        class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between"
                    >
                        <div class="min-w-0 flex-1 space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <h4
                                    class="max-w-full min-w-0 font-semibold wrap-break-word text-foreground"
                                >
                                    {{ item.product_name }}
                                </h4>
                                <span
                                    class="inline-block max-w-full min-w-0 truncate rounded-md border border-border bg-muted/50 px-2 py-0.5 font-mono text-xs font-medium text-foreground"
                                    :title="`Product code: ${item.sku}`"
                                >
                                    {{ item.sku }}
                                </span>
                                <span
                                    v-if="
                                        item.predicted_days_until_stockout !==
                                        null
                                    "
                                    class="prism-pill"
                                    :class="
                                        daysLeftTone(
                                            item.predicted_days_until_stockout,
                                        )
                                    "
                                >
                                    <span
                                        class="size-1.5 rounded-full bg-current"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {{
                                            item.predicted_days_until_stockout <=
                                            0
                                                ? 'Less than 1 day left'
                                                : `${item.predicted_days_until_stockout} day${item.predicted_days_until_stockout === 1 ? '' : 's'} left`
                                        }}
                                    </span>
                                </span>
                            </div>

                            <div
                                class="grid grid-cols-2 gap-2 text-xs sm:grid-cols-4 sm:gap-3"
                            >
                                <div
                                    class="min-w-0 rounded-lg border border-border bg-muted/30 p-2.5"
                                >
                                    <span class="text-muted-foreground">
                                        In stock
                                    </span>
                                    <div
                                        class="mt-0.5 font-display text-lg font-semibold wrap-break-word text-foreground tabular-nums"
                                    >
                                        {{ item.current_on_hand_qty }}
                                    </div>
                                    <div
                                        class="mt-1 h-1 w-full overflow-hidden rounded-full bg-border"
                                    >
                                        <div
                                            class="h-full rounded-full transition-all duration-300"
                                            :class="
                                                bufferBarColor(
                                                    item.predicted_days_until_stockout,
                                                )
                                            "
                                            :style="{
                                                width: `${bufferPercentage(item.current_on_hand_qty, item.reorder_point_qty)}%`,
                                            }"
                                        />
                                    </div>
                                </div>

                                <div
                                    class="min-w-0 rounded-lg border border-border bg-muted/30 p-2.5"
                                >
                                    <span class="text-muted-foreground">
                                        Reorder level
                                    </span>
                                    <div
                                        class="mt-0.5 font-display text-lg font-semibold wrap-break-word text-foreground tabular-nums"
                                    >
                                        {{ item.reorder_point_qty }}
                                    </div>
                                </div>

                                <div
                                    class="min-w-0 rounded-lg border border-border bg-muted/30 p-2.5"
                                >
                                    <span class="text-muted-foreground">
                                        Daily usage
                                    </span>
                                    <div
                                        class="mt-0.5 font-display text-lg font-semibold wrap-break-word text-foreground tabular-nums"
                                    >
                                        {{
                                            item.predicted_daily_consumption.toFixed(
                                                2,
                                            )
                                        }}
                                    </div>
                                    <span class="text-muted-foreground">
                                        units a day
                                    </span>
                                </div>

                                <div
                                    class="min-w-0 rounded-lg border border-border bg-muted/30 p-2.5"
                                >
                                    <span class="text-muted-foreground">
                                        Confidence
                                    </span>
                                    <div class="my-0.5">
                                        <span
                                            class="prism-pill"
                                            :class="
                                                confidenceTier(
                                                    item.confidence_score,
                                                ).badgeClass
                                            "
                                        >
                                            {{
                                                formatConfidence(
                                                    item.confidence_score,
                                                )
                                            }}
                                        </span>
                                    </div>
                                    <span class="text-muted-foreground">
                                        {{
                                            confidenceTier(
                                                item.confidence_score,
                                            ).label
                                        }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div
                            class="flex min-w-0 flex-col gap-3 rounded-lg border border-border bg-muted/30 p-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:p-4 xl:w-64 xl:shrink-0 xl:flex-col xl:flex-nowrap xl:items-stretch"
                        >
                            <div class="min-w-0">
                                <div class="text-xs text-muted-foreground">
                                    Quantity to order
                                </div>
                                <div
                                    class="mt-0.5 flex flex-wrap items-baseline gap-1"
                                >
                                    <span
                                        class="font-display text-2xl font-semibold text-foreground tabular-nums"
                                    >
                                        {{ item.recommended_reorder_qty }}
                                    </span>
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{
                                            item.recommended_reorder_qty === 1
                                                ? 'unit'
                                                : 'units'
                                        }}</span
                                    >
                                </div>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{
                                        item.predicted_stockout_date
                                            ? `May run out on ${formatDate(item.predicted_stockout_date)}`
                                            : 'No estimate for when stock runs out'
                                    }}
                                </p>
                            </div>

                            <div
                                class="prism-actions xl:flex-col xl:items-stretch"
                            >
                                <Button
                                    v-if="item.recommended_reorder_qty > 0"
                                    size="sm"
                                    as-child
                                >
                                    <Link
                                        :href="
                                            purchaseOrdersCreate({
                                                query: {
                                                    product_id: item.product_id,
                                                    qty: item.recommended_reorder_qty,
                                                },
                                            })
                                        "
                                    >
                                        <span>New purchase order</span>
                                        <ArrowUpRight
                                            aria-hidden="true"
                                            class="size-3.5"
                                        />
                                    </Link>
                                </Button>

                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="productsShow(item.product_id)">
                                        <Eye
                                            aria-hidden="true"
                                            class="size-3.5"
                                        />
                                        <span>View details</span>
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </section>
</template>
