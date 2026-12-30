<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Boxes,
    CalendarClock,
    CheckCircle2,
    FileSpreadsheet,
    FileText,
    PackageSearch,
    RotateCcw,
    Search,
    SlidersHorizontal,
    TrendingUp,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
    expirations as reportExpirations,
    forecasting as reportForecasting,
    optimization as reportOptimization,
} from '@/actions/App/Http/Controllers/Inventory/InventoryReportController';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import ForecastWidget from '@/components/inventory/ForecastWidget.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDisplayDate } from '@/lib/dateFormatting';
import { shouldApplyDebouncedVisit } from '@/lib/inertiaNavigation';
import { statusLabel } from '@/lib/statusLabels';
import {
    index as forecastingIndex,
    show as forecastingShow,
} from '@/routes/inventory/forecasting';
import { create as purchaseOrdersCreate } from '@/routes/inventory/purchase-orders';

type ForecastSnapshotRow = {
    forecast_method: string;
    current_on_hand_qty: number;
    predicted_daily_consumption: number;
    predicted_days_until_stockout: number | null;
    predicted_stockout_date: string | null;
    recommended_reorder_qty: number;
    confidence_score: number | null;
    forecast_date: string | null;
};

type ProductRow = {
    id: number;
    sku: string;
    name: string;
    on_hand_qty: number;
    profile_method: string | null;
    snapshot: ForecastSnapshotRow | null;
};

type PaginationLink = { url: string | null; label: string; active: boolean };

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    total?: number;
};

type MethodOption = {
    value: string;
    label: string;
};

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

type AbcItem = {
    product_id: number;
    product_name: string;
    sku: string;
    unit_price: number;
    annual_consumption: number;
    annual_value: number;
    cumulative_value: number;
    cumulative_percentage: number;
    classification: string;
};

type AbcSummary = {
    total_products: number;
    total_annual_value: number;
    class_a_count: number;
    class_b_count: number;
    class_c_count: number;
    class_a_value: number;
    class_b_value: number;
    class_c_value: number;
    class_a_percentage: number;
    class_b_percentage: number;
    class_c_percentage: number;
};

type ExpiringLotRow = {
    id: number;
    reference_no: string;
    product_id: number;
    sku: string;
    product_name: string;
    qty_remaining: number;
    received_at: string;
    expires_at: string;
    days_until_expiry: number;
    status: string;
};

const props = defineProps<{
    filters: {
        search: string;
        urgency: string;
        method: string;
        min_confidence: number | null;
    };
    forecastSummary: {
        forecast_date: string | null;
        last_generated_at: string | null;
        urgent_count: number;
        at_risk_count: number;
        average_confidence: number | null;
        items: ForecastItem[];
    };
    methodOptions: MethodOption[];
    products: Paginated<ProductRow>;
    optimization?: {
        items: AbcItem[];
        summary: AbcSummary;
    } | null;
    expiringLots?: ExpiringLotRow[] | null;
}>();

defineOptions({
    name: 'InventoryForecastingIndexPage',
    inheritAttrs: false,
    layout: {
        breadcrumbs: [{ title: 'Forecasting', href: forecastingIndex() }],
    },
});

const activeTab = ref<'forecast' | 'optimization' | 'expirations'>('forecast');

// Forecast filters
const search = ref(props.filters.search ?? '');
const urgency = ref(props.filters.urgency ?? '');
const method = ref(props.filters.method ?? '');
const minConfidence = ref(
    props.filters.min_confidence !== null
        ? String(props.filters.min_confidence)
        : '',
);

// Optimization filters
const optimizationSearch = ref('');
const optimizationClass = ref('');

// Expiration filters
const expiringSearch = ref('');
const expiringStatus = ref('');

const hasActiveForecastFilters = computed(
    () =>
        search.value.trim() !== '' ||
        urgency.value !== '' ||
        method.value !== '' ||
        minConfidence.value !== '',
);

function resetForecastFilters(): void {
    search.value = '';
    urgency.value = '';
    method.value = '';
    minConfidence.value = '';
}

let refreshTimer: number | undefined;

watch([search, urgency, method, minConfidence], () => {
    window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => {
        if (!shouldApplyDebouncedVisit('/inventory/forecasting')) {
            return;
        }

        router.get(
            forecastingIndex().url,
            {
                search: search.value || undefined,
                urgency: urgency.value || undefined,
                method: method.value || undefined,
                min_confidence:
                    minConfidence.value === ''
                        ? undefined
                        : Number(minConfidence.value),
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }, 250);
});

onBeforeUnmount(() => {
    window.clearTimeout(refreshTimer);
});

const methodLabels: Record<string, string> = {
    moving_average: 'Simple average',
    exponential_smoothing: 'Recent trend',
    seasonal: 'Weekly pattern',
};

const priorityLabels: Record<string, string> = {
    A: 'High priority',
    B: 'Medium priority',
    C: 'Low priority',
};

const expiryLabels: Record<string, string> = {
    expired: 'Expired',
    critical: 'Expiring soon',
    warning: 'Use soon',
    healthy: 'Not urgent',
};

const neutralTone = 'border-border bg-muted text-muted-foreground';
const dangerTone =
    'border-status-danger/30 bg-status-danger/10 text-status-danger';
const warningTone =
    'border-status-warning/30 bg-status-warning/10 text-status-warning';
const successTone =
    'border-status-success/30 bg-status-success/10 text-status-success';
const infoTone = 'border-status-info/30 bg-status-info/10 text-status-info';

function methodLabel(value: string | null | undefined): string {
    if (!value) {
        return 'Default';
    }

    return (
        methodLabels[value] ??
        props.methodOptions.find((option) => option.value === value)?.label ??
        statusLabel(value)
    );
}

function priorityLabel(classification: string): string {
    return priorityLabels[classification] ?? classification;
}

function expiryLabel(status: string): string {
    return expiryLabels[status] ?? statusLabel(status);
}

function daysLabel(days: number): string {
    return `${days} ${days === 1 ? 'day' : 'days'}`;
}

function expiryCountdown(days: number): string {
    if (days < 0) {
        return `${daysLabel(Math.abs(days))} ago`;
    }

    return days === 0 ? 'Today' : daysLabel(days);
}

function confidenceLabel(score: number | null | undefined): string {
    return score === null || score === undefined ? '—' : `${score.toFixed(0)}%`;
}

function riskClass(days: number | null): string {
    if (days === null) {
        return neutralTone;
    }

    if (days <= 7) {
        return dangerTone;
    }

    if (days <= 14) {
        return warningTone;
    }

    return successTone;
}

function riskRowClass(days: number | null): string {
    if (days === null) {
        return 'hover:bg-muted/40';
    }

    if (days <= 7) {
        return 'hover:bg-status-danger/5';
    }

    if (days <= 14) {
        return 'hover:bg-status-warning/5';
    }

    return 'hover:bg-status-success/5';
}

function confidenceClass(score: number | null | undefined): string {
    if (score === null || score === undefined) {
        return neutralTone;
    }

    if (score >= 80) {
        return successTone;
    }

    if (score >= 60) {
        return infoTone;
    }

    return warningTone;
}

function abcBadgeClass(classification: string): string {
    if (classification === 'A') {
        return 'border-primary/30 bg-primary/10 text-primary';
    }

    if (classification === 'B') {
        return infoTone;
    }

    return neutralTone;
}

function expiryTone(status: string): string {
    if (status === 'expired') {
        return 'border-destructive bg-destructive text-destructive-foreground';
    }

    if (status === 'critical') {
        return dangerTone;
    }

    if (status === 'warning') {
        return warningTone;
    }

    return successTone;
}

const hasActiveOptimizationFilters = computed(
    () => optimizationSearch.value !== '' || optimizationClass.value !== '',
);

const hasActiveExpiringFilters = computed(
    () => expiringSearch.value !== '' || expiringStatus.value !== '',
);

function resetOptimizationFilters(): void {
    optimizationSearch.value = '';
    optimizationClass.value = '';
}

function resetExpiringFilters(): void {
    expiringSearch.value = '';
    expiringStatus.value = '';
}

const filteredOptimizationItems = computed(() => {
    if (!props.optimization?.items) {
        return [];
    }

    return props.optimization.items.filter((item) => {
        const matchesSearch =
            !optimizationSearch.value ||
            item.sku
                .toLowerCase()
                .includes(optimizationSearch.value.toLowerCase()) ||
            item.product_name
                .toLowerCase()
                .includes(optimizationSearch.value.toLowerCase());

        const matchesClass =
            !optimizationClass.value ||
            item.classification === optimizationClass.value;

        return matchesSearch && matchesClass;
    });
});

const filteredExpiringLots = computed(() => {
    if (!props.expiringLots) {
        return [];
    }

    return props.expiringLots.filter((lot) => {
        const matchesSearch =
            !expiringSearch.value ||
            lot.reference_no
                .toLowerCase()
                .includes(expiringSearch.value.toLowerCase()) ||
            lot.sku
                .toLowerCase()
                .includes(expiringSearch.value.toLowerCase()) ||
            lot.product_name
                .toLowerCase()
                .includes(expiringSearch.value.toLowerCase());

        const matchesStatus =
            !expiringStatus.value || lot.status === expiringStatus.value;

        return matchesSearch && matchesStatus;
    });
});
</script>

<template>
    <Head title="Forecasting" />

    <div class="prism-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Forecasting"
                description="See which supplies may run out, decide what to restock first, and check stock that is about to expire."
            />

            <div class="prism-actions">
                <Button variant="outline" as-child>
                    <a :href="reportForecasting.url('csv')">
                        <FileSpreadsheet
                            aria-hidden="true"
                            class="size-4 text-muted-foreground"
                        />
                        Forecast CSV
                    </a>
                </Button>
                <Button variant="outline" as-child>
                    <a :href="reportForecasting.url('pdf')">
                        <FileText
                            aria-hidden="true"
                            class="size-4 text-primary"
                        />
                        Forecast PDF
                    </a>
                </Button>
                <Button variant="outline" as-child>
                    <a :href="reportOptimization.url('csv')">
                        <FileSpreadsheet
                            aria-hidden="true"
                            class="size-4 text-muted-foreground"
                        />
                        Priorities CSV
                    </a>
                </Button>
                <Button variant="outline" as-child>
                    <a :href="reportOptimization.url('pdf')">
                        <FileText
                            aria-hidden="true"
                            class="size-4 text-primary"
                        />
                        Priorities PDF
                    </a>
                </Button>
                <Button variant="outline" as-child>
                    <a :href="reportExpirations.url('csv')">
                        <FileSpreadsheet
                            aria-hidden="true"
                            class="size-4 text-muted-foreground"
                        />
                        Expiry CSV
                    </a>
                </Button>
                <Button variant="outline" as-child>
                    <a :href="reportExpirations.url('pdf')">
                        <FileText
                            aria-hidden="true"
                            class="size-4 text-primary"
                        />
                        Expiry PDF
                    </a>
                </Button>
            </div>
        </div>

        <!-- Navigation tabs -->
        <div
            class="flex min-w-0 flex-col gap-2 border-b border-border pb-3 sm:flex-row sm:flex-wrap"
            role="tablist"
            aria-label="Forecasting views"
        >
            <button
                id="forecast-tab"
                type="button"
                role="tab"
                :aria-selected="activeTab === 'forecast'"
                aria-controls="forecast-panel"
                @click="activeTab = 'forecast'"
                class="flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-2 rounded-lg border px-4 py-2 text-center text-sm font-semibold transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background sm:flex-1"
                :class="
                    activeTab === 'forecast'
                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                        : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                "
            >
                <TrendingUp aria-hidden="true" class="size-4 shrink-0" />
                Usage forecast
                <span
                    class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap tabular-nums"
                    :class="
                        activeTab === 'forecast'
                            ? 'bg-primary-foreground/15 text-primary-foreground'
                            : 'bg-muted text-muted-foreground'
                    "
                >
                    {{ products.total ?? products.data.length }}
                </span>
            </button>

            <button
                id="optimization-tab"
                type="button"
                role="tab"
                :aria-selected="activeTab === 'optimization'"
                aria-controls="optimization-panel"
                @click="activeTab = 'optimization'"
                class="flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-2 rounded-lg border px-4 py-2 text-center text-sm font-semibold transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background sm:flex-1"
                :class="
                    activeTab === 'optimization'
                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                        : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                "
            >
                <Boxes aria-hidden="true" class="size-4 shrink-0" />
                Restocking priorities
                <span
                    v-if="optimization?.summary"
                    class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap tabular-nums"
                    :class="
                        activeTab === 'optimization'
                            ? 'bg-primary-foreground/15 text-primary-foreground'
                            : 'bg-muted text-muted-foreground'
                    "
                >
                    {{ optimization.summary.total_products }}
                </span>
            </button>

            <button
                id="expirations-tab"
                type="button"
                role="tab"
                :aria-selected="activeTab === 'expirations'"
                aria-controls="expirations-panel"
                @click="activeTab = 'expirations'"
                class="flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-2 rounded-lg border px-4 py-2 text-center text-sm font-semibold transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background sm:flex-1"
                :class="
                    activeTab === 'expirations'
                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                        : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                "
            >
                <CalendarClock aria-hidden="true" class="size-4 shrink-0" />
                Expiring stock
                <span
                    v-if="expiringLots"
                    class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap tabular-nums"
                    :class="
                        activeTab === 'expirations'
                            ? 'bg-primary-foreground/15 text-primary-foreground'
                            : 'bg-muted text-muted-foreground'
                    "
                >
                    {{ expiringLots.length }}
                </span>
            </button>
        </div>

        <!-- Usage forecast -->
        <div
            v-if="activeTab === 'forecast'"
            id="forecast-panel"
            class="flex min-w-0 flex-col gap-5 sm:gap-6"
            role="tabpanel"
            aria-labelledby="forecast-tab"
        >
            <ForecastWidget :summary="forecastSummary" />

            <section class="prism-panel overflow-hidden">
                <div
                    class="prism-panel-body flex flex-col gap-4 border-b border-border"
                >
                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <div class="prism-icon-box">
                                <PackageSearch
                                    aria-hidden="true"
                                    class="size-5"
                                />
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="prism-section-title">
                                        Supply forecasts
                                    </h2>
                                    <span
                                        v-if="hasActiveForecastFilters"
                                        class="prism-pill border-primary/25 bg-primary/10 text-primary"
                                    >
                                        Filtered
                                    </span>
                                </div>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Filter by urgency, forecast method, or
                                    confidence.
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="hasActiveForecastFilters"
                            class="prism-actions shrink-0"
                        >
                            <Button
                                variant="outline"
                                size="sm"
                                @click="resetForecastFilters"
                            >
                                <RotateCcw aria-hidden="true" class="size-4" />
                                Clear filters
                            </Button>
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1.4fr)_repeat(3,minmax(0,1fr))]"
                    >
                        <div class="relative min-w-0">
                            <Search
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="search"
                                placeholder="Name or product code"
                                aria-label="Search forecasts"
                                class="pl-9"
                            />
                        </div>
                        <select
                            v-model="urgency"
                            class="prism-field rounded-xl"
                            aria-label="Filter by urgency"
                        >
                            <option value="">All urgency levels</option>
                            <option value="urgent">
                                Urgent (7 days or less)
                            </option>
                            <option value="at_risk">At risk (8–14 days)</option>
                            <option value="stable">
                                Stable (over 14 days)
                            </option>
                            <option value="unknown">No estimate</option>
                        </select>
                        <select
                            v-model="method"
                            class="prism-field rounded-xl"
                            aria-label="Filter by forecast method"
                        >
                            <option value="">All methods</option>
                            <option
                                v-for="option in methodOptions"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ methodLabel(option.value) }}
                            </option>
                        </select>
                        <Input
                            v-model="minConfidence"
                            type="number"
                            min="0"
                            max="100"
                            step="1"
                            placeholder="Minimum confidence (%)"
                            aria-label="Minimum confidence (%)"
                            title="Minimum confidence (%)"
                            class="tabular-nums"
                        />
                    </div>
                </div>

                <!-- Mobile cards -->
                <div
                    v-if="products.data.length > 0"
                    class="grid grid-cols-1 gap-3 p-3 sm:p-4 md:hidden"
                    data-testid="forecast-mobile-cards"
                >
                    <div
                        v-for="product in products.data"
                        :key="`mobile-${product.id}`"
                        class="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-background/50 p-4 transition-colors"
                        :class="
                            riskRowClass(
                                product.snapshot
                                    ?.predicted_days_until_stockout ?? null,
                            )
                        "
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div class="min-w-0 flex-1 basis-32">
                                <div class="font-medium wrap-break-word">
                                    {{ product.name }}
                                </div>
                                <div
                                    class="text-xs wrap-break-word text-muted-foreground"
                                >
                                    {{ product.sku }}
                                </div>
                            </div>
                            <span
                                class="prism-pill"
                                :class="
                                    riskClass(
                                        product.snapshot
                                            ?.predicted_days_until_stockout ??
                                            null,
                                    )
                                "
                            >
                                {{
                                    product.snapshot
                                        ?.predicted_days_until_stockout !==
                                        null &&
                                    product.snapshot
                                        ?.predicted_days_until_stockout !==
                                        undefined
                                        ? `${daysLabel(product.snapshot.predicted_days_until_stockout)} left`
                                        : 'No estimate'
                                }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    In stock
                                </div>
                                <div
                                    class="mt-1 font-semibold wrap-break-word tabular-nums"
                                >
                                    {{
                                        product.snapshot?.current_on_hand_qty ??
                                        product.on_hand_qty
                                    }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Quantity to order
                                </div>
                                <div
                                    class="mt-1 font-semibold wrap-break-word tabular-nums"
                                >
                                    {{
                                        product.snapshot
                                            ?.recommended_reorder_qty ?? '—'
                                    }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Daily usage
                                </div>
                                <div
                                    class="mt-1 font-semibold wrap-break-word tabular-nums"
                                >
                                    {{
                                        product.snapshot
                                            ? product.snapshot.predicted_daily_consumption.toFixed(
                                                  2,
                                              )
                                            : '—'
                                    }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Confidence
                                </div>
                                <div
                                    class="prism-pill mt-1"
                                    :class="
                                        confidenceClass(
                                            product.snapshot?.confidence_score,
                                        )
                                    "
                                >
                                    {{
                                        confidenceLabel(
                                            product.snapshot?.confidence_score,
                                        )
                                    }}
                                </div>
                            </div>
                        </div>

                        <div
                            class="flex flex-col gap-3 border-t border-border pt-3"
                        >
                            <span class="text-xs text-muted-foreground">
                                Method:
                                {{
                                    methodLabel(
                                        product.snapshot?.forecast_method ??
                                            product.profile_method,
                                    )
                                }}
                            </span>
                            <div class="prism-actions sm:justify-end">
                                <Button
                                    v-if="
                                        product.snapshot &&
                                        product.snapshot
                                            .recommended_reorder_qty > 0
                                    "
                                    size="sm"
                                    as-child
                                >
                                    <Link
                                        :href="
                                            purchaseOrdersCreate({
                                                query: {
                                                    product_id: product.id,
                                                    qty: product.snapshot
                                                        .recommended_reorder_qty,
                                                },
                                            })
                                        "
                                    >
                                        New purchase order
                                    </Link>
                                </Button>
                                <Button variant="outline" size="sm" as-child>
                                    <Link :href="forecastingShow(product.id)">
                                        View details
                                        <ArrowUpRight
                                            aria-hidden="true"
                                            class="size-3.5"
                                        />
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    v-else
                    class="px-4 py-10 text-center text-sm text-muted-foreground md:hidden"
                >
                    <p class="font-semibold text-foreground">
                        {{
                            hasActiveForecastFilters
                                ? 'No matching forecasts'
                                : 'No forecasts yet'
                        }}
                    </p>
                    <p class="mt-1">
                        {{
                            hasActiveForecastFilters
                                ? 'Try a different search or clear your filters.'
                                : 'Add a supply product to start seeing forecasts here.'
                        }}
                    </p>
                </div>

                <!-- Desktop table -->
                <div class="prism-table-scroll hidden md:block">
                    <table
                        class="w-full text-left text-sm"
                        :class="{ 'min-w-[1000px]': products.data.length > 0 }"
                    >
                        <thead class="border-b border-border">
                            <tr>
                                <th class="px-3 py-3">Product</th>
                                <th
                                    class="px-3 py-3 text-right whitespace-normal"
                                >
                                    In stock
                                </th>
                                <th
                                    class="px-3 py-3 text-right whitespace-normal"
                                >
                                    Daily usage
                                </th>
                                <th
                                    class="px-3 py-3 text-right whitespace-normal"
                                >
                                    Days of stock left
                                </th>
                                <th
                                    class="px-3 py-3 text-right whitespace-normal"
                                >
                                    Quantity to order
                                </th>
                                <th
                                    class="px-3 py-3 text-right whitespace-normal"
                                >
                                    Confidence
                                </th>
                                <th class="px-3 py-3">Method</th>
                                <th class="px-3 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="product in products.data"
                                :key="`desktop-${product.id}`"
                                class="transition-colors"
                                :class="
                                    riskRowClass(
                                        product.snapshot
                                            ?.predicted_days_until_stockout ??
                                            null,
                                    )
                                "
                            >
                                <td class="min-w-40 px-3 py-3">
                                    <div
                                        class="font-medium wrap-break-word text-foreground"
                                    >
                                        {{ product.name }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ product.sku }}
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right tabular-nums">
                                    {{
                                        product.snapshot?.current_on_hand_qty ??
                                        product.on_hand_qty
                                    }}
                                </td>
                                <td class="px-3 py-3 text-right tabular-nums">
                                    {{
                                        product.snapshot
                                            ? product.snapshot.predicted_daily_consumption.toFixed(
                                                  2,
                                              )
                                            : '—'
                                    }}
                                </td>
                                <td class="px-3 py-3 text-right">
                                    <span
                                        class="prism-pill"
                                        :class="
                                            riskClass(
                                                product.snapshot
                                                    ?.predicted_days_until_stockout ??
                                                    null,
                                            )
                                        "
                                    >
                                        {{
                                            product.snapshot
                                                ?.predicted_days_until_stockout !==
                                                null &&
                                            product.snapshot
                                                ?.predicted_days_until_stockout !==
                                                undefined
                                                ? daysLabel(
                                                      product.snapshot
                                                          .predicted_days_until_stockout,
                                                  )
                                                : 'No estimate'
                                        }}
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-right">
                                    <span
                                        class="prism-pill"
                                        :class="
                                            product.snapshot
                                                ?.recommended_reorder_qty
                                                ? warningTone
                                                : neutralTone
                                        "
                                    >
                                        {{
                                            product.snapshot
                                                ?.recommended_reorder_qty ?? '—'
                                        }}
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-right">
                                    <span
                                        class="prism-pill"
                                        :class="
                                            confidenceClass(
                                                product.snapshot
                                                    ?.confidence_score,
                                            )
                                        "
                                    >
                                        {{
                                            confidenceLabel(
                                                product.snapshot
                                                    ?.confidence_score,
                                            )
                                        }}
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-muted-foreground">
                                    {{
                                        methodLabel(
                                            product.snapshot?.forecast_method ??
                                                product.profile_method,
                                        )
                                    }}
                                </td>
                                <td class="px-3 py-3 text-right">
                                    <div
                                        class="flex items-center justify-end gap-2"
                                    >
                                        <Button
                                            v-if="
                                                product.snapshot &&
                                                product.snapshot
                                                    .recommended_reorder_qty > 0
                                            "
                                            size="sm"
                                            as-child
                                        >
                                            <Link
                                                :href="
                                                    purchaseOrdersCreate({
                                                        query: {
                                                            product_id:
                                                                product.id,
                                                            qty: product
                                                                .snapshot
                                                                .recommended_reorder_qty,
                                                        },
                                                    })
                                                "
                                            >
                                                New purchase order
                                            </Link>
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            as-child
                                        >
                                            <Link
                                                :href="
                                                    forecastingShow(product.id)
                                                "
                                            >
                                                View details
                                            </Link>
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="products.data.length === 0">
                                <td
                                    colspan="8"
                                    class="px-4 py-12 text-center text-muted-foreground"
                                >
                                    <SlidersHorizontal
                                        aria-hidden="true"
                                        class="mx-auto mb-3 size-8 text-muted-foreground"
                                    />
                                    <p class="font-semibold text-foreground">
                                        {{
                                            hasActiveForecastFilters
                                                ? 'No matching forecasts'
                                                : 'No forecasts yet'
                                        }}
                                    </p>
                                    <p class="mt-1">
                                        {{
                                            hasActiveForecastFilters
                                                ? 'Try a different search or clear your filters.'
                                                : 'Add a supply product to start seeing forecasts here.'
                                        }}
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="products.links.length > 3"
                    class="min-w-0 border-t border-border px-4 py-4 sm:px-6"
                >
                    <AdminPagination
                        :links="products.links"
                        label="Forecast pages"
                    />
                </div>
            </section>
        </div>

        <!-- Restocking priorities -->
        <div
            v-else-if="activeTab === 'optimization'"
            id="optimization-panel"
            class="flex min-w-0 flex-col gap-5 sm:gap-6"
            role="tabpanel"
            aria-labelledby="optimization-tab"
        >
            <div
                v-if="optimization?.summary"
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
            >
                <div class="prism-panel prism-panel-body">
                    <div class="text-sm font-medium text-muted-foreground">
                        Total yearly usage value
                    </div>
                    <div
                        class="mt-2 font-display text-3xl font-semibold wrap-break-word tabular-nums"
                    >
                        ₱{{
                            optimization.summary.total_annual_value.toLocaleString()
                        }}
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">
                        Across
                        <span class="tabular-nums">{{
                            optimization.summary.total_products
                        }}</span>
                        active
                        {{
                            optimization.summary.total_products === 1
                                ? 'supply'
                                : 'supplies'
                        }}
                    </div>
                </div>

                <div class="prism-panel prism-panel-body">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span
                            class="text-sm font-medium text-primary"
                            title="ABC analysis, class A"
                        >
                            High priority
                        </span>
                        <span class="prism-pill" :class="abcBadgeClass('A')">
                            {{ optimization.summary.class_a_percentage }}% of
                            value
                        </span>
                    </div>
                    <div
                        class="mt-2 font-display text-3xl font-semibold text-primary tabular-nums"
                    >
                        {{ optimization.summary.class_a_count }}
                        <span
                            class="font-sans text-xs font-normal text-muted-foreground"
                            >{{
                                optimization.summary.class_a_count === 1
                                    ? 'supply'
                                    : 'supplies'
                            }}</span
                        >
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">
                        <span class="tabular-nums"
                            >₱{{
                                optimization.summary.class_a_value.toLocaleString()
                            }}</span
                        >
                        · Review daily or weekly
                    </div>
                </div>

                <div class="prism-panel prism-panel-body">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span
                            class="text-sm font-medium text-status-info"
                            title="ABC analysis, class B"
                        >
                            Medium priority
                        </span>
                        <span class="prism-pill" :class="abcBadgeClass('B')">
                            {{ optimization.summary.class_b_percentage }}% of
                            value
                        </span>
                    </div>
                    <div
                        class="mt-2 font-display text-3xl font-semibold text-status-info tabular-nums"
                    >
                        {{ optimization.summary.class_b_count }}
                        <span
                            class="font-sans text-xs font-normal text-muted-foreground"
                            >{{
                                optimization.summary.class_b_count === 1
                                    ? 'supply'
                                    : 'supplies'
                            }}</span
                        >
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">
                        <span class="tabular-nums"
                            >₱{{
                                optimization.summary.class_b_value.toLocaleString()
                            }}</span
                        >
                        · Review every two weeks
                    </div>
                </div>

                <div class="prism-panel prism-panel-body">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span
                            class="text-sm font-medium text-muted-foreground"
                            title="ABC analysis, class C"
                        >
                            Low priority
                        </span>
                        <span class="prism-pill" :class="abcBadgeClass('C')">
                            {{ optimization.summary.class_c_percentage }}% of
                            value
                        </span>
                    </div>
                    <div
                        class="mt-2 font-display text-3xl font-semibold tabular-nums"
                    >
                        {{ optimization.summary.class_c_count }}
                        <span
                            class="font-sans text-xs font-normal text-muted-foreground"
                            >{{
                                optimization.summary.class_c_count === 1
                                    ? 'supply'
                                    : 'supplies'
                            }}</span
                        >
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">
                        <span class="tabular-nums"
                            >₱{{
                                optimization.summary.class_c_value.toLocaleString()
                            }}</span
                        >
                        · Restock in bulk from time to time
                    </div>
                </div>
            </div>

            <section class="prism-panel overflow-hidden">
                <div
                    class="prism-panel-body flex flex-col gap-4 border-b border-border xl:flex-row xl:items-center xl:justify-between"
                >
                    <div class="min-w-0">
                        <h2 class="prism-section-title" title="ABC analysis">
                            Supplies ranked by value
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Supplies with the highest yearly usage value need
                            the closest attention.
                        </p>
                    </div>

                    <div class="prism-toolbar xl:shrink-0">
                        <div class="relative w-full min-w-0 sm:w-72">
                            <Search
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="optimizationSearch"
                                placeholder="Name or product code"
                                aria-label="Search restocking priorities"
                                class="pl-9"
                            />
                        </div>
                        <select
                            v-model="optimizationClass"
                            aria-label="Filter by priority"
                            class="prism-field rounded-xl sm:w-44"
                        >
                            <option value="">All priorities</option>
                            <option value="A">High priority</option>
                            <option value="B">Medium priority</option>
                            <option value="C">Low priority</option>
                        </select>
                        <Button
                            v-if="hasActiveOptimizationFilters"
                            variant="outline"
                            @click="resetOptimizationFilters"
                        >
                            Clear filters
                        </Button>
                    </div>
                </div>

                <!-- Mobile cards -->
                <div class="flex flex-col gap-3 p-3 sm:p-4 md:hidden">
                    <div
                        v-for="item in filteredOptimizationItems"
                        :key="`abc-mobile-${item.product_id}`"
                        class="flex min-w-0 flex-col gap-3 rounded-xl border border-border bg-background/50 p-4"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div class="min-w-0 flex-1 basis-32">
                                <div
                                    class="font-medium wrap-break-word text-foreground"
                                >
                                    {{ item.product_name }}
                                </div>
                                <div
                                    class="text-xs wrap-break-word text-muted-foreground"
                                >
                                    {{ item.sku }}
                                </div>
                            </div>
                            <span
                                class="prism-pill"
                                :class="abcBadgeClass(item.classification)"
                                :title="`ABC analysis, class ${item.classification}`"
                            >
                                {{ priorityLabel(item.classification) }}
                            </span>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Unit price
                                </div>
                                <div
                                    class="mt-1 font-semibold wrap-break-word text-foreground tabular-nums"
                                >
                                    ₱{{ item.unit_price.toFixed(2) }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Yearly value
                                </div>
                                <div
                                    class="mt-1 font-semibold wrap-break-word text-foreground tabular-nums"
                                >
                                    ₱{{ item.annual_value.toLocaleString() }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Yearly usage
                                </div>
                                <div
                                    class="mt-1 font-medium wrap-break-word text-foreground tabular-nums"
                                >
                                    {{ item.annual_consumption }}
                                    {{
                                        item.annual_consumption === 1
                                            ? 'unit'
                                            : 'units'
                                    }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div
                                    class="text-xs text-muted-foreground"
                                    title="Share of total value covered by this supply and all supplies ranked above it (cumulative %)"
                                >
                                    Running total
                                </div>
                                <div
                                    class="mt-1 font-medium text-foreground tabular-nums"
                                >
                                    {{ item.cumulative_percentage }}%
                                </div>
                            </div>
                        </div>
                        <div class="prism-actions sm:justify-end">
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="forecastingShow(item.product_id)">
                                    View details
                                    <ArrowUpRight
                                        aria-hidden="true"
                                        class="size-3.5"
                                    />
                                </Link>
                            </Button>
                        </div>
                    </div>
                    <div
                        v-if="filteredOptimizationItems.length === 0"
                        class="py-8 text-center text-sm text-muted-foreground"
                    >
                        <p class="font-semibold text-foreground">
                            {{
                                hasActiveOptimizationFilters
                                    ? 'No matching supplies'
                                    : 'No restocking priorities yet'
                            }}
                        </p>
                        <p class="mt-1">
                            {{
                                hasActiveOptimizationFilters
                                    ? 'Try a different search or clear your filters.'
                                    : 'Add a supply product to see its priority here.'
                            }}
                        </p>
                    </div>
                </div>

                <!-- Desktop table -->
                <div class="prism-table-scroll hidden md:block">
                    <table
                        class="w-full text-left text-sm"
                        :class="{
                            'min-w-[960px]':
                                filteredOptimizationItems.length > 0,
                        }"
                    >
                        <thead class="border-b border-border">
                            <tr>
                                <th class="px-4 py-3">Product</th>
                                <th class="px-4 py-3" title="ABC class">
                                    Priority
                                </th>
                                <th class="px-4 py-3 text-right">Unit price</th>
                                <th class="px-4 py-3 text-right">
                                    Yearly usage
                                </th>
                                <th class="px-4 py-3 text-right">
                                    Yearly value
                                </th>
                                <th
                                    class="px-4 py-3 text-right"
                                    title="Share of total value covered by this supply and all supplies ranked above it (cumulative %)"
                                >
                                    Running total
                                </th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="item in filteredOptimizationItems"
                                :key="`abc-${item.product_id}`"
                                class="hover:bg-muted/40"
                            >
                                <td class="min-w-40 px-4 py-3">
                                    <div
                                        class="font-medium wrap-break-word text-foreground"
                                    >
                                        {{ item.product_name }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ item.sku }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="prism-pill"
                                        :class="
                                            abcBadgeClass(item.classification)
                                        "
                                        :title="`ABC analysis, class ${item.classification}`"
                                    >
                                        {{ priorityLabel(item.classification) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    ₱{{ item.unit_price.toFixed(2) }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ item.annual_consumption }}
                                    {{
                                        item.annual_consumption === 1
                                            ? 'unit'
                                            : 'units'
                                    }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-semibold tabular-nums"
                                >
                                    ₱{{ item.annual_value.toLocaleString() }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right text-muted-foreground tabular-nums"
                                >
                                    {{ item.cumulative_percentage }}%
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="
                                                forecastingShow(item.product_id)
                                            "
                                        >
                                            View details
                                            <ArrowUpRight
                                                aria-hidden="true"
                                                class="size-3.5"
                                            />
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                            <tr v-if="filteredOptimizationItems.length === 0">
                                <td
                                    colspan="7"
                                    class="px-4 py-10 text-center text-muted-foreground"
                                >
                                    <p class="font-semibold text-foreground">
                                        {{
                                            hasActiveOptimizationFilters
                                                ? 'No matching supplies'
                                                : 'No restocking priorities yet'
                                        }}
                                    </p>
                                    <p class="mt-1">
                                        {{
                                            hasActiveOptimizationFilters
                                                ? 'Try a different search or clear your filters.'
                                                : 'Add a supply product to see its priority here.'
                                        }}
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <!-- Expiring stock -->
        <div
            v-else-if="activeTab === 'expirations'"
            id="expirations-panel"
            class="flex min-w-0 flex-col gap-5 sm:gap-6"
            role="tabpanel"
            aria-labelledby="expirations-tab"
        >
            <div
                class="flex min-w-0 items-start gap-3 rounded-xl border border-status-info/25 bg-status-info/10 p-4 text-sm text-foreground"
            >
                <CheckCircle2
                    aria-hidden="true"
                    class="mt-0.5 size-5 shrink-0 text-status-info"
                />
                <div class="min-w-0">
                    <div
                        class="font-semibold"
                        title="First expired, first out (FEFO)"
                    >
                        Stock that expires first is released first
                    </div>
                    <div class="mt-1 text-muted-foreground">
                        When you release supplies for a request, PRISM uses the
                        batch with the earliest expiry date. Expired batches
                        cannot be released.
                    </div>
                </div>
            </div>

            <section class="prism-panel overflow-hidden">
                <div
                    class="prism-panel-body flex flex-col gap-4 border-b border-border xl:flex-row xl:items-center xl:justify-between"
                >
                    <div class="min-w-0">
                        <h2 class="prism-section-title">
                            Batches by expiry date
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Batches that have expired or will expire within 60
                            days.
                        </p>
                    </div>

                    <div class="prism-toolbar xl:shrink-0">
                        <div class="relative w-full min-w-0 sm:w-80">
                            <Search
                                aria-hidden="true"
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                v-model="expiringSearch"
                                placeholder="Search by product or batch number"
                                aria-label="Search expiring stock"
                                title="Search by name, product code, or batch number"
                                class="pl-9"
                            />
                        </div>
                        <select
                            v-model="expiringStatus"
                            aria-label="Filter by status"
                            class="prism-field rounded-xl sm:w-60"
                        >
                            <option value="">All statuses</option>
                            <option value="expired">Expired</option>
                            <option value="critical">
                                Expiring soon (15 days or less)
                            </option>
                            <option value="warning">
                                Use soon (16–30 days)
                            </option>
                            <option value="healthy">
                                Not urgent (over 30 days)
                            </option>
                        </select>
                        <Button
                            v-if="hasActiveExpiringFilters"
                            variant="outline"
                            @click="resetExpiringFilters"
                        >
                            Clear filters
                        </Button>
                    </div>
                </div>

                <!-- Mobile cards -->
                <div class="flex flex-col gap-3 p-3 sm:p-4 md:hidden">
                    <div
                        v-for="lot in filteredExpiringLots"
                        :key="`lot-mobile-${lot.id}`"
                        class="flex min-w-0 flex-col gap-3 rounded-xl border border-border bg-background/50 p-4"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div class="min-w-0 flex-1 basis-32">
                                <div
                                    class="font-mono text-xs font-semibold wrap-break-word text-foreground"
                                >
                                    {{ lot.reference_no }}
                                </div>
                                <div
                                    class="text-sm font-medium wrap-break-word text-foreground"
                                >
                                    {{ lot.product_name }}
                                </div>
                                <div
                                    class="text-xs wrap-break-word text-muted-foreground"
                                >
                                    {{ lot.sku }}
                                </div>
                            </div>
                            <span
                                class="prism-pill"
                                :class="expiryTone(lot.status)"
                            >
                                {{ expiryLabel(lot.status) }}
                            </span>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Quantity left
                                </div>
                                <div
                                    class="mt-1 font-semibold wrap-break-word text-foreground tabular-nums"
                                >
                                    {{ lot.qty_remaining }}
                                    {{
                                        lot.qty_remaining === 1
                                            ? 'unit'
                                            : 'units'
                                    }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Time left
                                </div>
                                <div
                                    class="mt-1 font-semibold tabular-nums"
                                    :class="
                                        lot.days_until_expiry < 0
                                            ? 'text-status-danger'
                                            : 'text-foreground'
                                    "
                                >
                                    {{ expiryCountdown(lot.days_until_expiry) }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Date received
                                </div>
                                <div class="mt-1 text-foreground tabular-nums">
                                    {{ formatDisplayDate(lot.received_at) }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-3"
                            >
                                <div class="text-xs text-muted-foreground">
                                    Expiry date
                                </div>
                                <div
                                    class="mt-1 font-medium text-foreground tabular-nums"
                                >
                                    {{ formatDisplayDate(lot.expires_at) }}
                                </div>
                            </div>
                        </div>
                        <div class="prism-actions sm:justify-end">
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="forecastingShow(lot.product_id)">
                                    View details
                                    <ArrowUpRight
                                        aria-hidden="true"
                                        class="size-3.5"
                                    />
                                </Link>
                            </Button>
                        </div>
                    </div>
                    <div
                        v-if="filteredExpiringLots.length === 0"
                        class="py-8 text-center text-sm text-muted-foreground"
                    >
                        <p class="font-semibold text-foreground">
                            {{
                                hasActiveExpiringFilters
                                    ? 'No matching batches'
                                    : 'No expiring stock'
                            }}
                        </p>
                        <p class="mt-1">
                            {{
                                hasActiveExpiringFilters
                                    ? 'Try a different search or clear your filters.'
                                    : 'Batches with an expiry date in the next 60 days will appear here.'
                            }}
                        </p>
                    </div>
                </div>

                <!-- Desktop table -->
                <div class="prism-table-scroll hidden md:block">
                    <table
                        class="w-full text-left text-sm"
                        :class="{
                            'min-w-[1080px]': filteredExpiringLots.length > 0,
                        }"
                    >
                        <thead class="border-b border-border">
                            <tr>
                                <th class="px-4 py-3">Batch number</th>
                                <th class="px-4 py-3">Product</th>
                                <th class="px-4 py-3 text-right">
                                    Quantity left
                                </th>
                                <th class="px-4 py-3">Date received</th>
                                <th class="px-4 py-3">Expiry date</th>
                                <th class="px-4 py-3 text-right">Time left</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="lot in filteredExpiringLots"
                                :key="`lot-${lot.id}`"
                                class="hover:bg-muted/40"
                            >
                                <td
                                    class="px-4 py-3 font-mono font-medium whitespace-nowrap"
                                >
                                    {{ lot.reference_no }}
                                </td>
                                <td class="min-w-40 px-4 py-3">
                                    <div
                                        class="font-medium wrap-break-word text-foreground"
                                    >
                                        {{ lot.product_name }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ lot.sku }}
                                    </div>
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-semibold whitespace-nowrap tabular-nums"
                                >
                                    {{ lot.qty_remaining }}
                                    {{
                                        lot.qty_remaining === 1
                                            ? 'unit'
                                            : 'units'
                                    }}
                                </td>
                                <td
                                    class="px-4 py-3 whitespace-nowrap text-muted-foreground tabular-nums"
                                >
                                    {{ formatDisplayDate(lot.received_at) }}
                                </td>
                                <td
                                    class="px-4 py-3 font-medium whitespace-nowrap tabular-nums"
                                >
                                    {{ formatDisplayDate(lot.expires_at) }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-medium whitespace-nowrap tabular-nums"
                                    :class="{
                                        'text-status-danger':
                                            lot.days_until_expiry < 0,
                                    }"
                                >
                                    {{ expiryCountdown(lot.days_until_expiry) }}
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="prism-pill"
                                        :class="expiryTone(lot.status)"
                                    >
                                        {{ expiryLabel(lot.status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="
                                                forecastingShow(lot.product_id)
                                            "
                                        >
                                            View details
                                            <ArrowUpRight
                                                aria-hidden="true"
                                                class="size-3.5"
                                            />
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                            <tr v-if="filteredExpiringLots.length === 0">
                                <td
                                    colspan="8"
                                    class="px-4 py-10 text-center text-muted-foreground"
                                >
                                    <p class="font-semibold text-foreground">
                                        {{
                                            hasActiveExpiringFilters
                                                ? 'No matching batches'
                                                : 'No expiring stock'
                                        }}
                                    </p>
                                    <p class="mt-1">
                                        {{
                                            hasActiveExpiringFilters
                                                ? 'Try a different search or clear your filters.'
                                                : 'Batches with an expiry date in the next 60 days will appear here.'
                                        }}
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</template>
