<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    BarChart3,
    Boxes,
    Calculator,
    CheckCircle2,
    ShoppingCart,
} from 'lucide-vue-next';
import ForecastController from '@/actions/App/Http/Controllers/Inventory/ForecastController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ProductForecastPanel from '@/components/inventory/ProductForecastPanel.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { statusLabel } from '@/lib/statusLabels';
import { index as forecastingIndex } from '@/routes/inventory/forecasting';
import { create as purchaseOrdersCreate } from '@/routes/inventory/purchase-orders';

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

type ProductOptimization = {
    product_id: number;
    sku: string;
    name: string;
    on_hand_qty: number;
    abc_classification: 'A' | 'B' | 'C' | string;
    safety_stock: {
        mean_daily_demand: number;
        demand_std_dev: number;
        lead_time_days: number;
        service_level_z: number;
        safety_stock: number;
        reorder_point: number;
        lookback_days: number;
        data_points_count: number;
        non_zero_days_count: number;
    };
    eoq: {
        annual_demand: number;
        unit_price: number;
        ordering_cost: number;
        holding_cost_rate: number;
        holding_cost_per_unit: number;
        eoq: number;
        orders_per_year: number;
        order_cycle_days: number;
        annual_ordering_cost: number;
        annual_holding_cost: number;
        total_annual_inventory_cost: number;
    };
    recommended_batch_order_qty: number;
};

type BacktestMethodMetrics = {
    label: string;
    mae: number;
    rmse: number;
    wape_pct: number | null;
    bias: number;
};

type BacktestResult = {
    has_sufficient_data: boolean;
    evaluation_days: number;
    total_history_days: number;
    non_zero_history_days: number;
    methods: Record<string, BacktestMethodMetrics>;
    recommended_method: string | null;
};

type MethodOption = {
    value: string;
    label: string;
};

const props = defineProps<{
    product: {
        id: number;
        sku: string;
        name: string;
        on_hand_qty: number;
        reorder_threshold: number | null;
    };
    forecast: ProductForecast | null;
    profile: {
        method: string;
        lookback_days: number;
        forecast_horizon_days: number;
        lead_time_days: number;
        safety_stock_days: number;
    };
    optimization?: ProductOptimization | null;
    backtest?: BacktestResult | null;
    confidenceExplanation: string;
    methodOptions: MethodOption[];
}>();

defineOptions({
    name: 'InventoryForecastingShowPage',
    layout: {
        breadcrumbs: [
            { title: 'Forecasting', href: forecastingIndex() },
            { title: 'Details', href: forecastingIndex() },
        ],
    },
});

const form = useForm({
    method: props.profile.method,
    lookback_days: props.profile.lookback_days,
    forecast_horizon_days: props.profile.forecast_horizon_days,
    lead_time_days: props.profile.lead_time_days,
    safety_stock_days: props.profile.safety_stock_days,
});

function submitProfile(): void {
    form.put(
        ForecastController.updateProfile.url({ product: props.product.id }),
        {
            preserveScroll: true,
        },
    );
}

const methodLabels: Record<string, string> = {
    moving_average: 'Simple average',
    exponential_smoothing: 'Recent trend',
    seasonal: 'Weekly pattern',
};

const methodDescriptions: Record<string, string> = {
    moving_average: 'Uses the average daily usage from the last 30 days.',
    exponential_smoothing:
        'Gives more weight to recent usage and follows its trend.',
    seasonal:
        'Follows the pattern for each day of the week. Needs at least 8 weeks of history.',
};

const priorityLabels: Record<string, string> = {
    A: 'High priority',
    B: 'Medium priority',
    C: 'Low priority',
};

const confidenceMessages: Record<string, string> = {
    'The model has limited issuance history for this product. Confidence is capped until more daily consumption data is recorded.':
        'This product has little usage history so far. Confidence will stay low until more supplies are released.',
    'Confidence could not be calculated because no consumption history is available yet.':
        'There is no usage history yet, so confidence cannot be calculated.',
    'Consumption patterns are relatively stable across the lookback window, so the forecast is suitable for replenishment planning.':
        'Usage has been steady, so you can use this forecast to plan restocking.',
    'Demand shows moderate variability. Use this forecast as guidance and review recent issuance trends before finalizing orders.':
        'Usage varies somewhat. Use this forecast as a guide and check recent usage before you place an order.',
    'Demand is highly variable or sparse. Treat the reorder recommendation as directional and validate with the supply team.':
        'Usage is irregular or limited. Treat the suggested quantity as a rough guide and confirm it with the supply team.',
};

function methodLabel(value: string, fallback: string): string {
    return methodLabels[value] ?? statusLabel(fallback);
}

function biasLabel(bias: number): string {
    if (bias > 0) {
        return `+${bias} (too high)`;
    }

    return bias < 0 ? `${bias} (too low)` : '0.00 (balanced)';
}

function biasClass(bias: number): string {
    if (bias > 0) {
        return 'text-status-warning';
    }

    return bias < 0 ? 'text-status-info' : 'text-muted-foreground';
}

function abcBadgeClass(classification: string | undefined): string {
    if (classification === 'A') {
        return 'border-primary/30 bg-primary/10 text-primary';
    }

    if (classification === 'B') {
        return 'border-status-info/30 bg-status-info/10 text-status-info';
    }

    return 'border-border bg-muted text-muted-foreground';
}
</script>

<template>
    <Head :title="`${product.name} forecast`" />

    <div class="prism-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                class="min-w-0 wrap-break-word"
                :title="product.name"
                :description="`Review the usage forecast and restocking suggestions for product ${product.sku}. You have ${product.on_hand_qty} in stock.`"
            />

            <div class="prism-actions">
                <Button
                    v-if="
                        (forecast?.recommended_reorder_qty ?? 0) > 0 ||
                        (optimization?.recommended_batch_order_qty ?? 0) > 0
                    "
                    as-child
                >
                    <Link
                        :href="
                            purchaseOrdersCreate({
                                query: {
                                    product_id: product.id,
                                    qty:
                                        forecast?.recommended_reorder_qty ||
                                        optimization?.recommended_batch_order_qty ||
                                        1,
                                },
                            })
                        "
                    >
                        <ShoppingCart aria-hidden="true" class="size-4" />
                        New purchase order
                    </Link>
                </Button>

                <Button variant="outline" as-child>
                    <Link :href="forecastingIndex()">Back to forecasting</Link>
                </Button>
            </div>
        </div>

        <ProductForecastPanel :forecast="forecast" />

        <!-- Restocking suggestions -->
        <section v-if="optimization" class="prism-panel prism-panel-body">
            <div
                class="mb-4 flex flex-col gap-3 border-b border-border pb-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex min-w-0 items-start gap-3">
                    <div class="prism-icon-box">
                        <Calculator aria-hidden="true" class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <h2 class="prism-section-title">
                            Restocking suggestions
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Suggested stock levels and order size based on past
                            usage and cost.
                        </p>
                    </div>
                </div>

                <div
                    class="prism-pill"
                    :class="abcBadgeClass(optimization.abc_classification)"
                    :title="`ABC analysis, class ${optimization.abc_classification}`"
                >
                    <Boxes aria-hidden="true" class="size-3.5" />
                    {{
                        priorityLabels[optimization.abc_classification] ??
                        optimization.abc_classification
                    }}
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div
                    class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                >
                    <div class="text-sm font-medium text-muted-foreground">
                        Suggested reserve stock
                    </div>
                    <div
                        class="mt-2 font-display text-2xl font-semibold tabular-nums"
                    >
                        {{ optimization.safety_stock.safety_stock }}
                        <span
                            class="font-sans text-xs font-normal text-muted-foreground"
                            >{{
                                optimization.safety_stock.safety_stock === 1
                                    ? 'unit'
                                    : 'units'
                            }}</span
                        >
                    </div>
                    <div
                        class="mt-1 text-xs text-muted-foreground"
                        title="95% service level (Z = 1.65)"
                    >
                        Aims to keep this supply available 95% of the time
                    </div>
                </div>

                <div
                    class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                >
                    <div class="text-sm font-medium text-muted-foreground">
                        Suggested reorder level
                    </div>
                    <div
                        class="mt-2 font-display text-2xl font-semibold tabular-nums"
                    >
                        {{ optimization.safety_stock.reorder_point }}
                        <span
                            class="font-sans text-xs font-normal text-muted-foreground"
                            >{{
                                optimization.safety_stock.reorder_point === 1
                                    ? 'unit'
                                    : 'units'
                            }}</span
                        >
                    </div>
                    <div
                        class="mt-1 text-xs text-muted-foreground tabular-nums"
                        :title="`Standard deviation of daily usage: ${optimization.safety_stock.demand_std_dev}`"
                    >
                        Average daily usage:
                        {{ optimization.safety_stock.mean_daily_demand }}
                        (varies by about
                        {{ optimization.safety_stock.demand_std_dev }})
                    </div>
                </div>

                <div
                    class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                >
                    <div
                        class="text-sm font-medium text-muted-foreground"
                        title="Economic order quantity (EOQ), which balances ordering and storage costs"
                    >
                        Most economical order size
                    </div>
                    <div
                        class="mt-2 font-display text-2xl font-semibold tabular-nums"
                    >
                        {{
                            optimization.eoq.eoq > 0
                                ? optimization.eoq.eoq
                                : '—'
                        }}
                        <span
                            v-if="optimization.eoq.eoq > 0"
                            class="font-sans text-xs font-normal text-muted-foreground"
                            >{{
                                optimization.eoq.eoq === 1 ? 'unit' : 'units'
                            }}</span
                        >
                    </div>
                    <div
                        class="mt-1 text-xs text-muted-foreground tabular-nums"
                    >
                        {{
                            optimization.eoq.orders_per_year > 0
                                ? `${optimization.eoq.orders_per_year} ${optimization.eoq.orders_per_year === 1 ? 'order' : 'orders'} a year, about every ${optimization.eoq.order_cycle_days} ${optimization.eoq.order_cycle_days === 1 ? 'day' : 'days'}`
                                : 'Not enough usage history'
                        }}
                    </div>
                </div>

                <div
                    class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                >
                    <div class="text-sm font-medium text-muted-foreground">
                        Yearly usage
                    </div>
                    <div
                        class="mt-2 font-display text-2xl font-semibold tabular-nums"
                    >
                        {{ optimization.eoq.annual_demand }}
                        <span
                            class="font-sans text-xs font-normal text-muted-foreground"
                            >{{
                                optimization.eoq.annual_demand === 1
                                    ? 'unit'
                                    : 'units'
                            }}</span
                        >
                    </div>
                    <div
                        class="mt-1 text-xs text-muted-foreground tabular-nums"
                    >
                        Storage cost: ₱{{
                            optimization.eoq.holding_cost_per_unit
                        }}
                        per unit each year
                    </div>
                </div>
            </div>
        </section>

        <!-- Forecast accuracy -->
        <section class="prism-panel prism-panel-body">
            <div
                class="mb-4 flex flex-col gap-3 border-b border-border pb-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex min-w-0 items-start gap-3">
                    <div class="prism-icon-box">
                        <BarChart3 aria-hidden="true" class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <h2 class="prism-section-title">Forecast accuracy</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            See how closely each method matched actual usage
                            over the last
                            {{ backtest?.evaluation_days ?? 14 }} days.
                        </p>
                    </div>
                </div>

                <div
                    v-if="
                        backtest?.recommended_method &&
                        backtest.methods[backtest.recommended_method]
                    "
                    class="prism-pill max-w-full border-status-success/30 bg-status-success/10 text-status-success"
                >
                    <CheckCircle2
                        aria-hidden="true"
                        class="size-3.5 shrink-0"
                    />
                    <span class="min-w-0 truncate">
                        Best match:
                        {{
                            methodLabel(
                                backtest.recommended_method,
                                backtest.methods[backtest.recommended_method]
                                    .label,
                            )
                        }}
                    </span>
                </div>
            </div>

            <div
                v-if="
                    backtest?.has_sufficient_data &&
                    Object.keys(backtest.methods).length > 0
                "
            >
                <!-- Mobile cards -->
                <div class="grid grid-cols-1 gap-3 sm:hidden">
                    <div
                        v-for="(metrics, methodKey) in backtest.methods"
                        :key="`backtest-m-${methodKey}`"
                        class="min-w-0 rounded-xl border p-3"
                        :class="
                            methodKey === backtest.recommended_method
                                ? 'border-status-success/30 bg-status-success/5'
                                : 'border-border bg-background/50'
                        "
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <span class="min-w-0 text-sm font-semibold">
                                {{ methodLabel(methodKey, metrics.label) }}
                                <span
                                    v-if="methodKey === profile.method"
                                    class="text-xs font-normal text-muted-foreground"
                                    >(current)</span
                                >
                            </span>
                            <span
                                v-if="methodKey === backtest.recommended_method"
                                class="prism-pill border-status-success/30 bg-status-success/10 text-status-success"
                            >
                                Recommended
                            </span>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-2 text-sm">
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-2.5"
                            >
                                <div
                                    class="text-xs text-muted-foreground"
                                    title="Mean absolute error (MAE)"
                                >
                                    Average error
                                </div>
                                <div
                                    class="mt-1 font-semibold wrap-break-word tabular-nums"
                                >
                                    {{ metrics.mae }}
                                    <span
                                        class="text-xs font-normal text-muted-foreground"
                                        >units a day</span
                                    >
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-2.5"
                            >
                                <div
                                    class="text-xs text-muted-foreground"
                                    title="Weighted absolute percentage error (WAPE)"
                                >
                                    Error rate
                                </div>
                                <div class="mt-1 font-semibold tabular-nums">
                                    {{
                                        metrics.wape_pct === null
                                            ? 'Not available'
                                            : `${metrics.wape_pct}%`
                                    }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-2.5"
                            >
                                <div
                                    class="text-xs text-muted-foreground"
                                    title="Root mean square error (RMSE)"
                                >
                                    Weighted error
                                </div>
                                <div class="mt-1 font-semibold tabular-nums">
                                    {{ metrics.rmse }}
                                </div>
                            </div>
                            <div
                                class="min-w-0 rounded-lg border border-border bg-card p-2.5"
                            >
                                <div
                                    class="text-xs text-muted-foreground"
                                    title="Forecast bias"
                                >
                                    Tendency
                                </div>
                                <div
                                    class="mt-1 font-semibold wrap-break-word tabular-nums"
                                    :class="biasClass(metrics.bias)"
                                >
                                    {{ biasLabel(metrics.bias) }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Desktop table -->
                <div
                    class="prism-table-scroll hidden rounded-lg border border-border sm:block"
                >
                    <table class="w-full min-w-[820px] text-left text-sm">
                        <thead class="border-b border-border">
                            <tr>
                                <th class="px-4 py-3">Forecast method</th>
                                <th
                                    class="px-4 py-3 text-right"
                                    title="Mean absolute error (MAE)"
                                >
                                    Average error
                                </th>
                                <th
                                    class="px-4 py-3 text-right"
                                    title="Root mean square error (RMSE)"
                                >
                                    Weighted error
                                </th>
                                <th
                                    class="px-4 py-3 text-right"
                                    title="Weighted absolute percentage error (WAPE)"
                                >
                                    Error rate
                                </th>
                                <th
                                    class="px-4 py-3 text-right"
                                    title="Forecast bias"
                                >
                                    Tendency
                                </th>
                                <th class="px-4 py-3 text-right">Result</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="(metrics, methodKey) in backtest.methods"
                                :key="`backtest-d-${methodKey}`"
                                :class="
                                    methodKey === backtest.recommended_method
                                        ? 'bg-status-success/5'
                                        : 'hover:bg-muted/40'
                                "
                            >
                                <td class="px-4 py-3 font-medium">
                                    {{ methodLabel(methodKey, metrics.label) }}
                                    <span
                                        v-if="methodKey === profile.method"
                                        class="ml-1 text-xs font-normal text-muted-foreground"
                                        >(current)</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ metrics.mae }}
                                    <span class="text-xs text-muted-foreground"
                                        >units a day</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-3 text-right text-muted-foreground tabular-nums"
                                >
                                    {{ metrics.rmse }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        metrics.wape_pct === null
                                            ? 'Not available'
                                            : `${metrics.wape_pct}%`
                                    }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    <span :class="biasClass(metrics.bias)">
                                        {{ biasLabel(metrics.bias) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <span
                                        v-if="
                                            methodKey ===
                                            backtest.recommended_method
                                        "
                                        class="prism-pill border-status-success/30 bg-status-success/10 text-status-success"
                                    >
                                        Recommended
                                    </span>
                                    <span
                                        v-else
                                        class="text-xs whitespace-nowrap text-muted-foreground"
                                    >
                                        Less accurate
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="mt-4 text-sm leading-6 text-muted-foreground">
                    <span class="font-semibold text-foreground"
                        >How to read this:</span
                    >
                    Lower error values mean a more accurate forecast. Weighted
                    error gives more importance to large misses. A positive
                    tendency means the method usually estimates too high, and a
                    negative one means it estimates too low.
                </p>
            </div>

            <div v-else class="py-6 text-center text-sm text-muted-foreground">
                <p class="font-semibold text-foreground">
                    No accuracy results yet
                </p>
                <p class="mx-auto mt-1 max-w-md">
                    This comparison needs at least three days of released
                    supplies in the recent history.
                </p>
            </div>
        </section>

        <section
            class="grid grid-cols-1 items-start gap-5 sm:gap-6 xl:grid-cols-2"
        >
            <div class="prism-panel prism-panel-body">
                <h2 class="prism-section-title">About this forecast</h2>
                <p class="mt-3 text-sm leading-6 text-muted-foreground">
                    {{
                        confidenceMessages[confidenceExplanation] ??
                        confidenceExplanation
                    }}
                </p>
                <div
                    v-if="forecast"
                    class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2"
                >
                    <div
                        class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                    >
                        <div class="text-muted-foreground">
                            Current reorder level
                        </div>
                        <div class="mt-1 font-semibold tabular-nums">
                            {{ product.reorder_threshold ?? 'Not set' }}
                        </div>
                    </div>
                    <div
                        class="min-w-0 rounded-xl border border-border bg-background/50 p-4"
                    >
                        <div class="text-muted-foreground">Forecast type</div>
                        <div class="mt-1 font-semibold">
                            {{
                                forecast.source === 'live'
                                    ? 'Live preview'
                                    : 'Saved daily forecast'
                            }}
                        </div>
                    </div>
                </div>
            </div>

            <form
                class="prism-panel prism-panel-body"
                @submit.prevent="submitProfile"
            >
                <h2 class="prism-section-title">Forecast settings</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Choose how PRISM calculates the forecast for this product.
                    Changes apply to the nightly update and the live preview.
                </p>

                <div
                    class="mt-5 grid grid-cols-1 items-start gap-4 sm:grid-cols-2"
                >
                    <div class="grid min-w-0 gap-2 sm:col-span-2">
                        <Label for="method">Forecast method</Label>
                        <select
                            id="method"
                            v-model="form.method"
                            class="prism-field rounded-xl"
                            aria-describedby="method-help"
                        >
                            <option
                                v-for="option in methodOptions"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ methodLabel(option.value, option.label) }}
                            </option>
                        </select>
                        <p
                            id="method-help"
                            class="text-xs text-muted-foreground"
                        >
                            {{ methodDescriptions[form.method] }}
                        </p>
                        <InputError :message="form.errors.method" />
                    </div>

                    <div class="grid min-w-0 gap-2">
                        <Label for="lookback_days"
                            >Days of history to use</Label
                        >
                        <Input
                            id="lookback_days"
                            v-model.number="form.lookback_days"
                            type="number"
                            min="14"
                            max="365"
                            class="tabular-nums"
                        />
                        <InputError :message="form.errors.lookback_days" />
                    </div>

                    <div class="grid min-w-0 gap-2">
                        <Label for="forecast_horizon_days"
                            >Days to forecast</Label
                        >
                        <Input
                            id="forecast_horizon_days"
                            v-model.number="form.forecast_horizon_days"
                            type="number"
                            min="7"
                            max="90"
                            class="tabular-nums"
                        />
                        <InputError
                            :message="form.errors.forecast_horizon_days"
                        />
                    </div>

                    <div class="grid min-w-0 gap-2">
                        <Label for="lead_time_days">Delivery time (days)</Label>
                        <Input
                            id="lead_time_days"
                            v-model.number="form.lead_time_days"
                            type="number"
                            min="1"
                            max="90"
                            class="tabular-nums"
                        />
                        <InputError :message="form.errors.lead_time_days" />
                    </div>

                    <div class="grid min-w-0 gap-2">
                        <Label for="safety_stock_days"
                            >Reserve stock (days)</Label
                        >
                        <Input
                            id="safety_stock_days"
                            v-model.number="form.safety_stock_days"
                            type="number"
                            min="0"
                            max="90"
                            class="tabular-nums"
                        />
                        <InputError :message="form.errors.safety_stock_days" />
                    </div>
                </div>

                <div class="prism-actions mt-5 sm:justify-end">
                    <Button type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Saving…' : 'Save changes' }}
                    </Button>
                </div>
            </form>
        </section>
    </div>
</template>
