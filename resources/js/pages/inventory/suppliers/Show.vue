<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Activity,
    ArrowLeft,
    ArrowUpRight,
    Building2,
    Clock,
    CreditCard,
    Eye,
    FileText,
    Globe,
    Mail,
    MapPin,
    Package,
    Pencil,
    Phone,
    ShoppingCart,
    User,
} from 'lucide-vue-next';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
import AdminStatusBadge from '@/components/admin/AdminStatusBadge.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { statusLabel } from '@/lib/statusLabels';
import { formatPhilippinePeso } from '@/lib/utils';
import { show as productsShow } from '@/routes/inventory/products';
import { show as purchaseOrdersShow } from '@/routes/inventory/purchase-orders';
import {
    edit as suppliersEdit,
    index as suppliersIndex,
} from '@/routes/inventory/suppliers';

type Supplier = {
    id: number;
    name: string;
    contact_person: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    website: string | null;
    payment_terms: string | null;
    lead_time_days: number | null;
    is_active: boolean;
    notes: string | null;
    products_count: number | null;
    purchase_orders_count: number | null;
};

type ProductRow = {
    id: number;
    sku: string;
    name: string;
    type: 'asset' | 'consumable';
    category: string | null;
    on_hand_qty: number | null;
    reorder_threshold: number | null;
    unit_price: number | null;
};

type PurchaseOrderRow = {
    id: number;
    po_number: string;
    status_label: string;
    total_amount: number;
    progress_pct: number;
};

defineProps<{
    supplier: Supplier;
    products: ProductRow[];
    recentPurchaseOrders: PurchaseOrderRow[];
    can: {
        edit: boolean;
        delete: boolean;
        createPurchaseOrder: boolean;
    };
}>();

defineOptions({
    name: 'InventorySupplierShowPage',
    layout: {
        breadcrumbs: [
            { title: 'Suppliers', href: suppliersIndex() },
            { title: 'Details', href: suppliersIndex() },
        ],
    },
});

function stockPill(product: ProductRow): { label: string; tone: string } {
    if (product.type !== 'consumable') {
        return {
            label: statusLabel(product.type),
            tone: 'border-border bg-muted text-muted-foreground',
        };
    }

    const onHand = product.on_hand_qty ?? 0;
    const threshold = product.reorder_threshold ?? 0;

    if (onHand <= 0) {
        return {
            label: 'Out of stock',
            tone: 'border-status-danger/25 bg-status-danger/10 text-status-danger',
        };
    }

    if (onHand <= threshold) {
        return {
            label: 'Low stock',
            tone: 'border-status-warning/25 bg-status-warning/10 text-status-warning',
        };
    }

    return {
        label: 'In stock',
        tone: 'border-status-success/25 bg-status-success/10 text-status-success',
    };
}
</script>

<template>
    <Head :title="supplier.name" />

    <div class="prism-page" data-testid="supplier-show-page">
        <!-- Top Navigation & Action Header -->
        <div class="prism-page-header">
            <div class="min-w-0 space-y-2">
                <div class="flex items-center gap-2">
                    <Button
                        variant="ghost"
                        size="sm"
                        as-child
                        class="-ml-3 text-muted-foreground hover:text-foreground"
                    >
                        <Link :href="suppliersIndex()">
                            <ArrowLeft class="size-4" />
                            Back to suppliers
                        </Link>
                    </Button>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <Heading
                        variant="small"
                        :title="supplier.name"
                        class="min-w-0 wrap-break-word"
                    />
                    <AdminStatusBadge :active="supplier.is_active" />
                </div>
                <p
                    v-if="supplier.contact_person"
                    class="flex flex-wrap items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <User class="size-4 shrink-0" />
                    Contact person:
                    <span
                        class="min-w-0 font-medium wrap-break-word text-foreground"
                        >{{ supplier.contact_person }}</span
                    >
                </p>
            </div>

            <div class="prism-actions">
                <Button v-if="can.edit" as-child>
                    <Link :href="suppliersEdit(supplier.id)">
                        <Pencil class="size-4" />
                        Edit
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Metric Stat Cards -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <!-- Email -->
            <div class="prism-panel prism-panel-body flex items-start gap-3">
                <div class="prism-icon-box">
                    <Mail class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs font-medium text-muted-foreground">
                        Email address
                    </div>
                    <div
                        class="mt-0.5 truncate text-sm font-semibold text-foreground"
                        :title="supplier.email ?? undefined"
                    >
                        <a
                            v-if="supplier.email"
                            :href="`mailto:${supplier.email}`"
                            class="hover:text-primary hover:underline"
                        >
                            {{ supplier.email }}
                        </a>
                        <span v-else class="text-muted-foreground">—</span>
                    </div>
                </div>
            </div>

            <!-- Phone -->
            <div class="prism-panel prism-panel-body flex items-start gap-3">
                <div class="prism-icon-box">
                    <Phone class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs font-medium text-muted-foreground">
                        Phone number
                    </div>
                    <div
                        class="mt-0.5 truncate text-sm font-semibold text-foreground tabular-nums"
                        :title="supplier.phone ?? undefined"
                    >
                        <a
                            v-if="supplier.phone"
                            :href="`tel:${supplier.phone}`"
                            class="hover:text-primary hover:underline"
                        >
                            {{ supplier.phone }}
                        </a>
                        <span v-else class="text-muted-foreground">—</span>
                    </div>
                </div>
            </div>

            <!-- Delivery Time -->
            <div class="prism-panel prism-panel-body flex items-start gap-3">
                <div class="prism-icon-box">
                    <Clock class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs font-medium text-muted-foreground">
                        Delivery time
                    </div>
                    <div
                        class="mt-0.5 text-sm font-semibold text-foreground tabular-nums"
                    >
                        {{
                            supplier.lead_time_days !== null
                                ? `${supplier.lead_time_days} ${supplier.lead_time_days === 1 ? 'day' : 'days'}`
                                : '—'
                        }}
                    </div>
                </div>
            </div>

            <!-- Status / Activity -->
            <div class="prism-panel prism-panel-body flex items-start gap-3">
                <div class="prism-icon-box">
                    <Activity class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs font-medium text-muted-foreground">
                        Status
                    </div>
                    <div class="mt-1 flex items-center">
                        <AdminStatusBadge :active="supplier.is_active" />
                    </div>
                </div>
            </div>
        </div>

        <!-- 2 Column Layout: Products & Recent Purchase Orders -->
        <div
            class="grid grid-cols-1 gap-5 sm:gap-6 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)]"
        >
            <!-- Products -->
            <div class="prism-panel prism-panel-body flex flex-col">
                <div class="mb-4 flex items-center gap-2">
                    <Package class="size-4 shrink-0 text-primary" />
                    <h2 class="prism-section-title min-w-0">Products</h2>
                    <span
                        class="prism-pill border-primary/20 bg-primary/10 text-primary"
                    >
                        {{ products.length }}
                    </span>
                </div>

                <div
                    v-if="products.length === 0"
                    class="flex flex-col items-center justify-center rounded-lg border border-dashed border-border px-4 py-10 text-center"
                >
                    <Package class="size-8 text-muted-foreground" />
                    <p class="mt-3 text-sm font-semibold text-foreground">
                        No products yet
                    </p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Select this supplier when you add or edit a product to
                        see it here.
                    </p>
                </div>

                <div v-else class="grid grid-cols-1 gap-3">
                    <div
                        v-for="product in products"
                        :key="product.id"
                        class="group flex min-w-0 flex-col justify-between rounded-lg border border-border bg-muted/20 p-4 transition-colors hover:border-primary/40 hover:bg-muted/40"
                    >
                        <div
                            class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <AdminCodeBadge
                                        :value="product.sku"
                                        :title="`Product code: ${product.sku}`"
                                    />
                                    <span
                                        class="prism-pill"
                                        :class="stockPill(product).tone"
                                    >
                                        {{ stockPill(product).label }}
                                    </span>
                                </div>
                                <h3
                                    class="mt-2 font-semibold wrap-break-word text-foreground transition-colors group-hover:text-primary"
                                >
                                    {{ product.name }}
                                </h3>
                            </div>
                            <Button
                                variant="ghost"
                                size="sm"
                                as-child
                                class="text-muted-foreground hover:text-foreground max-sm:border max-sm:border-border"
                            >
                                <Link :href="productsShow(product.id)">
                                    <Eye class="size-4" />
                                    <span>View details</span>
                                </Link>
                            </Button>
                        </div>

                        <div
                            class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-border pt-3 text-xs text-muted-foreground"
                        >
                            <span class="min-w-0 wrap-break-word"
                                >Category:
                                <strong class="text-foreground">{{
                                    product.category ?? '—'
                                }}</strong></span
                            >
                            <span
                                >Default price:
                                <strong
                                    class="font-mono text-foreground tabular-nums"
                                    >{{
                                        product.unit_price !== null
                                            ? formatPhilippinePeso(
                                                  product.unit_price,
                                              )
                                            : '—'
                                    }}</strong
                                ></span
                            >
                            <span
                                v-if="product.type === 'consumable'"
                                class="tabular-nums"
                            >
                                In stock:
                                <strong class="text-foreground">{{
                                    product.on_hand_qty ?? 0
                                }}</strong>
                                · Reorder level:
                                {{ product.reorder_threshold ?? 0 }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Purchase Orders -->
            <div class="prism-panel prism-panel-body flex flex-col">
                <div class="mb-4 flex items-center gap-2">
                    <ShoppingCart class="size-4 shrink-0 text-primary" />
                    <h2 class="prism-section-title min-w-0">
                        Recent purchase orders
                    </h2>
                    <span
                        class="prism-pill border-primary/20 bg-primary/10 text-primary"
                    >
                        {{ recentPurchaseOrders.length }}
                    </span>
                </div>

                <div
                    v-if="recentPurchaseOrders.length === 0"
                    class="flex flex-col items-center justify-center rounded-lg border border-dashed border-border px-4 py-10 text-center"
                >
                    <ShoppingCart class="size-8 text-muted-foreground" />
                    <p class="mt-3 text-sm font-semibold text-foreground">
                        No purchase orders yet
                    </p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{
                            can.createPurchaseOrder
                                ? 'Go to Purchase orders to create one for this supplier.'
                                : 'Purchase orders for this supplier will appear here.'
                        }}
                    </p>
                </div>

                <div v-else class="grid grid-cols-1 gap-3">
                    <div
                        v-for="purchaseOrder in recentPurchaseOrders"
                        :key="purchaseOrder.id"
                        class="group flex min-w-0 flex-col justify-between rounded-lg border border-border bg-muted/20 p-4 transition-colors hover:border-primary/40 hover:bg-muted/40"
                    >
                        <div
                            class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <AdminCodeBadge
                                        :value="purchaseOrder.po_number"
                                        :title="`Order number: ${purchaseOrder.po_number}`"
                                    />
                                    <span
                                        class="prism-pill border-border bg-muted text-foreground"
                                    >
                                        {{
                                            statusLabel(
                                                purchaseOrder.status_label,
                                            )
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="mt-2 text-sm font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        formatPhilippinePeso(
                                            purchaseOrder.total_amount,
                                        )
                                    }}
                                </div>
                            </div>
                            <Button
                                variant="ghost"
                                size="sm"
                                as-child
                                class="text-muted-foreground hover:text-foreground max-sm:border max-sm:border-border"
                            >
                                <Link
                                    :href="purchaseOrdersShow(purchaseOrder.id)"
                                >
                                    <span>View details</span>
                                    <ArrowUpRight class="size-4" />
                                </Link>
                            </Button>
                        </div>

                        <!-- Progress Bar -->
                        <div class="mt-3 space-y-1.5">
                            <div
                                class="flex justify-between gap-2 text-xs text-muted-foreground"
                            >
                                <span>Received</span>
                                <span
                                    class="font-semibold text-foreground tabular-nums"
                                    >{{ purchaseOrder.progress_pct }}%</span
                                >
                            </div>
                            <div
                                class="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-primary transition-all duration-300"
                                    :style="{
                                        width: `${purchaseOrder.progress_pct}%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Additional Details Card -->
        <div
            v-if="
                supplier.address ||
                supplier.website ||
                supplier.payment_terms ||
                supplier.notes
            "
            class="prism-panel prism-panel-body"
        >
            <div class="prism-section-title mb-4 flex items-center gap-2">
                <Building2 class="size-4 shrink-0 text-primary" />
                More details
            </div>
            <div
                class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 xl:grid-cols-4"
            >
                <div
                    v-if="supplier.address"
                    class="min-w-0 rounded-lg border border-border bg-muted/20 p-4"
                >
                    <div
                        class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                    >
                        <MapPin class="size-4 shrink-0 text-primary" />
                        Address
                    </div>
                    <div
                        class="mt-1 font-medium wrap-break-word whitespace-pre-line text-foreground"
                    >
                        {{ supplier.address }}
                    </div>
                </div>
                <div
                    v-if="supplier.website"
                    class="min-w-0 rounded-lg border border-border bg-muted/20 p-4"
                >
                    <div
                        class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                    >
                        <Globe class="size-4 shrink-0 text-primary" />
                        Website
                    </div>
                    <div
                        class="mt-1 truncate font-medium text-foreground"
                        :title="supplier.website"
                    >
                        <a
                            :href="supplier.website"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="hover:text-primary hover:underline"
                        >
                            {{ supplier.website }}
                        </a>
                    </div>
                </div>
                <div
                    v-if="supplier.payment_terms"
                    class="min-w-0 rounded-lg border border-border bg-muted/20 p-4"
                >
                    <div
                        class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                    >
                        <CreditCard class="size-4 shrink-0 text-primary" />
                        Payment terms
                    </div>
                    <div
                        class="mt-1 font-medium wrap-break-word text-foreground"
                    >
                        {{ supplier.payment_terms }}
                    </div>
                </div>
                <div
                    v-if="supplier.notes"
                    class="min-w-0 rounded-lg border border-border bg-muted/20 p-4 sm:col-span-2 xl:col-span-1"
                >
                    <div
                        class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                    >
                        <FileText class="size-4 shrink-0 text-primary" />
                        Notes
                    </div>
                    <div
                        class="mt-1 font-medium wrap-break-word whitespace-pre-line text-foreground"
                    >
                        {{ supplier.notes }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
