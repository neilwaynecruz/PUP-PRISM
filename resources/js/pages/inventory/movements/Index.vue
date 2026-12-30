<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowDownRight,
    ArrowUpDown,
    ArrowUpRight,
    BookOpen,
    ClipboardCheck,
    Download,
    Eye,
    FileSpreadsheet,
    Filter,
    RotateCcw,
    Search,
    SlidersHorizontal,
} from 'lucide-vue-next';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    reactive,
    ref,
    watch,
} from 'vue';
import StockMovementController from '@/actions/App/Http/Controllers/Inventory/StockMovementController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ProductSelectDialog from '@/components/inventory/ProductSelectDialog.vue';
import type { ProductLookupItem } from '@/components/inventory/ProductSelectDialog.vue';
import { Badge } from '@/components/ui/badge';

const QrScannerDialog = defineAsyncComponent(
    () => import('@/components/inventory/QrScannerDialog.vue'),
);
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { addCalendarDays, manilaCalendarDate } from '@/lib/dateFormatting';
import { statusLabel } from '@/lib/statusLabels';
import { index } from '@/routes/inventory/movements';

type MovementRow = {
    id: number;
    movement_type: string;
    reason_code?: string | null;
    qty_delta?: number | null;
    qty_before?: number | null;
    qty_after?: number | null;
    counted_qty?: number | null;
    variance_qty?: number | null;
    performed_at?: string | null;
    ip_address?: string | null;
    notes?: string | null;
    product?: {
        id: number;
        sku: string;
        name: string;
        variant?: string | null;
        unit?: string | null;
    } | null;
    stock_lot?: {
        id: number;
        reference_no?: string | null;
        received_at?: string | null;
        expires_at?: string | null;
    } | null;
    asset?: { id: number; tag_code: string; status: string } | null;
    performed_by?: { id: number; name: string; email: string } | null;
    accountable_position?: {
        title: string;
        code: string;
        department?: string | null;
    } | null;
};

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedMovements = {
    data: MovementRow[];
    links: PaginationLink[];
    current_page?: number;
    last_page?: number;
    total?: number;
    meta?: {
        current_page?: number;
        last_page?: number;
        total?: number;
    };
};

type UserOption = {
    id: number;
    name: string;
    email: string;
};

type ProductOption = {
    id: number;
    sku: string;
    name: string;
    category?: string | null;
    on_hand_qty?: number;
    reorder_threshold?: number;
};

type ReasonCodeOption = {
    value: string;
    label: string;
};

const props = defineProps<{
    filters: {
        type: string;
        search: string;
        date_from?: string | null;
        date_to?: string | null;
        performed_by?: number | null;
        sort: string;
        direction: string;
    };
    movements: PaginatedMovements;
    users: UserOption[];
    products: ProductOption[];
    adjustmentReasonCodes: ReasonCodeOption[];
    cycleCountReasonCodes: ReasonCodeOption[];
    exportUrls: {
        csv: string;
        pdf: string;
    };
}>();

defineOptions({
    name: 'StockMovementIndexPage',
    layout: {
        breadcrumbs: [
            { title: 'Stock history', href: StockMovementController.index() },
        ],
    },
});

const totalMovementCount = computed(
    () =>
        props.movements.total ??
        props.movements.meta?.total ??
        props.movements.data.length,
);

const currentMovementPage = computed(
    () =>
        props.movements.current_page ?? props.movements.meta?.current_page ?? 1,
);

const lastMovementPage = computed(
    () => props.movements.last_page ?? props.movements.meta?.last_page ?? 1,
);

const filterState = reactive({
    type: props.filters.type ?? '',
    search: props.filters.search ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
    performed_by: props.filters.performed_by
        ? String(props.filters.performed_by)
        : '',
    sort: props.filters.sort ?? 'performed_at',
    direction: props.filters.direction ?? 'desc',
});

// ============================================================================
// Manual Adjustment & Cycle Count Interactive State
// ============================================================================
const adjustProductId = ref('');
const adjustQtyDelta = ref('');
const adjustReasonCode = ref(props.adjustmentReasonCodes[0]?.value ?? '');
const adjustNotes = ref('');

const cycleProductId = ref('');
const cycleCountedQty = ref('');
const cycleReasonCode = ref(props.cycleCountReasonCodes[0]?.value ?? '');
const cycleNotes = ref('');

const isCatalogOpen = ref(false);
const catalogTarget = ref<'adjust' | 'cycle'>('adjust');

const selectedAdjustProduct = computed<ProductOption | null>(() => {
    const id = Number(adjustProductId.value || 0);

    if (!id) {
        return null;
    }

    return props.products.find((p) => p.id === id) ?? null;
});

const projectedAdjustStock = computed<number | null>(() => {
    if (!selectedAdjustProduct.value || adjustQtyDelta.value === '') {
        return null;
    }

    const delta = Number(adjustQtyDelta.value);

    if (!Number.isFinite(delta)) {
        return null;
    }

    return (selectedAdjustProduct.value.on_hand_qty ?? 0) + delta;
});

const selectedCycleProduct = computed<ProductOption | null>(() => {
    const id = Number(cycleProductId.value || 0);

    if (!id) {
        return null;
    }

    return props.products.find((p) => p.id === id) ?? null;
});

const calculatedCycleVariance = computed<number | null>(() => {
    if (!selectedCycleProduct.value || cycleCountedQty.value === '') {
        return null;
    }

    const counted = Number(cycleCountedQty.value);

    if (!Number.isFinite(counted)) {
        return null;
    }

    return counted - (selectedCycleProduct.value.on_hand_qty ?? 0);
});

function openCatalogFor(target: 'adjust' | 'cycle'): void {
    catalogTarget.value = target;
    isCatalogOpen.value = true;
}

function handleCatalogSelect(lookupItem: ProductLookupItem): void {
    const matched = props.products.find(
        (p) =>
            p.id === lookupItem.id ||
            p.sku.toLowerCase() === lookupItem.sku.toLowerCase(),
    );

    if (!matched) {
        return;
    }

    if (catalogTarget.value === 'adjust') {
        adjustProductId.value = String(matched.id);
    } else {
        cycleProductId.value = String(matched.id);
    }
}

function handleScanFor(target: 'adjust' | 'cycle', rawCode: string): void {
    const cleaned = rawCode.trim().toLowerCase();
    const matched = props.products.find((p) => p.sku.toLowerCase() === cleaned);

    if (!matched) {
        return;
    }

    if (target === 'adjust') {
        adjustProductId.value = String(matched.id);
    } else {
        cycleProductId.value = String(matched.id);
    }
}

// ============================================================================
// Filters, Sorting & Date Presets
// ============================================================================
const activeFilterCount = computed(() => {
    let count = 0;

    if (filterState.type) {
        count += 1;
    }

    if (filterState.search.trim()) {
        count += 1;
    }

    if (filterState.date_from) {
        count += 1;
    }

    if (filterState.date_to) {
        count += 1;
    }

    if (filterState.performed_by) {
        count += 1;
    }

    return count;
});

const hasAppliedFilters = computed(() =>
    Boolean(
        props.filters.type ||
        props.filters.search ||
        props.filters.date_from ||
        props.filters.date_to ||
        props.filters.performed_by,
    ),
);

const emptyStateTitle = computed(() =>
    hasAppliedFilters.value
        ? 'No matching stock changes'
        : 'No stock changes yet',
);

const emptyStateDescription = computed(() =>
    hasAppliedFilters.value
        ? 'Try a different search or clear your filters.'
        : 'Changes appear here when stock is received, released, adjusted, or counted.',
);

function applyFilters(): void {
    router.get(
        index().url,
        {
            type: filterState.type || undefined,
            search: filterState.search || undefined,
            date_from: filterState.date_from || undefined,
            date_to: filterState.date_to || undefined,
            performed_by: filterState.performed_by
                ? Number(filterState.performed_by)
                : undefined,
            sort:
                filterState.sort !== 'performed_at'
                    ? filterState.sort
                    : undefined,
            direction:
                filterState.direction !== 'desc'
                    ? filterState.direction
                    : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function resetFilters(): void {
    filterState.type = '';
    filterState.search = '';
    filterState.date_from = '';
    filterState.date_to = '';
    filterState.performed_by = '';
    filterState.sort = 'performed_at';
    filterState.direction = 'desc';
    applyFilters();
}

function applyDatePreset(
    preset: 'today' | '7d' | '30d' | 'month' | 'all',
): void {
    const todayIso = manilaCalendarDate();

    if (preset === 'all') {
        filterState.date_from = '';
        filterState.date_to = '';
    } else if (preset === 'today') {
        filterState.date_from = todayIso;
        filterState.date_to = todayIso;
    } else if (preset === '7d') {
        filterState.date_from = addCalendarDays(todayIso, -7);
        filterState.date_to = todayIso;
    } else if (preset === '30d') {
        filterState.date_from = addCalendarDays(todayIso, -30);
        filterState.date_to = todayIso;
    } else if (preset === 'month') {
        filterState.date_from = `${todayIso.slice(0, 7)}-01`;
        filterState.date_to = todayIso;
    }

    applyFilters();
}

function toggleSort(column: string): void {
    if (filterState.sort === column) {
        filterState.direction =
            filterState.direction === 'asc' ? 'desc' : 'asc';
    } else {
        filterState.sort = column;
        filterState.direction = 'desc';
    }

    applyFilters();
}

function sortIndicator(column: string): string {
    if (filterState.sort !== column) {
        return '';
    }

    return filterState.direction === 'asc' ? '↑' : '↓';
}

function ariaSortFor(column: string): 'ascending' | 'descending' | 'none' {
    if (filterState.sort !== column) {
        return 'none';
    }

    return filterState.direction === 'asc' ? 'ascending' : 'descending';
}

// ============================================================================
// Page KPI Stats & Formatting
// ============================================================================
const pageStats = computed(() => {
    let inflows = 0;
    let outflows = 0;
    let reconciliations = 0;

    props.movements.data.forEach((m) => {
        if (m.movement_type === 'receive' || m.movement_type === 'return') {
            inflows += 1;
        } else if (
            m.movement_type === 'issue' ||
            m.movement_type === 'dispose'
        ) {
            outflows += 1;
        } else {
            reconciliations += 1;
        }
    });

    return { inflows, outflows, reconciliations };
});

function movementLabel(type: string): string {
    const labels: Record<string, string> = {
        receive: 'Received',
        issue: 'Released',
        transfer: 'Transferred',
        return: 'Returned',
        condemn: 'For disposal',
        dispose: 'Disposed',
        maintenance: 'Maintenance',
        adjustment: 'Adjusted',
        cycle_count: 'Counted',
    };

    return labels[type] ?? statusLabel(type);
}

function movementBadgeClass(type: string): string {
    switch (type) {
        case 'receive':
        case 'return':
            return 'border-status-success/30 bg-status-success/10 text-status-success';
        case 'issue':
            return 'border-status-warning/30 bg-status-warning/10 text-status-warning';
        case 'adjustment':
        case 'cycle_count':
            return 'border-status-info/30 bg-status-info/10 text-status-info';
        case 'condemn':
        case 'dispose':
            return 'border-status-danger/30 bg-status-danger/10 text-status-danger';
        default:
            return 'border-border bg-muted/50 text-foreground';
    }
}

function formatDate(value?: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString();
}

const reasonLabels: Record<string, string> = {
    data_correction: 'Record correction',
    found_stock: 'Found stock',
    damaged: 'Damaged stock',
    expired: 'Expired stock',
    return_to_stock: 'Returned to stock',
    shrinkage: 'Missing stock',
    routine_count: 'Routine count',
    spot_check: 'Spot check',
    variance_review: 'Difference review',
};

function formatReasonCode(value?: string | null): string {
    if (!value) {
        return '—';
    }

    return reasonLabels[value] ?? statusLabel(value);
}

// ============================================================================
// Audit Detail Modal
// ============================================================================
const inspectedMovement = ref<MovementRow | null>(null);

let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch(
    () => filterState.search,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            applyFilters();
        }, 300);
    },
);

onBeforeUnmount(() => {
    clearTimeout(searchTimer);
});
</script>

<template>
    <div class="prism-page" data-testid="movements-index-page">
        <Head title="Stock history" />

        <!-- Header -->
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Stock history"
                description="See when stock was received, released, transferred, adjusted, or counted. Exports include only the changes that match your filters."
            />
            <div class="prism-actions">
                <Button as-child variant="outline" size="sm">
                    <a :href="exportUrls.csv">
                        <FileSpreadsheet class="size-4" />
                        Export CSV
                    </a>
                </Button>
                <Button as-child variant="outline" size="sm">
                    <a :href="exportUrls.pdf">
                        <Download class="size-4" />
                        Export PDF
                    </a>
                </Button>
            </div>
        </div>

        <!-- Summary -->
        <div
            class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4 [&>div]:p-3 sm:[&>div]:p-4"
        >
            <div class="prism-panel">
                <div class="text-xs text-muted-foreground">
                    Total stock changes
                </div>
                <div class="mt-1 text-xl font-semibold tabular-nums">
                    {{ totalMovementCount }}
                </div>
            </div>
            <div class="prism-panel">
                <div
                    class="flex items-start gap-1.5 text-xs text-muted-foreground"
                >
                    <ArrowUpRight class="size-4 shrink-0 text-status-success" />
                    <span class="min-w-0">Received and returned</span>
                </div>
                <div
                    class="mt-1 text-xl font-semibold text-status-success tabular-nums"
                >
                    {{ pageStats.inflows }}
                </div>
                <div class="text-xs text-muted-foreground">On this page</div>
            </div>
            <div class="prism-panel">
                <div
                    class="flex items-start gap-1.5 text-xs text-muted-foreground"
                >
                    <ArrowDownRight
                        class="size-4 shrink-0 text-status-warning"
                    />
                    <span class="min-w-0">Released and disposed</span>
                </div>
                <div
                    class="mt-1 text-xl font-semibold text-status-warning tabular-nums"
                >
                    {{ pageStats.outflows }}
                </div>
                <div class="text-xs text-muted-foreground">On this page</div>
            </div>
            <div class="prism-panel">
                <div
                    class="flex items-start gap-1.5 text-xs text-muted-foreground"
                >
                    <ClipboardCheck class="size-4 shrink-0 text-status-info" />
                    <span class="min-w-0">Adjustments, counts, and other</span>
                </div>
                <div
                    class="mt-1 text-xl font-semibold text-status-info tabular-nums"
                >
                    {{ pageStats.reconciliations }}
                </div>
                <div class="text-xs text-muted-foreground">On this page</div>
            </div>
        </div>

        <!-- Stock adjustment and count forms -->
        <div class="grid grid-cols-1 gap-5 sm:gap-6 xl:grid-cols-2">
            <Form
                v-bind="StockMovementController.adjust.form()"
                v-slot="{ errors, processing }"
                class="prism-panel prism-panel-body flex flex-col justify-between gap-6"
            >
                <div class="space-y-4">
                    <div
                        class="flex flex-col gap-3 border-b border-border pb-4 lg:flex-row lg:items-center lg:justify-between xl:flex-col xl:items-stretch"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <div class="prism-icon-box">
                                <SlidersHorizontal class="size-5" />
                            </div>
                            <div class="min-w-0 space-y-1">
                                <h2 class="prism-section-title">
                                    Adjust stock
                                </h2>
                                <p class="text-sm text-muted-foreground">
                                    Add or remove a quantity and explain why.
                                </p>
                            </div>
                        </div>

                        <div class="prism-actions shrink-0">
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="openCatalogFor('adjust')"
                            >
                                <BookOpen class="size-4" />
                                Browse products
                            </Button>
                            <QrScannerDialog
                                button-label="Scan QR code"
                                button-size="sm"
                                title="Scan a product QR code"
                                description="Scan the QR code on a supply to adjust its stock."
                                @scanned="handleScanFor('adjust', $event)"
                            />
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-4 sm:grid-cols-3 md:grid-cols-1 lg:grid-cols-3"
                    >
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2 sm:col-span-2 md:col-span-1 lg:col-span-2"
                        >
                            <Label for="adjustment-product-id">Supply</Label>
                            <select
                                id="adjustment-product-id"
                                v-model="adjustProductId"
                                name="product_id"
                                required
                                class="prism-field max-w-full truncate"
                            >
                                <option value="">Select a supply</option>
                                <option
                                    v-for="product in products"
                                    :key="product.id"
                                    :value="String(product.id)"
                                >
                                    {{ product.sku }} - {{ product.name }} (In
                                    stock: {{ product.on_hand_qty ?? 0 }})
                                </option>
                            </select>
                            <InputError :message="errors.product_id" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="adjustment-qty-delta"
                                >Quantity change</Label
                            >
                            <Input
                                id="adjustment-qty-delta"
                                v-model="adjustQtyDelta"
                                name="qty_delta"
                                type="number"
                                step="1"
                                placeholder="-3 or 12"
                                required
                                aria-describedby="adjustment-qty-help"
                                class="rounded-lg tabular-nums"
                            />
                            <InputError :message="errors.qty_delta" />
                        </div>
                        <p
                            id="adjustment-qty-help"
                            class="-mt-2 text-xs text-muted-foreground sm:col-span-full"
                        >
                            Use a positive number to add stock and a negative
                            number to remove it.
                        </p>
                    </div>

                    <div
                        v-if="selectedAdjustProduct"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2 text-xs tabular-nums"
                        :class="
                            projectedAdjustStock !== null &&
                            projectedAdjustStock < 0
                                ? 'border-status-danger/30 bg-status-danger/10 text-status-danger'
                                : 'border-border bg-muted/40 text-muted-foreground'
                        "
                    >
                        <span>
                            In stock:
                            <strong class="text-foreground">{{
                                selectedAdjustProduct.on_hand_qty ?? 0
                            }}</strong>
                        </span>
                        <span
                            v-if="projectedAdjustStock !== null"
                            class="font-medium"
                        >
                            After adjustment:
                            <strong
                                :class="
                                    projectedAdjustStock < 0
                                        ? 'text-status-danger'
                                        : 'text-primary'
                                "
                            >
                                {{ projectedAdjustStock }}
                            </strong>
                            <span v-if="projectedAdjustStock < 0">
                                (stock can't go below 0)
                            </span>
                        </span>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="adjustment-reason-code">Reason</Label>
                            <select
                                id="adjustment-reason-code"
                                v-model="adjustReasonCode"
                                name="reason_code"
                                required
                                class="prism-field max-w-full truncate"
                            >
                                <option
                                    v-for="reason in adjustmentReasonCodes"
                                    :key="reason.value"
                                    :value="reason.value"
                                >
                                    {{
                                        reasonLabels[reason.value] ??
                                        reason.label
                                    }}
                                </option>
                            </select>
                            <InputError :message="errors.reason_code" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="adjustment-notes">Notes</Label>
                            <Input
                                id="adjustment-notes"
                                v-model="adjustNotes"
                                name="notes"
                                required
                                placeholder="Explain why the stock changed"
                                class="rounded-lg"
                            />
                            <InputError :message="errors.notes" />
                        </div>
                    </div>
                </div>

                <div class="prism-actions sm:justify-end">
                    <Button type="submit" :disabled="processing">
                        {{ processing ? 'Saving…' : 'Save adjustment' }}
                    </Button>
                </div>
            </Form>

            <Form
                v-bind="StockMovementController.cycleCount.form()"
                v-slot="{ errors, processing }"
                class="prism-panel prism-panel-body flex flex-col justify-between gap-6"
            >
                <div class="space-y-4">
                    <div
                        class="flex flex-col gap-3 border-b border-border pb-4 lg:flex-row lg:items-center lg:justify-between xl:flex-col xl:items-stretch"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <div class="prism-icon-box">
                                <ClipboardCheck class="size-5" />
                            </div>
                            <div class="min-w-0 space-y-1">
                                <h2 class="prism-section-title">
                                    Record a stock count
                                </h2>
                                <p class="text-sm text-muted-foreground">
                                    Enter what you counted to update the stock
                                    right away.
                                </p>
                            </div>
                        </div>

                        <div class="prism-actions shrink-0">
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="openCatalogFor('cycle')"
                            >
                                <BookOpen class="size-4" />
                                Browse products
                            </Button>
                            <QrScannerDialog
                                button-label="Scan QR code"
                                button-size="sm"
                                title="Scan a product QR code"
                                description="Scan the QR code on a supply to record its count."
                                @scanned="handleScanFor('cycle', $event)"
                            />
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-4 sm:grid-cols-3 md:grid-cols-1 lg:grid-cols-3"
                    >
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2 sm:col-span-2 md:col-span-1 lg:col-span-2"
                        >
                            <Label for="cycle-count-product-id">Supply</Label>
                            <select
                                id="cycle-count-product-id"
                                v-model="cycleProductId"
                                name="product_id"
                                required
                                class="prism-field max-w-full truncate"
                            >
                                <option value="">Select a supply</option>
                                <option
                                    v-for="product in products"
                                    :key="product.id"
                                    :value="String(product.id)"
                                >
                                    {{ product.sku }} - {{ product.name }} (In
                                    stock: {{ product.on_hand_qty ?? 0 }})
                                </option>
                            </select>
                            <InputError :message="errors.product_id" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="cycle-counted-qty"
                                >Counted quantity</Label
                            >
                            <Input
                                id="cycle-counted-qty"
                                v-model="cycleCountedQty"
                                name="counted_qty"
                                type="number"
                                min="0"
                                step="1"
                                placeholder="0"
                                required
                                aria-describedby="cycle-counted-qty-help"
                                class="rounded-lg tabular-nums"
                            />
                            <InputError :message="errors.counted_qty" />
                        </div>
                        <p
                            id="cycle-counted-qty-help"
                            class="-mt-2 text-xs text-muted-foreground sm:col-span-full"
                        >
                            PRISM records any difference between your count and
                            the current stock.
                        </p>
                    </div>

                    <div
                        v-if="selectedCycleProduct"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground tabular-nums"
                    >
                        <span>
                            In stock:
                            <strong class="text-foreground">{{
                                selectedCycleProduct.on_hand_qty ?? 0
                            }}</strong>
                        </span>
                        <span
                            v-if="calculatedCycleVariance !== null"
                            class="font-medium"
                        >
                            Difference:
                            <strong
                                :class="
                                    calculatedCycleVariance > 0
                                        ? 'text-status-success'
                                        : calculatedCycleVariance < 0
                                          ? 'text-status-warning'
                                          : 'text-foreground'
                                "
                            >
                                {{
                                    calculatedCycleVariance > 0
                                        ? `+${calculatedCycleVariance}`
                                        : calculatedCycleVariance
                                }}
                            </strong>
                        </span>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="cycle-reason-code">Reason</Label>
                            <select
                                id="cycle-reason-code"
                                v-model="cycleReasonCode"
                                name="reason_code"
                                required
                                class="prism-field max-w-full truncate"
                            >
                                <option
                                    v-for="reason in cycleCountReasonCodes"
                                    :key="reason.value"
                                    :value="reason.value"
                                >
                                    {{
                                        reasonLabels[reason.value] ??
                                        reason.label
                                    }}
                                </option>
                            </select>
                            <InputError :message="errors.reason_code" />
                        </div>

                        <div
                            class="grid min-w-0 grid-cols-1 content-start gap-2"
                        >
                            <Label for="cycle-notes">Notes</Label>
                            <Input
                                id="cycle-notes"
                                v-model="cycleNotes"
                                name="notes"
                                required
                                placeholder="Where you counted and anything you noticed"
                                class="rounded-lg"
                            />
                            <InputError :message="errors.notes" />
                        </div>
                    </div>
                </div>

                <div class="prism-actions sm:justify-end">
                    <Button type="submit" :disabled="processing">
                        {{ processing ? 'Saving…' : 'Save count' }}
                    </Button>
                </div>
            </Form>
        </div>

        <!-- Search and filters -->
        <section class="prism-panel prism-panel-body">
            <div
                class="mb-4 flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <Filter class="size-4 shrink-0 text-primary" />
                    <span class="prism-section-title">Filters</span>
                    <Badge
                        v-if="activeFilterCount > 0"
                        variant="secondary"
                        class="shrink-0 text-xs whitespace-nowrap tabular-nums"
                    >
                        {{ activeFilterCount }} active
                    </Badge>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="w-full text-xs text-muted-foreground sm:w-auto"
                        >Date range</span
                    >
                    <button
                        type="button"
                        class="min-h-11 cursor-pointer rounded-lg border border-border bg-muted/40 px-3 text-xs font-medium whitespace-nowrap transition-colors hover:bg-muted sm:min-h-8"
                        @click="applyDatePreset('today')"
                    >
                        Today
                    </button>
                    <button
                        type="button"
                        class="min-h-11 cursor-pointer rounded-lg border border-border bg-muted/40 px-3 text-xs font-medium whitespace-nowrap transition-colors hover:bg-muted sm:min-h-8"
                        @click="applyDatePreset('7d')"
                    >
                        Last 7 days
                    </button>
                    <button
                        type="button"
                        class="min-h-11 cursor-pointer rounded-lg border border-border bg-muted/40 px-3 text-xs font-medium whitespace-nowrap transition-colors hover:bg-muted sm:min-h-8"
                        @click="applyDatePreset('month')"
                    >
                        This month
                    </button>
                    <button
                        type="button"
                        class="min-h-11 cursor-pointer rounded-lg border border-border bg-muted/40 px-3 text-xs font-medium whitespace-nowrap transition-colors hover:bg-muted sm:min-h-8"
                        @click="applyDatePreset('30d')"
                    >
                        Last 30 days
                    </button>
                    <Button
                        v-if="activeFilterCount > 0"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="text-primary"
                        @click="resetFilters"
                    >
                        <RotateCcw class="size-4" />
                        Clear filters
                    </Button>
                </div>
            </div>

            <div
                class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 [&>div]:grid [&>div]:min-w-0 [&>div]:grid-cols-1 [&>div]:content-start [&>div]:gap-2"
            >
                <div class="sm:col-span-full">
                    <Label for="movement-search">Search</Label>
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id="movement-search"
                            v-model="filterState.search"
                            aria-label="Search stock history"
                            aria-describedby="movement-search-help"
                            placeholder="Name or product code"
                            class="rounded-lg pl-9"
                        />
                    </div>
                    <p
                        id="movement-search-help"
                        class="text-xs text-muted-foreground"
                    >
                        You can also search by asset tag, batch number, user, or
                        notes.
                    </p>
                </div>

                <div>
                    <Label for="movement-type">Type</Label>
                    <select
                        id="movement-type"
                        v-model="filterState.type"
                        class="prism-field max-w-full truncate"
                        @change="applyFilters"
                    >
                        <option value="">All types</option>
                        <option value="receive">Received</option>
                        <option value="issue">Released</option>
                        <option value="transfer">Transferred</option>
                        <option value="return">Returned</option>
                        <option value="dispose">Disposed</option>
                        <option value="maintenance">Maintenance</option>
                        <option value="adjustment">Adjusted</option>
                        <option value="cycle_count">Counted</option>
                    </select>
                </div>

                <div>
                    <Label for="movement-user">Done by</Label>
                    <select
                        id="movement-user"
                        v-model="filterState.performed_by"
                        class="prism-field max-w-full truncate"
                        @change="applyFilters"
                    >
                        <option value="">All users</option>
                        <option
                            v-for="user in users"
                            :key="user.id"
                            :value="String(user.id)"
                        >
                            {{ user.name }}
                        </option>
                    </select>
                </div>

                <div>
                    <Label for="movement-date-from">From</Label>
                    <Input
                        id="movement-date-from"
                        v-model="filterState.date_from"
                        type="date"
                        class="rounded-lg"
                        @change="applyFilters"
                    />
                </div>

                <div>
                    <Label for="movement-date-to">To</Label>
                    <Input
                        id="movement-date-to"
                        v-model="filterState.date_to"
                        type="date"
                        class="rounded-lg"
                        @change="applyFilters"
                    />
                </div>
            </div>
        </section>

        <!-- Mobile cards -->
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:hidden">
            <article
                v-for="m in movements.data"
                :key="`mobile-${m.id}`"
                class="prism-panel flex flex-col p-4"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0 flex-1 basis-36 wrap-break-word">
                        <div class="text-sm font-semibold">
                            {{
                                m.product
                                    ? `${m.product.sku} - ${m.product.name}`
                                    : 'No product'
                            }}
                        </div>
                        <div
                            class="mt-1 text-xs text-muted-foreground tabular-nums"
                        >
                            {{ formatDate(m.performed_at) }}
                        </div>
                    </div>
                    <span
                        class="prism-pill"
                        :class="movementBadgeClass(m.movement_type)"
                    >
                        {{ movementLabel(m.movement_type) }}
                    </span>
                </div>

                <dl
                    class="mt-4 grid grid-cols-2 gap-3 text-xs [&_dd]:mt-0.5 [&_dd]:wrap-break-word [&>div]:min-w-0"
                >
                    <div>
                        <dt class="text-muted-foreground">Quantity change</dt>
                        <dd class="font-semibold tabular-nums">
                            {{
                                m.qty_delta !== null &&
                                m.qty_delta !== undefined
                                    ? m.qty_delta > 0
                                        ? `+${m.qty_delta}`
                                        : m.qty_delta
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Reason</dt>
                        <dd>{{ formatReasonCode(m.reason_code) }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{
                                m.asset
                                    ? 'Asset tag'
                                    : m.stock_lot?.reference_no
                                      ? 'Batch number'
                                      : 'Asset tag or batch'
                            }}
                        </dt>
                        <dd class="font-mono">
                            {{
                                m.asset?.tag_code ??
                                m.stock_lot?.reference_no ??
                                '—'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Done by</dt>
                        <dd>{{ m.performed_by?.name ?? '—' }}</dd>
                    </div>
                </dl>

                <div
                    v-if="m.notes"
                    class="mt-3 rounded-lg bg-muted/50 p-2 text-xs wrap-break-word text-muted-foreground"
                >
                    {{ m.notes }}
                </div>

                <div class="mt-auto pt-3">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="w-full"
                        @click="inspectedMovement = m"
                    >
                        <Eye class="size-4" />
                        View details
                    </Button>
                </div>
            </article>

            <div
                v-if="movements.data.length === 0"
                class="prism-panel px-4 py-10 text-center sm:col-span-full"
            >
                <p class="text-sm font-medium text-foreground">
                    {{ emptyStateTitle }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ emptyStateDescription }}
                </p>
            </div>
        </div>

        <!-- Desktop table -->
        <div class="prism-panel hidden overflow-hidden md:block">
            <div class="prism-table-scroll">
                <table
                    class="w-full text-left text-sm"
                    :class="{ 'min-w-[1080px]': movements.data.length > 0 }"
                >
                    <thead class="border-b border-border">
                        <tr>
                            <th
                                class="px-4 py-2"
                                :aria-sort="ariaSortFor('performed_at')"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-8 cursor-pointer items-center gap-1 font-semibold hover:text-foreground"
                                    @click="toggleSort('performed_at')"
                                >
                                    <span>Date and time</span>
                                    <span v-if="sortIndicator('performed_at')">
                                        {{ sortIndicator('performed_at') }}
                                    </span>
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-60"
                                    />
                                </button>
                            </th>
                            <th
                                class="px-3 py-2"
                                :aria-sort="ariaSortFor('movement_type')"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-8 cursor-pointer items-center gap-1 font-semibold hover:text-foreground"
                                    @click="toggleSort('movement_type')"
                                >
                                    <span>Type</span>
                                    <span v-if="sortIndicator('movement_type')">
                                        {{ sortIndicator('movement_type') }}
                                    </span>
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-60"
                                    />
                                </button>
                            </th>
                            <th class="px-4 py-2">Product</th>
                            <th
                                class="px-3 py-2 text-right"
                                :aria-sort="ariaSortFor('qty_delta')"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-8 cursor-pointer items-center gap-1 font-semibold hover:text-foreground"
                                    @click="toggleSort('qty_delta')"
                                >
                                    <span>Quantity change</span>
                                    <span v-if="sortIndicator('qty_delta')">
                                        {{ sortIndicator('qty_delta') }}
                                    </span>
                                    <ArrowUpDown
                                        v-else
                                        class="size-3 opacity-60"
                                    />
                                </button>
                            </th>
                            <th class="px-3 py-2">Reason and notes</th>
                            <th class="px-3 py-2">Done by</th>
                            <th class="px-4 py-2 text-right">Actions</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="m in movements.data"
                            :key="m.id"
                            class="transition-colors hover:bg-muted/30"
                        >
                            <td
                                class="px-4 py-3.5 text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ formatDate(m.performed_at) }}
                            </td>

                            <td class="px-3 py-3.5 whitespace-nowrap">
                                <span
                                    class="prism-pill"
                                    :class="movementBadgeClass(m.movement_type)"
                                >
                                    {{ movementLabel(m.movement_type) }}
                                </span>
                            </td>

                            <td class="min-w-60 px-4 py-3.5">
                                <template v-if="m.product">
                                    <div
                                        class="font-semibold wrap-break-word text-foreground"
                                    >
                                        {{ m.product.name }}
                                    </div>
                                    <div
                                        class="mt-1 flex flex-wrap items-center gap-1.5 text-xs"
                                    >
                                        <Badge
                                            variant="outline"
                                            class="px-1.5 font-mono text-xs"
                                            title="Product code"
                                        >
                                            {{ m.product.sku }}
                                        </Badge>
                                        <span
                                            v-if="m.product.variant"
                                            class="text-muted-foreground"
                                        >
                                            {{ m.product.variant }}
                                        </span>
                                        <span
                                            v-if="m.product.unit"
                                            class="text-muted-foreground"
                                        >
                                            · {{ m.product.unit }}
                                        </span>
                                        <Badge
                                            v-if="m.stock_lot?.reference_no"
                                            variant="secondary"
                                            class="px-1.5 font-mono text-xs"
                                            title="Batch number"
                                        >
                                            Batch:
                                            {{ m.stock_lot.reference_no }}
                                        </Badge>
                                        <Badge
                                            v-if="m.asset"
                                            variant="secondary"
                                            class="px-1.5 font-mono text-xs"
                                            title="Asset tag"
                                        >
                                            Asset tag: {{ m.asset.tag_code }}
                                        </Badge>
                                    </div>
                                </template>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>

                            <td
                                class="px-3 py-3.5 text-right whitespace-nowrap tabular-nums"
                            >
                                <div class="flex items-center justify-end">
                                    <span
                                        v-if="
                                            m.qty_delta !== null &&
                                            m.qty_delta !== undefined
                                        "
                                        class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold"
                                        :class="
                                            m.qty_delta > 0
                                                ? 'bg-status-success/10 text-status-success'
                                                : m.qty_delta < 0
                                                  ? 'bg-status-danger/10 text-status-danger'
                                                  : 'bg-muted text-muted-foreground'
                                        "
                                    >
                                        {{
                                            m.qty_delta > 0
                                                ? `+${m.qty_delta}`
                                                : m.qty_delta
                                        }}
                                    </span>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                        >—</span
                                    >
                                </div>
                                <div
                                    v-if="
                                        m.qty_before !== null &&
                                        m.qty_before !== undefined
                                    "
                                    class="mt-1 text-xs text-muted-foreground"
                                >
                                    {{ m.qty_before }} →
                                    <strong class="text-foreground">{{
                                        m.qty_after ?? '—'
                                    }}</strong>
                                </div>
                                <div
                                    v-if="
                                        m.counted_qty !== null &&
                                        m.counted_qty !== undefined
                                    "
                                    class="mt-0.5 text-xs text-muted-foreground"
                                >
                                    Counted: {{ m.counted_qty }} (Difference:
                                    {{ m.variance_qty ?? 0 }})
                                </div>
                            </td>

                            <td class="max-w-60 min-w-44 px-3 py-3.5">
                                <div
                                    v-if="m.reason_code"
                                    class="text-xs font-medium text-foreground"
                                >
                                    {{ formatReasonCode(m.reason_code) }}
                                </div>
                                <p
                                    v-if="m.notes"
                                    class="mt-0.5 line-clamp-2 text-xs wrap-break-word text-muted-foreground"
                                    :title="m.notes"
                                >
                                    {{ m.notes }}
                                </p>
                                <span
                                    v-if="!m.reason_code && !m.notes"
                                    class="text-xs text-muted-foreground"
                                >
                                    —
                                </span>
                            </td>

                            <td class="min-w-44 px-3 py-3.5 wrap-break-word">
                                <div
                                    class="text-xs font-medium text-foreground"
                                >
                                    {{ m.performed_by?.name ?? 'System' }}
                                </div>
                                <div
                                    v-if="m.accountable_position"
                                    class="mt-0.5 text-xs text-muted-foreground"
                                >
                                    Assigned to:
                                    {{ m.accountable_position.code }} —
                                    {{ m.accountable_position.title }}
                                </div>
                                <div
                                    v-if="m.ip_address"
                                    class="mt-0.5 font-mono text-xs text-muted-foreground"
                                >
                                    IP: {{ m.ip_address }}
                                </div>
                            </td>

                            <td
                                class="px-4 py-3.5 text-right whitespace-nowrap"
                            >
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    @click="inspectedMovement = m"
                                >
                                    <Eye class="size-4" />
                                    View details
                                </Button>
                            </td>
                        </tr>

                        <tr v-if="movements.data.length === 0">
                            <td colspan="7" class="px-4 py-10 text-center">
                                <p class="text-sm font-medium text-foreground">
                                    {{ emptyStateTitle }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ emptyStateDescription }}
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination -->
        <div
            v-if="lastMovementPage > 1"
            class="prism-panel flex flex-wrap items-center justify-between gap-3 px-4 py-3"
        >
            <div class="text-xs text-muted-foreground tabular-nums">
                Page
                <strong class="text-foreground">{{
                    currentMovementPage
                }}</strong>
                of
                <strong class="text-foreground">{{ lastMovementPage }}</strong>
                ({{ totalMovementCount }} stock changes)
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <template v-for="(link, idx) in movements.links" :key="idx">
                    <Button
                        v-if="link.url"
                        as-child
                        size="sm"
                        :variant="link.active ? 'default' : 'outline'"
                        class="min-w-11 px-2.5 tabular-nums sm:min-w-8"
                    >
                        <Link :href="link.url" preserve-scroll>
                            <span v-html="link.label" />
                        </Link>
                    </Button>
                </template>
            </div>
        </div>

        <ProductSelectDialog
            v-model:open="isCatalogOpen"
            :title="
                catalogTarget === 'adjust'
                    ? 'Select a supply to adjust'
                    : 'Select a supply to count'
            "
            description="Search by name or product code to find a supply."
            type-filter="consumable"
            :only-in-stock-default="false"
            :close-on-select="true"
            @select="handleCatalogSelect"
        />

        <!-- Details dialog -->
        <Dialog
            :open="Boolean(inspectedMovement)"
            @update:open="
                if (!$event) {
                    inspectedMovement = null;
                }
            "
        >
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        Stock change #{{ inspectedMovement?.id }}
                    </DialogTitle>
                    <DialogDescription>
                        See what changed, when, and who made the change.
                    </DialogDescription>
                </DialogHeader>

                <div
                    v-if="inspectedMovement"
                    class="grid min-w-0 grid-cols-1 gap-3 text-sm wrap-break-word"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-muted/40 p-3"
                    >
                        <div class="min-w-0">
                            <div class="font-semibold text-foreground">
                                {{
                                    inspectedMovement.product?.name ??
                                    'No product'
                                }}
                            </div>
                            <div class="mt-0.5 text-xs text-muted-foreground">
                                Product code:
                                <span class="font-mono">{{
                                    inspectedMovement.product?.sku ?? '—'
                                }}</span>
                            </div>
                        </div>
                        <span
                            class="prism-pill"
                            :class="
                                movementBadgeClass(
                                    inspectedMovement.movement_type,
                                )
                            "
                        >
                            {{ movementLabel(inspectedMovement.movement_type) }}
                        </span>
                    </div>

                    <dl
                        class="grid grid-cols-1 gap-3 rounded-lg border border-border p-3 sm:grid-cols-2 sm:p-4 [&_dt]:text-xs [&_dt]:text-muted-foreground [&>div]:min-w-0"
                    >
                        <div>
                            <dt>Date and time</dt>
                            <dd
                                class="mt-0.5 font-medium text-foreground tabular-nums"
                            >
                                {{ formatDate(inspectedMovement.performed_at) }}
                            </dd>
                        </div>
                        <div>
                            <dt>Quantity change</dt>
                            <dd class="mt-0.5 font-semibold tabular-nums">
                                {{
                                    inspectedMovement.qty_delta !== null &&
                                    inspectedMovement.qty_delta !== undefined
                                        ? inspectedMovement.qty_delta > 0
                                            ? `+${inspectedMovement.qty_delta}`
                                            : inspectedMovement.qty_delta
                                        : '—'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>Stock before → after</dt>
                            <dd class="mt-0.5 tabular-nums">
                                {{ inspectedMovement.qty_before ?? '—' }} →
                                {{ inspectedMovement.qty_after ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt>Reason</dt>
                            <dd class="mt-0.5 font-medium">
                                {{
                                    formatReasonCode(
                                        inspectedMovement.reason_code,
                                    )
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>Batch number</dt>
                            <dd class="mt-0.5 font-mono">
                                {{
                                    inspectedMovement.stock_lot?.reference_no ??
                                    '—'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>Asset tag</dt>
                            <dd class="mt-0.5 font-mono">
                                {{ inspectedMovement.asset?.tag_code ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt>Done by</dt>
                            <dd class="mt-0.5 font-medium">
                                {{
                                    inspectedMovement.performed_by?.name ?? '—'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>IP address</dt>
                            <dd class="mt-0.5 font-mono">
                                {{ inspectedMovement.ip_address ?? '—' }}
                            </dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt>Assigned to</dt>
                            <dd class="mt-0.5 font-medium">
                                <template
                                    v-if="
                                        inspectedMovement.accountable_position
                                    "
                                >
                                    {{
                                        inspectedMovement.accountable_position
                                            .code
                                    }}
                                    —
                                    {{
                                        inspectedMovement.accountable_position
                                            .title
                                    }}
                                    <span
                                        v-if="
                                            inspectedMovement
                                                .accountable_position.department
                                        "
                                        class="text-muted-foreground"
                                    >
                                        ({{
                                            inspectedMovement
                                                .accountable_position
                                                .department
                                        }})
                                    </span>
                                </template>
                                <span v-else>—</span>
                            </dd>
                        </div>
                    </dl>

                    <div
                        v-if="inspectedMovement.notes"
                        class="rounded-lg border border-border bg-muted/40 p-3"
                    >
                        <div class="font-semibold text-foreground">Notes</div>
                        <p
                            class="mt-1 whitespace-pre-line text-muted-foreground"
                        >
                            {{ inspectedMovement.notes }}
                        </p>
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="inspectedMovement = null"
                    >
                        Close
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
