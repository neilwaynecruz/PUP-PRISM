<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    Building2,
    Calendar,
    Eye,
    FileSpreadsheet,
    FileText,
    Plus,
    RotateCcw,
    Search,
    SlidersHorizontal,
    Sparkles,
    TrendingUp,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import PurchaseOrderController from '@/actions/App/Http/Controllers/Inventory/PurchaseOrderController';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDisplayDate } from '@/lib/dateFormatting';
import { shouldApplyDebouncedVisit } from '@/lib/inertiaNavigation';
import { statusLabel } from '@/lib/statusLabels';
import { formatPhilippinePeso } from '@/lib/utils';
import {
    create as purchaseOrdersCreate,
    index as purchaseOrdersIndex,
    show as purchaseOrdersShow,
} from '@/routes/inventory/purchase-orders';

type Option = {
    id: number;
    name: string;
};

type StatusOption = {
    value: string;
    label: string;
};

type PurchaseOrderRow = {
    id: number;
    po_number: string;
    status: string;
    status_label: string;
    total_amount: number;
    expected_delivery_at: string | null;
    progress_pct: number;
    supplier: {
        id: number;
        name: string;
    } | null;
    requester: {
        name: string;
    } | null;
};

type PaginationLink = { url: string | null; label: string; active: boolean };

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
};

const props = defineProps<{
    filters: {
        search: string;
        status: string;
        supplier_id: number | null;
        date_from: string;
        date_to: string;
    };
    purchaseOrders: Paginated<PurchaseOrderRow>;
    suppliers: Option[];
    statuses: StatusOption[];
    exportUrls?: {
        csv: string;
        pdf: string;
    };
    can: {
        create: boolean;
    };
}>();

defineOptions({
    name: 'InventoryPurchaseOrderIndexPage',
    inheritAttrs: false,
    layout: {
        breadcrumbs: [
            { title: 'Purchase orders', href: purchaseOrdersIndex() },
        ],
    },
});

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');
const supplierId = ref(
    props.filters.supplier_id ? String(props.filters.supplier_id) : '',
);
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');
const generatingSource = ref<'forecasts' | 'alerts' | null>(null);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        status.value !== '' ||
        supplierId.value !== '' ||
        dateFrom.value !== '' ||
        dateTo.value !== '',
);

const isFiltered = computed(() =>
    Object.values(props.filters).some(
        (value) => value !== null && value !== undefined && value !== '',
    ),
);

const emptyTitle = computed(() =>
    isFiltered.value ? 'No matching purchase orders' : 'No purchase orders yet',
);

const emptyDescription = computed(() => {
    if (isFiltered.value) {
        return 'Try a different search or clear your filters.';
    }

    return props.can.create
        ? 'Create your first purchase order to start buying from a supplier.'
        : 'Purchase orders will appear here once they are created.';
});

function resetFilters(): void {
    search.value = '';
    status.value = '';
    supplierId.value = '';
    dateFrom.value = '';
    dateTo.value = '';
}

let refreshTimer: number | undefined;
let isComponentActive = true;

watch([search, status, supplierId, dateFrom, dateTo], () => {
    window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => {
        if (
            !isComponentActive ||
            !shouldApplyDebouncedVisit('/inventory/purchase-orders')
        ) {
            return;
        }

        router.get(
            purchaseOrdersIndex().url,
            {
                search: search.value || undefined,
                status: status.value || undefined,
                supplier_id: supplierId.value || undefined,
                date_from: dateFrom.value || undefined,
                date_to: dateTo.value || undefined,
            },
            {
                only: ['purchaseOrders', 'filters', 'exportUrls'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }, 250);
});

onBeforeUnmount(() => {
    isComponentActive = false;
    window.clearTimeout(refreshTimer);
});

function generateDrafts(): void {
    if (generatingSource.value) {
        return;
    }

    generatingSource.value = 'alerts';
    router.post(
        PurchaseOrderController.generate().url,
        {},
        {
            onFinish: () => {
                generatingSource.value = null;
            },
        },
    );
}

function generateFromForecasts(): void {
    if (generatingSource.value) {
        return;
    }

    generatingSource.value = 'forecasts';
    router.post(
        PurchaseOrderController.generateFromForecasts().url,
        {},
        {
            onFinish: () => {
                generatingSource.value = null;
            },
        },
    );
}

function statusToneClass(statusValue: string): string {
    switch (statusValue.toLowerCase()) {
        case 'received':
            return 'border-status-success/25 bg-status-success/10 text-status-success';
        case 'sent':
            return 'border-status-info/25 bg-status-info/10 text-status-info';
        case 'partial':
            return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
        case 'cancelled':
            return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
        default:
            return 'border-border bg-muted text-muted-foreground';
    }
}

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return formatDisplayDate(iso);
}
</script>

<template>
    <Head title="Purchase orders" />

    <div class="prism-page" data-testid="purchase-orders-index-page">
        <!-- Header & Action Toolbar -->
        <div class="prism-page-header">
            <div class="min-w-0">
                <Heading
                    variant="small"
                    title="Purchase orders"
                    description="Create purchase orders for suppliers and track their delivery dates and received items."
                />
            </div>

            <div class="prism-actions">
                <!-- Automated Draft Actions -->
                <div class="prism-actions">
                    <Button
                        variant="outline"
                        :disabled="generatingSource !== null"
                        title="Create draft purchase orders for supplies that are forecast to run out"
                        @click="generateFromForecasts"
                    >
                        <TrendingUp class="size-4 text-primary" />
                        <span>{{
                            generatingSource === 'forecasts'
                                ? 'Creating drafts…'
                                : 'Create drafts from forecasts'
                        }}</span>
                    </Button>
                    <Button
                        variant="outline"
                        :disabled="generatingSource !== null"
                        title="Create draft purchase orders for supplies at or below their reorder level"
                        @click="generateDrafts"
                    >
                        <Sparkles class="size-4 text-primary" />
                        <span>{{
                            generatingSource === 'alerts'
                                ? 'Creating drafts…'
                                : 'Create drafts for low stock'
                        }}</span>
                    </Button>
                </div>

                <Button v-if="exportUrls" variant="outline" as-child>
                    <a :href="exportUrls.csv">
                        <FileSpreadsheet
                            aria-hidden="true"
                            class="size-4 text-muted-foreground"
                        />
                        Export CSV
                    </a>
                </Button>
                <Button v-if="exportUrls" variant="outline" as-child>
                    <a :href="exportUrls.pdf">
                        <FileText
                            aria-hidden="true"
                            class="size-4 text-primary"
                        />
                        Export PDF
                    </a>
                </Button>

                <Button v-if="can.create" as-child>
                    <Link :href="purchaseOrdersCreate()">
                        <Plus class="size-4" />
                        New purchase order
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Filter Bar Card -->
        <div class="prism-panel prism-panel-body">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div
                    class="flex min-w-0 flex-wrap items-center gap-2 text-sm font-semibold text-foreground"
                >
                    <SlidersHorizontal class="size-4 shrink-0 text-primary" />
                    <span>Search and filters</span>
                    <span
                        v-if="hasActiveFilters"
                        class="prism-pill border-primary/20 bg-primary/10 text-primary"
                        >Filtered
                    </span>
                </div>

                <Button
                    v-if="hasActiveFilters"
                    variant="ghost"
                    size="sm"
                    class="text-muted-foreground hover:text-foreground"
                    @click="resetFilters"
                >
                    <RotateCcw class="size-4" />
                    Clear filters
                </Button>
            </div>

            <fieldset
                class="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-6"
            >
                <legend class="sr-only">Filter purchase orders</legend>
                <div class="grid min-w-0 grid-cols-1 gap-1.5 sm:col-span-2">
                    <label
                        for="po-search"
                        class="text-sm font-medium text-foreground"
                        >Search purchase orders</label
                    >
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="po-search"
                            v-model="search"
                            name="purchase_order_search"
                            autocomplete="off"
                            placeholder="Search by order number or supplier"
                            class="pl-9"
                        />
                    </div>
                </div>

                <div class="grid min-w-0 grid-cols-1 gap-1.5">
                    <label
                        for="po-status"
                        class="text-sm font-medium text-foreground"
                    >
                        Status
                    </label>
                    <div class="relative">
                        <Activity
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <select
                            id="po-status"
                            v-model="status"
                            name="purchase_order_status"
                            class="prism-field truncate pl-9 sm:h-9 sm:py-1"
                        >
                            <option value="">All statuses</option>
                            <option
                                v-for="statusOption in statuses"
                                :key="statusOption.value"
                                :value="statusOption.value"
                            >
                                {{ statusLabel(statusOption.value) }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="grid min-w-0 grid-cols-1 gap-1.5">
                    <label
                        for="po-supplier"
                        class="text-sm font-medium text-foreground"
                    >
                        Supplier
                    </label>
                    <div class="relative">
                        <Building2
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <select
                            id="po-supplier"
                            v-model="supplierId"
                            name="purchase_order_supplier"
                            class="prism-field truncate pl-9 sm:h-9 sm:py-1"
                        >
                            <option value="">All suppliers</option>
                            <option
                                v-for="supplier in suppliers"
                                :key="supplier.id"
                                :value="String(supplier.id)"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="grid min-w-0 grid-cols-1 gap-1.5">
                    <label
                        for="po-expected-from"
                        class="text-sm font-medium text-foreground"
                    >
                        Created on or after
                    </label>
                    <div class="relative">
                        <Calendar
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="po-expected-from"
                            v-model="dateFrom"
                            name="expected_date_from"
                            type="date"
                            class="pl-9"
                        />
                    </div>
                </div>

                <div class="grid min-w-0 grid-cols-1 gap-1.5">
                    <label
                        for="po-expected-to"
                        class="text-sm font-medium text-foreground"
                    >
                        Created on or before
                    </label>
                    <div class="relative">
                        <Calendar
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="po-expected-to"
                            v-model="dateTo"
                            name="expected_date_to"
                            type="date"
                            class="pl-9"
                        />
                    </div>
                </div>
            </fieldset>
        </div>

        <!-- Mobile Cards Presentation -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:hidden">
            <div
                v-if="purchaseOrders.data.length === 0"
                class="rounded-xl border border-dashed border-border px-4 py-10 text-center sm:col-span-2"
            >
                <p class="text-sm font-semibold text-foreground">
                    {{ emptyTitle }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ emptyDescription }}
                </p>
                <Button
                    v-if="hasActiveFilters"
                    variant="outline"
                    size="sm"
                    class="mt-4"
                    @click="resetFilters"
                >
                    <RotateCcw class="size-4" />
                    Clear filters
                </Button>
            </div>
            <article
                v-for="purchaseOrder in purchaseOrders.data"
                :key="purchaseOrder.id"
                class="prism-panel prism-panel-body"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="max-w-full min-w-0">
                        <AdminCodeBadge :value="purchaseOrder.po_number" />
                        <p
                            class="mt-1.5 truncate text-sm font-medium text-foreground"
                            :title="purchaseOrder.supplier?.name"
                        >
                            {{
                                purchaseOrder.supplier?.name ??
                                'No supplier listed'
                            }}
                        </p>
                    </div>
                    <span
                        class="prism-pill"
                        :class="statusToneClass(purchaseOrder.status)"
                    >
                        <span
                            class="h-1.5 w-1.5 shrink-0 rounded-full bg-current"
                        />
                        <span>{{ statusLabel(purchaseOrder.status) }}</span>
                    </span>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Expected delivery
                        </dt>
                        <dd
                            class="mt-0.5 font-medium text-foreground tabular-nums"
                        >
                            {{ formatDate(purchaseOrder.expected_delivery_at) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Order total
                        </dt>
                        <dd
                            class="mt-0.5 font-mono font-semibold wrap-break-word text-foreground tabular-nums"
                        >
                            {{
                                formatPhilippinePeso(purchaseOrder.total_amount)
                            }}
                        </dd>
                    </div>
                    <div class="col-span-2">
                        <dt class="text-xs text-muted-foreground">
                            Receiving progress
                        </dt>
                        <dd class="mt-1 flex items-center gap-2">
                            <div
                                class="h-1.5 flex-1 rounded-full bg-muted"
                                role="progressbar"
                                aria-label="Receiving progress"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                :aria-valuenow="purchaseOrder.progress_pct"
                            >
                                <div
                                    class="h-1.5 rounded-full bg-primary"
                                    :style="{
                                        width: `${purchaseOrder.progress_pct}%`,
                                    }"
                                />
                            </div>
                            <span
                                class="text-xs font-medium text-muted-foreground tabular-nums"
                                >{{ purchaseOrder.progress_pct }}%</span
                            >
                        </dd>
                    </div>
                </dl>
                <Button variant="outline" as-child class="mt-4 w-full">
                    <Link :href="purchaseOrdersShow(purchaseOrder.id)">
                        <Eye class="size-4" />
                        View details
                    </Link>
                </Button>
            </article>
        </div>

        <!-- Desktop Table Presentation -->
        <div class="prism-panel hidden overflow-hidden md:block">
            <div class="prism-table-scroll">
                <table
                    class="w-full text-sm"
                    :class="purchaseOrders.data.length ? 'min-w-[1080px]' : ''"
                >
                    <caption class="sr-only">
                        Purchase orders with suppliers, expected delivery dates,
                        totals, statuses, and receiving progress
                    </caption>
                    <thead class="border-b border-border text-left">
                        <tr class="[&>th]:px-4 [&>th]:py-3">
                            <th scope="col">Order number</th>
                            <th scope="col">Supplier</th>
                            <th scope="col">Requested by</th>
                            <th scope="col">Expected delivery</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-right">Total</th>
                            <th scope="col" class="text-right">
                                Receiving progress
                            </th>
                            <th scope="col" class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-if="purchaseOrders.data.length === 0">
                            <td
                                colspan="8"
                                class="px-4 py-12 text-center text-sm text-muted-foreground"
                            >
                                <p class="font-semibold text-foreground">
                                    {{ emptyTitle }}
                                </p>
                                <p class="mt-1">{{ emptyDescription }}</p>
                            </td>
                        </tr>

                        <tr
                            v-for="purchaseOrder in purchaseOrders.data"
                            :key="purchaseOrder.id"
                            class="transition-colors hover:bg-muted/30 [&>td]:px-4 [&>td]:py-3.5"
                        >
                            <td class="whitespace-nowrap">
                                <AdminCodeBadge
                                    :value="purchaseOrder.po_number"
                                />
                            </td>
                            <td
                                class="max-w-64 font-medium wrap-break-word text-foreground"
                            >
                                {{ purchaseOrder.supplier?.name ?? '—' }}
                            </td>
                            <td
                                class="max-w-48 wrap-break-word text-muted-foreground"
                            >
                                {{ purchaseOrder.requester?.name ?? '—' }}
                            </td>
                            <td
                                class="whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{
                                    formatDate(
                                        purchaseOrder.expected_delivery_at,
                                    )
                                }}
                            </td>
                            <td class="whitespace-nowrap">
                                <span
                                    class="prism-pill"
                                    :class="
                                        statusToneClass(purchaseOrder.status)
                                    "
                                >
                                    <span
                                        class="h-1.5 w-1.5 shrink-0 rounded-full bg-current"
                                    />
                                    <span>{{
                                        statusLabel(purchaseOrder.status)
                                    }}</span>
                                </span>
                            </td>
                            <td
                                class="text-right font-mono font-semibold whitespace-nowrap text-foreground tabular-nums"
                            >
                                {{
                                    formatPhilippinePeso(
                                        purchaseOrder.total_amount,
                                    )
                                }}
                            </td>
                            <td class="text-right">
                                <div
                                    class="inline-flex min-w-28 items-center justify-end gap-2"
                                >
                                    <div
                                        class="h-1.5 w-16 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        aria-label="Receiving progress"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        :aria-valuenow="
                                            purchaseOrder.progress_pct
                                        "
                                    >
                                        <div
                                            class="h-full rounded-full bg-primary"
                                            :style="{
                                                width: `${purchaseOrder.progress_pct}%`,
                                            }"
                                        />
                                    </div>
                                    <span
                                        class="font-mono text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{ purchaseOrder.progress_pct }}%
                                    </span>
                                </div>
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    as-child
                                    class="text-muted-foreground hover:text-foreground"
                                >
                                    <Link
                                        :href="
                                            purchaseOrdersShow(purchaseOrder.id)
                                        "
                                    >
                                        <Eye class="size-4" />
                                        <span>View details</span>
                                    </Link>
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <AdminPagination :links="purchaseOrders.links" />
    </div>
</template>
