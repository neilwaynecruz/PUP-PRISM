<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Boxes,
    Building2,
    History,
    Package,
    Pencil,
    Printer,
    Tag,
    Trash2,
} from 'lucide-vue-next';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
import Heading from '@/components/Heading.vue';
import ProductForecastPanel from '@/components/inventory/ProductForecastPanel.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { statusLabel } from '@/lib/statusLabels';
import { formatPhilippinePeso } from '@/lib/utils';
import {
    edit as productsEdit,
    index as productsIndex,
    label as productLabel,
    trash as productsTrash,
} from '@/routes/inventory/products';

type Product = {
    id: number;
    sku: string;
    name: string;
    variant: string | null;
    brand: string | null;
    model: string | null;
    color: string | null;
    size: string | null;
    specifications: Record<string, string> | null;
    type: 'asset' | 'consumable';
    is_active: boolean;
    reorder_threshold: number;
    category_id: number | null;
    category: string | null;
    origin_id: number | null;
    origin: string | null;
    supplier_id: number | null;
    supplier: string | null;
    unit_of_measurement: {
        id: number;
        name: string;
        abbreviation: string;
    } | null;
    lead_time_days: number | null;
    unit_price: number | null;
    on_hand_qty: number | null;
    assets_count: number;
};

type StockMovement = {
    id: number;
    movement_type: string;
    qty_delta: number;
    qty_before: number | null;
    qty_after: number | null;
    performed_by: string;
    performed_at: string | null;
    notes: string | null;
    source: string;
    reference: string | null;
    accountable_position: string | null;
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
    historical_daily: { date: string; qty: number }[];
    forecast_daily: { date: string; predicted_qty: number }[];
    history_window_days: number;
    forecast_horizon_days: number;
    lead_time_days: number;
    safety_stock_days: number;
    has_sufficient_history: boolean;
};

const props = defineProps<{
    product: Product;
    forecast: ProductForecast | null;
    stockMovements: StockMovement[];
    can: {
        edit: boolean;
        printLabel: boolean;
    };
    isDeleted?: boolean;
}>();

defineOptions({
    name: 'InventoryProductShowPage',
    layout: {
        breadcrumbs: [
            { title: 'Products', href: productsIndex() },
            { title: 'Details', href: productsIndex() },
        ],
    },
});

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return 'Not recorded';
    }

    const d = new Date(iso);

    return d.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

function stockLabel(): string {
    if (props.product.type !== 'consumable') {
        return 'Asset tracked';
    }

    const onHand = props.product.on_hand_qty ?? 0;

    if (onHand <= 0) {
        return 'Out of stock';
    }

    if (onHand <= props.product.reorder_threshold) {
        return 'Low stock';
    }

    return 'In stock';
}

function stockToneClass(): string {
    const label = stockLabel();

    if (label === 'Out of stock') {
        return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
    }

    if (label === 'Low stock') {
        return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
    }

    return 'border-status-success/25 bg-status-success/10 text-status-success';
}

const movementLabels: Record<string, string> = {
    receive: 'Received',
    issue: 'Released',
    transfer: 'Transferred',
    return: 'Returned',
    condemn: 'For disposal',
    dispose: 'Disposed',
    adjustment: 'Adjusted',
    cycle_count: 'Counted',
};

function movementLabel(type: string): string {
    return movementLabels[type] ?? statusLabel(type);
}

function movementToneClass(type: string): string {
    if (type === 'receive') {
        return 'border-status-success/25 bg-status-success/10 text-status-success';
    }

    if (type === 'issue') {
        return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
    }

    return 'border-border bg-muted text-muted-foreground';
}

function movementSourceLabel(source: string): string {
    const labels: Record<string, string> = {
        'Requisition issuance': 'Request',
        'Inventory update': 'Stock update',
    };

    return labels[source] ?? source;
}
</script>

<template>
    <Head :title="product.name" />

    <div class="prism-page" data-testid="product-show-page">
        <!-- Trashed Banner -->
        <div
            v-if="isDeleted"
            class="flex flex-col gap-3 rounded-xl border border-status-danger/30 bg-status-danger/10 p-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex min-w-0 items-start gap-3">
                <Trash2 class="mt-0.5 size-5 shrink-0 text-status-danger" />
                <div class="min-w-0">
                    <span class="font-semibold text-foreground"
                        >This product is in the trash.</span
                    >
                    <p class="mt-0.5 text-sm text-foreground">
                        It's hidden from your product list and can't be selected
                        for requests or receiving.
                    </p>
                </div>
            </div>
            <Button variant="outline" as-child>
                <Link :href="productsTrash.url()">
                    <span>View deleted products</span>
                </Link>
            </Button>
        </div>

        <!-- Page Header & Action Controls -->
        <div class="prism-page-header">
            <div class="min-w-0 space-y-3 wrap-break-word">
                <Heading
                    variant="small"
                    :title="product.name"
                    :description="
                        product.type === 'consumable'
                            ? 'Review this product\'s details, stock level, and stock history.'
                            : 'Review this product\'s details and how many assets you have.'
                    "
                />
                <div class="flex flex-wrap items-center gap-2">
                    <AdminCodeBadge
                        :value="product.sku"
                        class="max-w-full break-all"
                    />
                    <span
                        class="prism-pill"
                        :class="
                            product.type === 'consumable'
                                ? 'border-border bg-muted text-foreground'
                                : 'border-status-info/25 bg-status-info/10 text-status-info'
                        "
                    >
                        <Boxes
                            v-if="product.type === 'consumable'"
                            class="size-3.5"
                        />
                        <Tag v-else class="size-3.5" />
                        {{ statusLabel(product.type) }}
                    </span>
                    <span
                        class="prism-pill"
                        :class="
                            product.is_active
                                ? 'border-status-success/25 bg-status-success/10 text-status-success'
                                : 'border-border bg-muted text-muted-foreground'
                        "
                    >
                        <span
                            class="size-1.5 rounded-full"
                            :class="
                                product.is_active
                                    ? 'bg-status-success'
                                    : 'bg-muted-foreground'
                            "
                        />
                        {{ product.is_active ? 'Active' : 'Inactive' }}
                    </span>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="prism-actions">
                <Button variant="outline" as-child>
                    <Link :href="productsIndex()">
                        <ArrowLeft />
                        <span>Back to products</span>
                    </Link>
                </Button>
                <Button v-if="can.printLabel" variant="outline" as-child>
                    <Link :href="productLabel(product.id)">
                        <Printer class="text-primary" />
                        <span>Print label</span>
                    </Link>
                </Button>
                <Button
                    v-if="can.edit"
                    as-child
                    data-test="show-edit-product-button"
                    data-testid="show-edit-product-button"
                >
                    <Link :href="productsEdit(product.id)">
                        <Pencil />
                        <span>Edit</span>
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Information Cards -->
        <div
            class="grid grid-cols-1 gap-4 sm:gap-6 lg:grid-cols-2 xl:grid-cols-3"
        >
            <div
                class="prism-panel flex flex-col overflow-hidden lg:row-span-2 xl:row-span-1"
            >
                <div
                    class="flex items-center gap-2 border-b border-border bg-muted/30 px-4 py-4 sm:px-6"
                >
                    <Tag class="size-4 shrink-0 text-primary" />
                    <h2 class="prism-section-title">Details</h2>
                </div>
                <div
                    class="grid grid-cols-1 divide-y divide-border px-4 py-1 text-sm sm:px-6 sm:py-2"
                >
                    <div class="flex items-start justify-between gap-4 py-3">
                        <span class="shrink-0 text-muted-foreground"
                            >Product code</span
                        >
                        <span
                            class="min-w-0 text-right font-mono font-medium wrap-break-word text-foreground"
                            >{{ product.sku }}</span
                        >
                    </div>
                    <div class="flex items-start justify-between gap-4 py-3">
                        <span class="shrink-0 text-muted-foreground"
                            >Product type</span
                        >
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground"
                            >{{ statusLabel(product.type) }}</span
                        >
                    </div>
                    <div class="flex items-start justify-between gap-4 py-3">
                        <span class="shrink-0 text-muted-foreground">Unit</span>
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground"
                            >{{
                                product.unit_of_measurement
                                    ? `${product.unit_of_measurement.name} (${product.unit_of_measurement.abbreviation})`
                                    : 'Not specified'
                            }}</span
                        >
                    </div>
                    <div
                        v-if="product.variant"
                        class="flex items-start justify-between gap-4 py-3"
                    >
                        <span class="shrink-0 text-muted-foreground"
                            >Variant</span
                        >
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground"
                            >{{ product.variant }}</span
                        >
                    </div>
                    <div
                        v-if="product.brand || product.model"
                        class="flex items-start justify-between gap-4 py-3"
                    >
                        <span class="shrink-0 text-muted-foreground"
                            >Brand and model</span
                        >
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground"
                            >{{
                                [product.brand, product.model]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}</span
                        >
                    </div>
                    <div class="flex items-start justify-between gap-4 py-3">
                        <span class="shrink-0 text-muted-foreground"
                            >Category</span
                        >
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground"
                            >{{ product.category ?? 'Not specified' }}</span
                        >
                    </div>
                    <div class="flex items-start justify-between gap-4 py-3">
                        <span class="shrink-0 text-muted-foreground"
                            >Source</span
                        >
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground"
                            >{{ product.origin ?? 'Not specified' }}</span
                        >
                    </div>
                    <div class="flex items-start justify-between gap-4 py-3">
                        <span class="shrink-0 text-muted-foreground"
                            >Status</span
                        >
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground"
                            >{{
                                product.is_active ? 'Active' : 'Inactive'
                            }}</span
                        >
                    </div>
                </div>
            </div>

            <div class="prism-panel flex flex-col overflow-hidden">
                <div
                    class="flex items-center gap-2 border-b border-border bg-muted/30 px-4 py-4 sm:px-6"
                >
                    <Package class="size-4 shrink-0 text-primary" />
                    <h2 class="prism-section-title">
                        {{ product.type === 'consumable' ? 'Stock' : 'Assets' }}
                    </h2>
                </div>
                <div
                    v-if="product.type === 'consumable'"
                    class="prism-panel-body flex flex-1 flex-col justify-between gap-4"
                >
                    <div class="flex flex-wrap items-center gap-3">
                        <span
                            class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                            data-testid="product-on-hand-value"
                            ><span
                                class="block text-sm font-normal tracking-normal text-muted-foreground"
                                >In stock<span class="sr-only">: </span></span
                            >{{ product.on_hand_qty ?? 0 }}</span
                        >
                        <span
                            class="prism-pill self-end"
                            :class="stockToneClass()"
                            >{{ stockLabel() }}</span
                        >
                    </div>
                    <div class="border-t border-border pt-4">
                        <div
                            class="flex items-center justify-between gap-4 text-sm"
                        >
                            <span class="text-muted-foreground"
                                >Reorder level</span
                            >
                            <span
                                class="font-semibold text-foreground tabular-nums"
                                data-testid="product-reorder-threshold-value"
                            >
                                {{ product.reorder_threshold ?? 0 }} units
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            PRISM marks this supply as low stock when available
                            stock is at or below this number.
                        </p>
                    </div>
                </div>
                <div
                    v-else
                    class="prism-panel-body flex flex-1 flex-col justify-between gap-4"
                >
                    <div>
                        <div class="text-sm text-muted-foreground">
                            Total assets
                        </div>
                        <div class="mt-2 flex flex-wrap items-baseline gap-2">
                            <span
                                class="text-3xl font-semibold tracking-tight text-foreground tabular-nums"
                                data-testid="product-assets-count-value"
                            >
                                {{ product.assets_count }}
                            </span>
                            <span
                                class="text-sm font-medium text-muted-foreground"
                                >{{
                                    product.assets_count === 1
                                        ? 'asset'
                                        : 'assets'
                                }}</span
                            >
                        </div>
                    </div>
                    <div
                        class="border-t border-border pt-4 text-sm text-muted-foreground"
                    >
                        Each asset has its own asset tag and can be assigned to
                        a person responsible.
                    </div>
                </div>
            </div>

            <div class="prism-panel flex flex-col overflow-hidden">
                <div
                    class="flex items-center gap-2 border-b border-border bg-muted/30 px-4 py-4 sm:px-6"
                >
                    <Building2 class="size-4 shrink-0 text-primary" />
                    <h2 class="prism-section-title">Purchasing</h2>
                </div>
                <div
                    class="grid grid-cols-1 divide-y divide-border px-4 py-1 text-sm sm:px-6 sm:py-2"
                >
                    <div class="flex items-start justify-between gap-4 py-3">
                        <span class="shrink-0 text-muted-foreground"
                            >Preferred supplier</span
                        >
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground"
                            >{{ product.supplier ?? 'Not specified' }}</span
                        >
                    </div>
                    <div class="flex items-start justify-between gap-4 py-3">
                        <span class="shrink-0 text-muted-foreground"
                            >Delivery time</span
                        >
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                            >{{
                                product.lead_time_days !== null
                                    ? `${product.lead_time_days} ${product.lead_time_days === 1 ? 'day' : 'days'}`
                                    : 'Not specified'
                            }}</span
                        >
                    </div>
                    <div class="flex items-start justify-between gap-4 py-3">
                        <span class="shrink-0 text-muted-foreground"
                            >Default unit price</span
                        >
                        <span
                            class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                            >{{
                                product.unit_price !== null
                                    ? formatPhilippinePeso(product.unit_price)
                                    : 'Not specified'
                            }}</span
                        >
                    </div>
                </div>
            </div>
        </div>

        <!-- Forecast Panel -->
        <ProductForecastPanel
            v-if="product.type === 'consumable'"
            :forecast="forecast"
        />

        <!-- Stock History -->
        <div
            v-if="product.type === 'consumable'"
            class="prism-panel overflow-hidden"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/30 px-4 py-4 sm:px-6"
            >
                <div class="flex min-w-0 items-center gap-2">
                    <History class="size-4 shrink-0 text-primary" />
                    <h2 class="prism-section-title">Stock history</h2>
                </div>
                <Badge variant="secondary" class="font-medium">
                    {{ stockMovements.length }}
                    {{
                        stockMovements.length === 1
                            ? 'stock change'
                            : 'stock changes'
                    }}
                </Badge>
            </div>

            <div
                v-if="stockMovements.length === 0"
                class="px-4 py-10 text-center"
            >
                <p class="font-medium text-foreground">No stock changes yet</p>
                <p class="mt-1 text-sm text-muted-foreground">
                    Stock changes will appear here after you receive or release
                    this supply.
                </p>
            </div>

            <div v-else>
                <!-- Mobile Stock History (< 768px) -->
                <div
                    class="prism-scroll-area grid grid-cols-1 divide-y divide-border md:hidden"
                >
                    <div
                        v-for="m in stockMovements"
                        :key="m.id"
                        class="flex min-w-0 flex-col gap-3 p-4 text-sm"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <span class="font-semibold text-foreground">{{
                                    movementSourceLabel(m.source)
                                }}</span>
                                <div
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ formatDateTime(m.performed_at) }}
                                </div>
                            </div>
                            <span
                                class="prism-pill"
                                :class="movementToneClass(m.movement_type)"
                                >{{ movementLabel(m.movement_type) }}</span
                            >
                        </div>
                        <div
                            class="grid grid-cols-3 gap-2 rounded-lg bg-muted/50 p-3 text-center tabular-nums"
                        >
                            <div class="min-w-0">
                                <span class="text-xs text-muted-foreground"
                                    >Before</span
                                >
                                <div class="font-medium">
                                    {{ m.qty_before ?? '—' }}
                                </div>
                            </div>
                            <div class="min-w-0">
                                <span class="text-xs text-muted-foreground"
                                    >Change</span
                                >
                                <div
                                    class="font-semibold"
                                    :class="
                                        m.qty_delta > 0
                                            ? 'text-status-success'
                                            : m.qty_delta < 0
                                              ? 'text-status-danger'
                                              : 'text-foreground'
                                    "
                                >
                                    {{ m.qty_delta > 0 ? '+' : ''
                                    }}{{ m.qty_delta }}
                                </div>
                            </div>
                            <div class="min-w-0">
                                <span class="text-xs text-muted-foreground"
                                    >After</span
                                >
                                <div class="font-medium">
                                    {{ m.qty_after ?? '—' }}
                                </div>
                            </div>
                        </div>
                        <div
                            class="text-xs wrap-break-word text-muted-foreground"
                        >
                            <span>Done by: </span>
                            <span class="font-medium text-foreground">{{
                                m.performed_by
                            }}</span>
                            <span v-if="m.reference">
                                • Reference:
                                {{ m.reference }}</span
                            >
                        </div>
                    </div>
                </div>

                <!-- Desktop Stock History Table (>= 768px) -->
                <div class="prism-table-scroll hidden md:block">
                    <table class="min-w-[960px] text-left">
                        <thead class="border-b border-border">
                            <tr>
                                <th class="px-4 py-3">Date and time</th>
                                <th class="px-4 py-3">Activity</th>
                                <th class="px-4 py-3">Type</th>
                                <th class="px-4 py-3 text-right">Before</th>
                                <th class="px-4 py-3 text-right">Change</th>
                                <th class="px-4 py-3 text-right">After</th>
                                <th class="px-4 py-3">Done by</th>
                                <th class="px-4 py-3">
                                    Reference or responsibility
                                </th>
                                <th class="px-4 py-3">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="m in stockMovements"
                                :key="m.id"
                                class="transition-colors hover:bg-muted/30"
                            >
                                <td
                                    class="px-4 py-3 whitespace-nowrap text-muted-foreground tabular-nums"
                                >
                                    {{ formatDateTime(m.performed_at) }}
                                </td>
                                <td
                                    class="px-4 py-3 font-medium text-foreground"
                                >
                                    {{ movementSourceLabel(m.source) }}
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="prism-pill"
                                        :class="
                                            movementToneClass(m.movement_type)
                                        "
                                        >{{
                                            movementLabel(m.movement_type)
                                        }}</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-3 text-right text-muted-foreground tabular-nums"
                                >
                                    {{ m.qty_before ?? '—' }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-semibold tabular-nums"
                                    :class="
                                        m.qty_delta > 0
                                            ? 'text-status-success'
                                            : m.qty_delta < 0
                                              ? 'text-status-danger'
                                              : 'text-foreground'
                                    "
                                >
                                    {{ m.qty_delta > 0 ? '+' : ''
                                    }}{{ m.qty_delta }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right text-foreground tabular-nums"
                                >
                                    {{ m.qty_after ?? '—' }}
                                </td>
                                <td
                                    class="px-4 py-3 whitespace-nowrap text-foreground"
                                >
                                    {{ m.performed_by }}
                                </td>
                                <td class="px-4 py-3 text-muted-foreground">
                                    {{
                                        m.reference ??
                                        m.accountable_position ??
                                        '—'
                                    }}
                                </td>
                                <td
                                    class="min-w-40 px-4 py-3 wrap-break-word text-muted-foreground"
                                >
                                    {{ m.notes ?? '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
