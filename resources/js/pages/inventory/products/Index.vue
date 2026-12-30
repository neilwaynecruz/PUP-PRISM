<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Boxes,
    Eye,
    FileSpreadsheet,
    FileText,
    Package,
    Pencil,
    Plus,
    Printer,
    RotateCcw,
    SlidersHorizontal,
    Tag,
    Trash2,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';

import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import ProductBulkAndLabelDialogs from '@/components/inventory/products/ProductBulkAndLabelDialogs.vue';
import ProductDeleteDialog from '@/components/inventory/products/ProductDeleteDialog.vue';
import TableSkeleton from '@/components/TableSkeleton.vue';
import ToastUndo from '@/components/ToastUndo.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useBulkSelection } from '@/composables/useBulkSelection';
import { getGlobalUndoManager } from '@/composables/useUndoManager';
import { shouldApplyDebouncedVisit } from '@/lib/inertiaNavigation';
import { statusLabel } from '@/lib/statusLabels';
import {
    bulkActivate as productsBulkActivate,
    bulkChangeCategory as productsBulkChangeCategory,
    bulkDeactivate as productsBulkDeactivate,
    create as productsCreate,
    destroy as productsDestroy,
    edit as productsEdit,
    index as productsIndex,
    show as productsShow,
    trash as productsTrash,
} from '@/routes/inventory/products';
import { sheet as productLabelsSheet } from '@/routes/inventory/products/labels';

type Option = { id: number; name: string };
type UnitOption = Option & { abbreviation: string };

type ProductRow = {
    id: number;
    sku: string;
    name: string;
    variant: string | null;
    brand: string | null;
    model: string | null;
    color: string | null;
    size: string | null;
    unit_of_measurement: {
        id: number;
        name: string;
        abbreviation: string;
    } | null;
    type: 'asset' | 'consumable';
    is_active: boolean;
    reorder_threshold: number;
    category: string | null;
    origin: string | null;
    supplier: string | null;
    lead_time_days: number | null;
    unit_price: number | null;
    on_hand_qty: number | null;
    assets_count: number;
    can_delete: boolean;
};

type PaginationLink = { url: string | null; label: string; active: boolean };

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

const props = defineProps<{
    filters: {
        search: string;
        type: string;
        category_id: number | null;
        origin_id: number | null;
        supplier_id: number | null;
        unit_of_measurement_id: number | null;
        active: boolean | null;
    };
    products: Paginated<ProductRow>;
    categories: Option[];
    origins: Option[];
    suppliers: Option[];
    unitsOfMeasurement: UnitOption[];
    exportUrls: { csv: string; pdf: string };
    can: { create: boolean; bulkUpdate: boolean };
}>();

defineOptions({
    name: 'InventoryProductIndexPage',
    inheritAttrs: false,
    layout: {
        breadcrumbs: [{ title: 'Products', href: productsIndex() }],
    },
});

// ── Search & Filter State ──
const search = ref(props.filters.search ?? '');
const type = ref(props.filters.type ?? '');
const categoryId = ref<string>(
    props.filters.category_id ? String(props.filters.category_id) : '',
);
const originId = ref<string>(
    props.filters.origin_id ? String(props.filters.origin_id) : '',
);
const supplierId = ref<string>(
    props.filters.supplier_id ? String(props.filters.supplier_id) : '',
);
const unitId = ref<string>(
    props.filters.unit_of_measurement_id
        ? String(props.filters.unit_of_measurement_id)
        : '',
);
const active = ref<string>(
    props.filters.active === null ? '' : props.filters.active ? '1' : '0',
);

const showMobileFilters = ref(false);

const hasActiveFilters = computed(() => {
    return (
        Boolean(search.value.trim()) ||
        Boolean(type.value) ||
        Boolean(categoryId.value) ||
        Boolean(originId.value) ||
        Boolean(supplierId.value) ||
        Boolean(unitId.value) ||
        active.value !== ''
    );
});

const activeFilterCount = computed(() => {
    let count = 0;

    if (search.value.trim()) {
        count++;
    }

    if (type.value) {
        count++;
    }

    if (categoryId.value) {
        count++;
    }

    if (originId.value) {
        count++;
    }

    if (supplierId.value) {
        count++;
    }

    if (unitId.value) {
        count++;
    }

    if (active.value !== '') {
        count++;
    }

    return count;
});

function clearAllFilters(): void {
    search.value = '';
    type.value = '';
    categoryId.value = '';
    originId.value = '';
    supplierId.value = '';
    unitId.value = '';
    active.value = '';
}

// ── Overview Statistics (from current catalog & page context) ──
const stats = computed(() => {
    const list = props.products.data;
    const consumables = list.filter((p) => p.type === 'consumable');
    const assets = list.filter((p) => p.type === 'asset');
    const lowStock = consumables.filter(
        (p) => (p.on_hand_qty ?? 0) <= p.reorder_threshold,
    );
    const inactive = list.filter((p) => !p.is_active);

    return {
        total: props.products.total,
        pageCount: list.length,
        consumablesCount: consumables.length,
        assetsCount: assets.length,
        lowStockCount: lowStock.length,
        inactiveCount: inactive.length,
    };
});

// ── Stock Status Helpers ──
function stockLabel(product: ProductRow): string {
    if (product.type !== 'consumable') {
        return 'Asset tracked';
    }

    const onHand = product.on_hand_qty ?? 0;

    if (onHand <= 0) {
        return 'Out of stock';
    }

    if (onHand <= product.reorder_threshold) {
        return 'Low stock';
    }

    return 'In stock';
}

function stockToneClass(product: ProductRow): string {
    const label = stockLabel(product);

    if (label === 'Out of stock') {
        return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
    }

    if (label === 'Low stock') {
        return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
    }

    return 'border-status-success/25 bg-status-success/10 text-status-success';
}

// ── Delete Dialog ──
const selectedProduct = ref<ProductRow | null>(null);
const deleteDialogOpen = ref(false);
const deleteReason = ref('');
const deleteReasonCustom = ref('');

const deletionReasons = [
    { value: 'No longer needed', label: 'No longer needed' },
    { value: 'Damaged/Defective', label: 'Damaged or defective' },
    { value: 'Data entry error', label: 'Data entry error' },
    { value: 'Duplicate record', label: 'Duplicate record' },
    { value: 'Other', label: 'Other' },
];

const isOtherReason = computed(() => deleteReason.value === 'Other');
const canConfirmDelete = computed(() => {
    if (!deleteReason.value) {
        return false;
    }

    if (deleteReason.value === 'Other' && !deleteReasonCustom.value.trim()) {
        return false;
    }

    return true;
});

function getDeletionReason(): string {
    if (deleteReason.value === 'Other') {
        return deleteReasonCustom.value.trim();
    }

    return deleteReason.value;
}

function openDeleteDialog(product: ProductRow): void {
    selectedProduct.value = product;
    deleteReason.value = '';
    deleteReasonCustom.value = '';
    deleteDialogOpen.value = true;
}

const undoManager = getGlobalUndoManager();

function confirmDelete(): void {
    if (!selectedProduct.value || !canConfirmDelete.value) {
        return;
    }

    const productId = selectedProduct.value.id;
    const productLabel = `${selectedProduct.value.name} (${selectedProduct.value.sku})`;
    const deletionReason = getDeletionReason();
    router.delete(productsDestroy(productId).url, {
        data: { deletion_reason: deletionReason },
        onSuccess: () => {
            deleteDialogOpen.value = false;
            selectedProduct.value = null;
            deleteReason.value = '';
            deleteReasonCustom.value = '';
            undoManager.registerDelete('product', productId, {
                label: productLabel,
                deletionReason,
            });
            router.reload({
                only: ['products'],
            } as Record<string, unknown>);
        },
    });
}

// ── Bulk Actions ──
const bulkCategoryDialogOpen = ref(false);
const bulkCategoryId = ref<string>('');
const bulkActionDialogOpen = ref(false);
const pendingBulkAction = ref<'activate' | 'deactivate' | null>(null);
const bulkActionProcessing = ref(false);
const isRefreshing = ref(false);
const labelScopeDialogOpen = ref(false);

const {
    selectedIds,
    allSelected,
    someSelected,
    hasSelection,
    toggleSelectAll,
    toggleSelect,
    clearSelection,
} = useBulkSelection(() => props.products.data);

function runBulkActivate(): void {
    pendingBulkAction.value = 'activate';
    bulkActionDialogOpen.value = true;
}

function runBulkDeactivate(): void {
    pendingBulkAction.value = 'deactivate';
    bulkActionDialogOpen.value = true;
}

function openBulkCategoryDialog(): void {
    bulkCategoryId.value = '';
    bulkCategoryDialogOpen.value = true;
}

function confirmBulkCategory(): void {
    if (!bulkCategoryId.value || bulkActionProcessing.value) {
        return;
    }

    bulkActionProcessing.value = true;

    router.post(
        productsBulkChangeCategory().url,
        {
            ids: Array.from(selectedIds.value),
            category_id: Number(bulkCategoryId.value),
        },
        {
            onSuccess: () => {
                bulkCategoryDialogOpen.value = false;
                bulkCategoryId.value = '';
                clearSelection();
            },
            onFinish: () => {
                bulkActionProcessing.value = false;
            },
        },
    );
}

function openBulkLabels(): void {
    if (selectedIds.value.size === 0) {
        return;
    }

    const ids = Array.from(selectedIds.value).join(',');
    router.visit(productLabelsSheet.url({ query: { product_ids: ids } }));
}

function openBulkLabelsFromHeader(): void {
    if (hasSelection.value) {
        openBulkLabels();

        return;
    }

    labelScopeDialogOpen.value = true;
}

function confirmFilteredLabels(): void {
    const queryParams: Record<string, string> = {};
    queryParams.selection_scope = 'filtered';

    if (search.value) {
        queryParams.search = search.value;
    }

    if (type.value) {
        queryParams.type = type.value;
    }

    if (categoryId.value) {
        queryParams.category_id = categoryId.value;
    }

    if (active.value) {
        queryParams.active = active.value;
    }

    labelScopeDialogOpen.value = false;
    router.visit(productLabelsSheet.url({ query: queryParams }));
}

function confirmBulkAction(): void {
    if (!pendingBulkAction.value || bulkActionProcessing.value) {
        return;
    }

    const endpoint =
        pendingBulkAction.value === 'activate'
            ? productsBulkActivate().url
            : productsBulkDeactivate().url;

    bulkActionProcessing.value = true;

    router.post(
        endpoint,
        {
            ids: Array.from(selectedIds.value),
        },
        {
            onSuccess: () => {
                clearSelection();
                bulkActionDialogOpen.value = false;
                pendingBulkAction.value = null;
            },
            onFinish: () => {
                bulkActionProcessing.value = false;
            },
        },
    );
}

// ── Query & Debounced Filtering ──
const query = computed(() => ({
    search: search.value || undefined,
    type: type.value || undefined,
    category_id: categoryId.value || undefined,
    origin_id: originId.value || undefined,
    supplier_id: supplierId.value || undefined,
    unit_of_measurement_id: unitId.value || undefined,
    active: active.value === '' ? undefined : active.value === '1',
}));

let searchTimer: number | undefined;
let isComponentActive = true;

watch([search, type, categoryId, originId, supplierId, unitId, active], () => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => {
        if (
            !isComponentActive ||
            !shouldApplyDebouncedVisit('/inventory/products')
        ) {
            return;
        }

        router.get(productsIndex().url, query.value, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                isRefreshing.value = true;
            },
            onFinish: () => {
                isRefreshing.value = false;
            },
        });
    }, 250);
});

onBeforeUnmount(() => {
    isComponentActive = false;
    window.clearTimeout(searchTimer);
});
</script>

<template>
    <Head title="Products" />

    <div class="prism-page" data-testid="products-index-page">
        <!-- Page Header & Action Controls -->
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Products"
                description="Find assets and supplies, check stock levels, and manage product details."
                class="min-w-0"
            />

            <div class="prism-actions">
                <div
                    class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center"
                >
                    <Button
                        variant="outline"
                        as-child
                        class="px-2.5 has-[>svg]:px-2.5 sm:has-[>svg]:px-3.5"
                    >
                        <a
                            :href="props.exportUrls.csv"
                            title="Export products as a CSV file"
                        >
                            <FileSpreadsheet class="text-muted-foreground" />
                            <span>Export CSV</span>
                        </a>
                    </Button>
                    <Button
                        variant="outline"
                        as-child
                        class="px-2.5 has-[>svg]:px-2.5 sm:has-[>svg]:px-3.5"
                    >
                        <a
                            :href="props.exportUrls.pdf"
                            title="Export products as a PDF file"
                        >
                            <FileText class="text-muted-foreground" />
                            <span>Export PDF</span>
                        </a>
                    </Button>
                    <Button
                        variant="outline"
                        class="px-2.5 has-[>svg]:px-2.5 sm:has-[>svg]:px-3.5"
                        title="Print QR labels"
                        @click="openBulkLabelsFromHeader"
                    >
                        <Printer class="text-muted-foreground" />
                        <span>Print labels</span>
                    </Button>
                    <Button
                        variant="outline"
                        as-child
                        class="px-2.5 has-[>svg]:px-2.5 sm:has-[>svg]:px-3.5"
                    >
                        <Link
                            :href="productsTrash.url()"
                            title="View deleted products"
                        >
                            <Trash2 class="text-muted-foreground" />
                            <span>Trash</span>
                        </Link>
                    </Button>
                </div>

                <Button
                    v-if="can.create"
                    as-child
                    data-test="new-product-button"
                    data-testid="new-product-button"
                    data-shortcut-action="new"
                    class="min-h-11 sm:min-h-9"
                >
                    <Link :href="productsCreate()">
                        <Plus />
                        <span>Add product</span>
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Summary -->
        <div
            class="grid grid-cols-2 gap-3 sm:grid-cols-6 sm:gap-4 xl:grid-cols-5"
        >
            <div
                class="prism-panel flex flex-col p-4 sm:col-span-2 xl:col-span-1"
            >
                <div
                    class="flex items-start justify-between gap-2 text-sm font-medium text-muted-foreground"
                >
                    <span class="min-w-0">Total products</span>
                    <Package class="mt-0.5 size-4 shrink-0 text-primary" />
                </div>
                <div
                    class="mt-2 text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                >
                    {{ stats.total }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground tabular-nums">
                    {{ stats.pageCount }} on this page
                </div>
            </div>
            <div
                class="prism-panel flex flex-col p-4 sm:col-span-2 xl:col-span-1"
            >
                <div
                    class="flex items-start justify-between gap-2 text-sm font-medium text-muted-foreground"
                >
                    <span class="min-w-0">Supplies</span>
                    <Boxes
                        class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    />
                </div>
                <div
                    class="mt-2 text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                >
                    {{ stats.consumablesCount }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground tabular-nums">
                    On this page
                </div>
            </div>
            <div
                class="prism-panel flex flex-col p-4 sm:col-span-2 xl:col-span-1"
            >
                <div
                    class="flex items-start justify-between gap-2 text-sm font-medium text-muted-foreground"
                >
                    <span class="min-w-0">Assets</span>
                    <Tag class="mt-0.5 size-4 shrink-0 text-status-info" />
                </div>
                <div
                    class="mt-2 text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                >
                    {{ stats.assetsCount }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground tabular-nums">
                    Products on this page
                </div>
            </div>
            <div
                class="prism-panel flex flex-col p-4 sm:col-span-3 xl:col-span-1"
            >
                <div
                    class="flex items-start justify-between gap-2 text-sm font-medium text-muted-foreground"
                >
                    <span class="min-w-0">Low stock</span>
                    <AlertTriangle
                        class="mt-0.5 size-4 shrink-0 text-status-danger"
                    />
                </div>
                <div
                    class="mt-2 text-2xl font-semibold tracking-tight tabular-nums"
                    :class="
                        stats.lowStockCount > 0
                            ? 'text-status-danger'
                            : 'text-foreground'
                    "
                >
                    {{ stats.lowStockCount }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground tabular-nums">
                    At or below reorder level
                </div>
            </div>
            <div
                class="prism-panel col-span-2 flex flex-col p-4 sm:col-span-3 xl:col-span-1"
            >
                <div
                    class="flex items-start justify-between gap-2 text-sm font-medium text-muted-foreground"
                >
                    <span class="min-w-0">Inactive</span>
                    <span
                        class="mt-1.5 size-2 shrink-0 rounded-full bg-muted-foreground"
                    />
                </div>
                <div
                    class="mt-2 text-2xl font-semibold tracking-tight text-foreground tabular-nums"
                >
                    {{ stats.inactiveCount }}
                </div>
                <div class="mt-1 text-xs text-muted-foreground tabular-nums">
                    Hidden from selection
                </div>
            </div>
        </div>

        <!-- Search & Filter Controls -->
        <div class="prism-panel p-4">
            <div class="flex flex-col gap-4">
                <!-- Mobile Filter Header Toggle -->
                <div
                    class="flex flex-wrap items-center justify-between gap-2 sm:hidden"
                >
                    <span class="text-sm font-semibold text-foreground"
                        >Search and filters</span
                    >
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        :aria-expanded="showMobileFilters"
                        @click="showMobileFilters = !showMobileFilters"
                    >
                        <SlidersHorizontal class="h-3.5 w-3.5" />
                        <span>{{
                            showMobileFilters ? 'Hide filters' : 'Show filters'
                        }}</span>
                        <Badge
                            v-if="activeFilterCount > 0"
                            variant="secondary"
                            class="px-1.5"
                        >
                            {{ activeFilterCount }}
                        </Badge>
                    </Button>
                </div>

                <fieldset
                    class="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
                    :class="{ 'hidden sm:grid': !showMobileFilters }"
                >
                    <legend class="sr-only">Filter products</legend>

                    <!-- Search Input -->
                    <label
                        class="grid min-w-0 grid-cols-1 content-start gap-1.5 text-sm font-medium text-foreground sm:col-span-2 lg:col-span-3 xl:col-span-2"
                    >
                        <span>Search</span>
                        <div class="relative min-w-0">
                            <Input
                                v-model="search"
                                name="product_search"
                                data-testid="product-search-input"
                                data-shortcut="search"
                                autocomplete="off"
                                aria-label="Search products"
                                placeholder="Name or product code"
                                class="rounded-lg pr-11 sm:pr-9"
                            />
                            <button
                                v-if="search"
                                type="button"
                                class="absolute top-1/2 right-0 flex size-11 -translate-y-1/2 items-center justify-center rounded-lg text-muted-foreground hover:text-foreground sm:size-9"
                                aria-label="Clear search"
                                @click="search = ''"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </label>

                    <!-- Product Type -->
                    <label
                        class="grid min-w-0 grid-cols-1 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>Product type</span>
                        <select
                            v-model="type"
                            name="product_type"
                            aria-label="Product type"
                            class="prism-field truncate font-normal"
                        >
                            <option value="">All types</option>
                            <option value="consumable">Supplies</option>
                            <option value="asset">Assets</option>
                        </select>
                    </label>

                    <!-- Category -->
                    <label
                        class="grid min-w-0 grid-cols-1 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>Category</span>
                        <select
                            v-model="categoryId"
                            name="category_id"
                            aria-label="Category"
                            class="prism-field truncate font-normal"
                        >
                            <option value="">All categories</option>
                            <option
                                v-for="c in categories"
                                :key="c.id"
                                :value="String(c.id)"
                            >
                                {{ c.name }}
                            </option>
                        </select>
                    </label>

                    <!-- Origin -->
                    <label
                        class="grid min-w-0 grid-cols-1 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>Source</span>
                        <select
                            v-model="originId"
                            name="origin_id"
                            aria-label="Source"
                            class="prism-field truncate font-normal"
                        >
                            <option value="">All sources</option>
                            <option
                                v-for="s in origins"
                                :key="s.id"
                                :value="String(s.id)"
                            >
                                {{ s.name }}
                            </option>
                        </select>
                    </label>

                    <!-- Supplier -->
                    <label
                        class="grid min-w-0 grid-cols-1 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>Supplier</span>
                        <select
                            v-model="supplierId"
                            name="supplier_id"
                            aria-label="Supplier"
                            class="prism-field truncate font-normal"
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
                    </label>

                    <!-- Unit of measurement -->
                    <label
                        class="grid min-w-0 grid-cols-1 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>Unit</span>
                        <select
                            v-model="unitId"
                            name="unit_of_measurement_id"
                            aria-label="Unit"
                            class="prism-field truncate font-normal"
                        >
                            <option value="">All units</option>
                            <option
                                v-for="unit in unitsOfMeasurement"
                                :key="unit.id"
                                :value="String(unit.id)"
                            >
                                {{ unit.name }} ({{ unit.abbreviation }})
                            </option>
                        </select>
                    </label>

                    <!-- Record Status -->
                    <label
                        class="grid min-w-0 grid-cols-1 content-start gap-1.5 text-sm font-medium text-foreground"
                    >
                        <span>Status</span>
                        <select
                            v-model="active"
                            name="active"
                            aria-label="Status"
                            class="prism-field truncate font-normal"
                        >
                            <option value="">All statuses</option>
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </label>
                </fieldset>

                <!-- Active Filter Tags & Clear Filters Action -->
                <div
                    v-if="hasActiveFilters"
                    class="flex flex-col gap-2 border-t border-border pt-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
                >
                    <div
                        class="flex min-w-0 flex-wrap items-center gap-2 text-xs text-muted-foreground"
                    >
                        <span class="font-medium">Active filters:</span>
                        <Badge
                            v-if="search"
                            variant="secondary"
                            class="max-w-full gap-1 py-0 pr-0 pl-3 font-normal"
                            ><span class="min-w-0 truncate" :title="search"
                                >Search: "{{ search }}"</span
                            ><button
                                type="button"
                                class="flex size-11 shrink-0 items-center justify-center rounded-full hover:text-foreground sm:size-8"
                                aria-label="Remove search filter"
                                @click="search = ''"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </Badge>
                        <Badge
                            v-if="type"
                            variant="secondary"
                            class="max-w-full gap-1 py-0 pr-0 pl-3 font-normal"
                            ><span class="min-w-0 truncate"
                                >Type:
                                {{
                                    type === 'consumable'
                                        ? 'Supplies'
                                        : 'Assets'
                                }}</span
                            ><button
                                type="button"
                                class="flex size-11 shrink-0 items-center justify-center rounded-full hover:text-foreground sm:size-8"
                                aria-label="Remove type filter"
                                @click="type = ''"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </Badge>
                        <Badge
                            v-if="categoryId"
                            variant="secondary"
                            class="max-w-full gap-1 py-0 pr-0 pl-3 font-normal"
                            ><span class="min-w-0 truncate"
                                >Category:
                                {{
                                    categories.find(
                                        (c) => String(c.id) === categoryId,
                                    )?.name
                                }}</span
                            ><button
                                type="button"
                                class="flex size-11 shrink-0 items-center justify-center rounded-full hover:text-foreground sm:size-8"
                                aria-label="Remove category filter"
                                @click="categoryId = ''"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </Badge>
                        <Badge
                            v-if="originId"
                            variant="secondary"
                            class="max-w-full gap-1 py-0 pr-0 pl-3 font-normal"
                            ><span class="min-w-0 truncate"
                                >Source:
                                {{
                                    origins.find(
                                        (o) => String(o.id) === originId,
                                    )?.name
                                }}</span
                            ><button
                                type="button"
                                class="flex size-11 shrink-0 items-center justify-center rounded-full hover:text-foreground sm:size-8"
                                aria-label="Remove source filter"
                                @click="originId = ''"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </Badge>
                        <Badge
                            v-if="supplierId"
                            variant="secondary"
                            class="max-w-full gap-1 py-0 pr-0 pl-3 font-normal"
                            ><span class="min-w-0 truncate"
                                >Supplier:
                                {{
                                    suppliers.find(
                                        (s) => String(s.id) === supplierId,
                                    )?.name
                                }}</span
                            ><button
                                type="button"
                                class="flex size-11 shrink-0 items-center justify-center rounded-full hover:text-foreground sm:size-8"
                                aria-label="Remove supplier filter"
                                @click="supplierId = ''"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </Badge>
                        <Badge
                            v-if="active !== ''"
                            variant="secondary"
                            class="max-w-full gap-1 py-0 pr-0 pl-3 font-normal"
                            ><span class="min-w-0 truncate"
                                >Status:
                                {{
                                    active === '1' ? 'Active' : 'Inactive'
                                }}</span
                            ><button
                                type="button"
                                class="flex size-11 shrink-0 items-center justify-center rounded-full hover:text-foreground sm:size-8"
                                aria-label="Remove status filter"
                                @click="active = ''"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </Badge>
                        <Badge
                            v-if="unitId"
                            variant="secondary"
                            class="max-w-full gap-1 py-0 pr-0 pl-3 font-normal"
                            ><span class="min-w-0 truncate"
                                >Unit:
                                {{
                                    unitsOfMeasurement.find(
                                        (unit) => String(unit.id) === unitId,
                                    )?.name
                                }}</span
                            ><button
                                type="button"
                                class="flex size-11 shrink-0 items-center justify-center rounded-full hover:text-foreground sm:size-8"
                                aria-label="Remove unit filter"
                                @click="unitId = ''"
                            >
                                <X class="h-3 w-3" />
                            </button>
                        </Badge>
                    </div>

                    <Button
                        variant="ghost"
                        size="sm"
                        class="text-muted-foreground hover:text-foreground"
                        @click="clearAllFilters"
                    >
                        <RotateCcw class="h-3.5 w-3.5" />
                        <span>Clear filters</span>
                    </Button>
                </div>
            </div>
        </div>

        <!-- Bulk Selection Action Bar -->
        <div
            v-if="props.can.bulkUpdate && hasSelection"
            class="flex flex-col gap-3 rounded-xl border border-primary/25 bg-primary/5 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between dark:border-primary/30 dark:bg-primary/10"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-3 sm:justify-start"
            >
                <span
                    class="prism-pill border-primary/25 bg-primary/10 text-primary"
                >
                    {{ selectedIds.size }} selected
                </span>
                <button
                    type="button"
                    class="min-h-11 rounded-lg px-2 text-sm text-muted-foreground hover:text-foreground hover:underline sm:min-h-8"
                    @click="clearSelection"
                >
                    Clear selection
                </button>
            </div>

            <div class="prism-actions">
                <Button
                    variant="outline"
                    size="sm"
                    class="border-primary/30 text-primary hover:bg-primary/10"
                    @click="openBulkLabels"
                >
                    <Printer class="h-3.5 w-3.5" />
                    <span>Print labels</span>
                </Button>
                <Button variant="outline" size="sm" @click="runBulkActivate">
                    Activate
                </Button>
                <Button variant="outline" size="sm" @click="runBulkDeactivate">
                    Deactivate
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    @click="openBulkCategoryDialog"
                >
                    Change category
                </Button>
            </div>
        </div>

        <!-- Loading Feedback -->
        <div
            v-if="isRefreshing"
            class="prism-panel prism-panel-body overflow-hidden"
        >
            <TableSkeleton :rows="6" :columns="10" />
        </div>

        <!-- Main Product Content -->
        <div v-else class="flex min-w-0 flex-col gap-4">
            <!-- Mobile Card Layout (< 768px) -->
            <div class="grid grid-cols-1 gap-4 md:hidden">
                <div
                    v-if="products.data.length === 0"
                    class="rounded-xl border border-dashed border-border text-center"
                >
                    <EmptyState
                        icon="product"
                        :title="
                            hasActiveFilters
                                ? 'No matching products'
                                : 'No products yet'
                        "
                        :description="
                            hasActiveFilters
                                ? 'Try a different search or clear your filters.'
                                : can.create
                                  ? 'Add your first product to start tracking assets and supplies.'
                                  : 'Products will appear here once they are added.'
                        "
                        :action-label="
                            hasActiveFilters ? 'Clear filters' : 'Add product'
                        "
                        :action-href="
                            hasActiveFilters ? undefined : productsCreate().url
                        "
                        @action="
                            hasActiveFilters ? clearAllFilters() : undefined
                        "
                    />
                </div>

                <div
                    v-for="p in products.data"
                    :key="p.id"
                    :data-testid="`product-mobile-row-${p.sku}`"
                    class="prism-panel flex flex-col p-4 transition-colors"
                    :class="{
                        'border-primary/40 bg-primary/3 ring-1 ring-primary/20':
                            selectedIds.has(p.id),
                    }"
                >
                    <!-- Card Top: Select + Name + Status -->
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-start gap-3">
                            <Checkbox
                                v-if="props.can.bulkUpdate"
                                :model-value="selectedIds.has(p.id)"
                                @update:model-value="() => toggleSelect(p.id)"
                                aria-label="Select product"
                                class="mt-1"
                            />
                            <div class="min-w-0 wrap-break-word">
                                <div class="font-medium text-foreground">
                                    {{ p.name }}
                                </div>
                                <div
                                    v-if="p.variant"
                                    class="mt-0.5 text-xs text-muted-foreground"
                                >
                                    {{ p.variant }}
                                </div>
                                <div
                                    class="mt-2 flex flex-wrap items-center gap-2"
                                >
                                    <AdminCodeBadge
                                        :value="p.sku"
                                        class="max-w-full break-all"
                                    />
                                    <span
                                        class="prism-pill"
                                        :class="
                                            p.type === 'consumable'
                                                ? 'border-border bg-muted text-foreground'
                                                : 'border-status-info/25 bg-status-info/10 text-status-info'
                                        "
                                    >
                                        {{ statusLabel(p.type) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <span
                            class="prism-pill"
                            :class="
                                p.is_active
                                    ? 'border-status-success/25 bg-status-success/10 text-status-success'
                                    : 'border-border bg-muted text-muted-foreground'
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="
                                    p.is_active
                                        ? 'bg-status-success'
                                        : 'bg-muted-foreground'
                                "
                            />
                            {{ p.is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>

                    <!-- Card Body: Key Attributes -->
                    <div
                        class="mt-4 grid grid-cols-2 gap-3 border-t border-border pt-3 text-sm wrap-break-word [&>div]:min-w-0"
                    >
                        <div>
                            <span class="text-muted-foreground">Category:</span>
                            <span class="ml-1 font-medium text-foreground">{{
                                p.category ?? 'None'
                            }}</span>
                        </div>
                        <div>
                            <span class="text-muted-foreground">Unit:</span>
                            <span class="ml-1 font-medium text-foreground">{{
                                p.unit_of_measurement?.abbreviation ?? 'None'
                            }}</span>
                        </div>
                        <div>
                            <span class="text-muted-foreground">Source:</span>
                            <span class="ml-1 font-medium text-foreground">{{
                                p.origin ?? 'None'
                            }}</span>
                        </div>
                        <div class="col-span-2">
                            <span class="text-muted-foreground">Supplier:</span>
                            <span class="ml-1 font-medium text-foreground">{{
                                p.supplier ?? 'None'
                            }}</span>
                        </div>
                        <div
                            class="col-span-2 flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3"
                        >
                            <span class="text-muted-foreground">
                                {{
                                    p.type === 'consumable'
                                        ? 'In stock:'
                                        : 'Assets:'
                                }}
                            </span>
                            <div
                                v-if="p.type === 'consumable'"
                                class="flex items-center gap-2"
                            >
                                <span
                                    class="font-semibold text-foreground tabular-nums"
                                    >{{ p.on_hand_qty ?? 0 }}</span
                                >
                                <span
                                    class="prism-pill"
                                    :class="stockToneClass(p)"
                                >
                                    {{ stockLabel(p) }}
                                </span>
                            </div>
                            <div v-else>
                                <span
                                    class="font-semibold text-foreground tabular-nums"
                                    >{{ p.assets_count }}</span
                                >
                            </div>
                        </div>
                    </div>

                    <!-- Card Actions (>= 44px touch targets) -->
                    <div
                        class="mt-4 flex flex-wrap items-center gap-2 border-t border-border pt-3"
                    >
                        <Button
                            variant="secondary"
                            size="sm"
                            as-child
                            data-test="view-product-button-mobile"
                            data-testid="view-product-button-mobile"
                            class="min-h-11 flex-1"
                        >
                            <Link :href="productsShow(p.id)">
                                <Eye />
                                <span>View details</span>
                            </Link>
                        </Button>

                        <Button
                            variant="outline"
                            size="sm"
                            as-child
                            data-test="edit-product-button-mobile"
                            data-testid="edit-product-button-mobile"
                            class="size-11"
                        >
                            <Link :href="productsEdit(p.id)">
                                <Pencil class="h-3.5 w-3.5" />
                                <span class="sr-only">Edit</span>
                            </Link>
                        </Button>

                        <Button
                            v-if="p.can_delete"
                            variant="ghost"
                            size="sm"
                            class="size-11 text-status-danger hover:bg-status-danger/10 hover:text-status-danger"
                            aria-label="Move to trash"
                            @click="openDeleteDialog(p)"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                        </Button>
                    </div>
                </div>
            </div>

            <!-- Desktop Table Layout (>= 768px) -->
            <div class="prism-panel hidden overflow-hidden md:block">
                <div class="prism-table-scroll">
                    <table
                        class="table-fixed"
                        :class="
                            products.data.length > 0 ? 'min-w-[1340px]' : ''
                        "
                    >
                        <caption class="sr-only">
                            Products with product code, type, stock levels, and
                            actions
                        </caption>
                        <colgroup v-if="products.data.length > 0">
                            <col v-if="props.can.bulkUpdate" class="w-10" />
                            <col class="w-40" />
                            <col />
                            <col class="w-28" />
                            <col class="w-32" />
                            <col class="w-32" />
                            <col class="w-30" />
                            <col class="w-32" />
                            <col class="w-28" />
                            <col class="w-52" />
                        </colgroup>
                        <thead class="border-b border-border text-left">
                            <tr>
                                <th
                                    v-if="props.can.bulkUpdate"
                                    class="px-3 py-3.5"
                                >
                                    <Checkbox
                                        :model-value="
                                            allSelected
                                                ? true
                                                : someSelected
                                                  ? 'indeterminate'
                                                  : false
                                        "
                                        @update:model-value="toggleSelectAll"
                                        aria-label="Select all products"
                                    />
                                </th>
                                <th scope="col" class="px-3 py-3.5">
                                    Product code
                                </th>
                                <th scope="col" class="px-3 py-3.5">
                                    Product name
                                </th>
                                <th scope="col" class="px-3 py-3.5">Type</th>
                                <th scope="col" class="px-3 py-3.5">
                                    Category
                                </th>
                                <th scope="col" class="px-3 py-3.5">
                                    Supplier
                                </th>
                                <th scope="col" class="px-3 py-3.5">Source</th>
                                <th scope="col" class="px-3 py-3.5 text-right">
                                    Quantity
                                </th>
                                <th scope="col" class="px-3 py-3.5 text-center">
                                    Status
                                </th>
                                <th scope="col" class="px-3 py-3.5 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-if="products.data.length === 0">
                                <td
                                    class="p-0 text-center"
                                    :colspan="props.can.bulkUpdate ? 10 : 9"
                                >
                                    <EmptyState
                                        icon="product"
                                        :title="
                                            hasActiveFilters
                                                ? 'No matching products'
                                                : 'No products yet'
                                        "
                                        :description="
                                            hasActiveFilters
                                                ? 'Try a different search or clear your filters.'
                                                : can.create
                                                  ? 'Add your first product to start tracking assets and supplies.'
                                                  : 'Products will appear here once they are added.'
                                        "
                                        :action-label="
                                            hasActiveFilters
                                                ? 'Clear filters'
                                                : 'Add product'
                                        "
                                        :action-href="
                                            hasActiveFilters
                                                ? undefined
                                                : productsCreate().url
                                        "
                                        @action="
                                            hasActiveFilters
                                                ? clearAllFilters()
                                                : undefined
                                        "
                                    />
                                </td>
                            </tr>

                            <tr
                                v-for="p in products.data"
                                :key="p.id"
                                :data-testid="`product-row-${p.sku}`"
                                class="group transition-colors hover:bg-muted/30"
                                :class="{
                                    'bg-primary/5 hover:bg-primary/8':
                                        selectedIds.has(p.id),
                                }"
                            >
                                <!-- Bulk selection checkbox -->
                                <td
                                    v-if="props.can.bulkUpdate"
                                    class="px-3 py-3"
                                >
                                    <Checkbox
                                        :model-value="selectedIds.has(p.id)"
                                        @update:model-value="
                                            () => toggleSelect(p.id)
                                        "
                                        aria-label="Select product"
                                    />
                                </td>

                                <!-- SKU Badge -->
                                <td class="px-3 py-3">
                                    <AdminCodeBadge
                                        :value="p.sku"
                                        class="max-w-full break-all"
                                    />
                                </td>

                                <!-- Product name -->
                                <td class="px-3 py-3">
                                    <Link
                                        :href="productsShow(p.id)"
                                        :title="p.name"
                                        class="line-clamp-2 font-medium wrap-break-word text-foreground hover:text-primary hover:underline"
                                    >
                                        {{ p.name }}
                                    </Link>
                                </td>

                                <!-- Product Type Badge -->
                                <td class="px-3 py-3 whitespace-nowrap">
                                    <span
                                        class="prism-pill"
                                        :class="
                                            p.type === 'consumable'
                                                ? 'border-border bg-muted text-foreground'
                                                : 'border-status-info/25 bg-status-info/10 text-status-info'
                                        "
                                    >
                                        <Boxes
                                            v-if="p.type === 'consumable'"
                                            class="h-3.5 w-3.5"
                                        />
                                        <Tag v-else class="h-3.5 w-3.5" />
                                        {{ statusLabel(p.type) }}
                                    </span>
                                </td>

                                <!-- Category -->
                                <td
                                    class="truncate px-3 py-3 text-muted-foreground"
                                    :title="p.category ?? undefined"
                                >
                                    {{ p.category ?? '—' }}
                                </td>

                                <!-- Supplier -->
                                <td
                                    class="truncate px-3 py-3 text-muted-foreground"
                                    :title="p.supplier ?? undefined"
                                >
                                    {{ p.supplier ?? '—' }}
                                </td>

                                <!-- Origin -->
                                <td
                                    class="truncate px-3 py-3 text-muted-foreground"
                                    :title="p.origin ?? undefined"
                                >
                                    {{ p.origin ?? '—' }}
                                </td>

                                <!-- Inventory summary -->
                                <td class="px-3 py-3 text-right">
                                    <div
                                        v-if="p.type === 'consumable'"
                                        class="flex flex-col items-end gap-1"
                                    >
                                        <span
                                            class="text-sm font-semibold text-foreground tabular-nums"
                                        >
                                            {{ p.on_hand_qty ?? 0 }}
                                        </span>
                                        <span
                                            class="prism-pill"
                                            :class="stockToneClass(p)"
                                        >
                                            {{ stockLabel(p) }}
                                        </span>
                                    </div>
                                    <div v-else class="text-right">
                                        <span
                                            class="text-sm font-semibold text-foreground tabular-nums"
                                        >
                                            {{ p.assets_count }}
                                        </span>
                                        <span
                                            class="block text-xs text-muted-foreground"
                                            >{{
                                                p.assets_count === 1
                                                    ? 'asset'
                                                    : 'assets'
                                            }}</span
                                        >
                                    </div>
                                </td>

                                <!-- Status Badge -->
                                <td
                                    class="px-3 py-3 text-center whitespace-nowrap"
                                >
                                    <span
                                        class="prism-pill"
                                        :class="
                                            p.is_active
                                                ? 'border-status-success/25 bg-status-success/10 text-status-success'
                                                : 'border-border bg-muted text-muted-foreground'
                                        "
                                    >
                                        <span
                                            class="h-1.5 w-1.5 rounded-full"
                                            :class="
                                                p.is_active
                                                    ? 'bg-status-success'
                                                    : 'bg-muted-foreground'
                                            "
                                        />
                                        {{
                                            p.is_active ? 'Active' : 'Inactive'
                                        }}
                                    </span>
                                </td>

                                <!-- Actions -->
                                <td
                                    class="px-3 py-3 text-right whitespace-nowrap"
                                >
                                    <div
                                        class="flex items-center justify-end gap-1 whitespace-nowrap"
                                    >
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            as-child
                                            data-test="view-product-button"
                                            data-testid="view-product-button"
                                            class="px-2 text-muted-foreground hover:text-foreground has-[>svg]:px-2"
                                            title="View details"
                                        >
                                            <Link :href="productsShow(p.id)">
                                                <Eye />
                                                <span>View details</span>
                                            </Link>
                                        </Button>

                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            as-child
                                            data-test="edit-product-button"
                                            data-testid="edit-product-button"
                                            class="px-2 text-muted-foreground hover:text-foreground has-[>svg]:px-2"
                                            title="Edit product"
                                        >
                                            <Link :href="productsEdit(p.id)">
                                                <Pencil class="h-3.5 w-3.5" />
                                                <span class="sr-only"
                                                    >Edit</span
                                                >
                                            </Link>
                                        </Button>

                                        <Button
                                            v-if="p.can_delete"
                                            variant="ghost"
                                            size="sm"
                                            class="px-2 text-status-danger hover:bg-status-danger/10 hover:text-status-danger has-[>svg]:px-2"
                                            title="Move to trash"
                                            @click="openDeleteDialog(p)"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                            <span class="sr-only"
                                                >Move to trash</span
                                            >
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pagination & Result Summary -->
            <div
                v-if="products.links.length > 3 || products.total > 0"
                class="flex min-w-0 flex-col items-center justify-between gap-3 sm:flex-row sm:flex-wrap"
            >
                <div class="text-sm text-muted-foreground tabular-nums">
                    Showing
                    <span class="font-medium text-foreground">{{
                        (products.current_page - 1) * products.per_page +
                        (products.data.length > 0 ? 1 : 0)
                    }}</span>
                    to
                    <span class="font-medium text-foreground">{{
                        Math.min(
                            products.current_page * products.per_page,
                            products.total,
                        )
                    }}</span>
                    of
                    <span class="font-medium text-foreground">{{
                        products.total
                    }}</span>
                    {{ products.total === 1 ? 'product' : 'products' }}
                </div>

                <AdminPagination :links="products.links" />
            </div>
        </div>

        <!-- Delete to Trash Dialog -->
        <ProductDeleteDialog
            v-model:open="deleteDialogOpen"
            v-model:reason="deleteReason"
            v-model:custom-reason="deleteReasonCustom"
            :product-name="selectedProduct?.name ?? null"
            :product-sku="selectedProduct?.sku ?? null"
            :deletion-reasons="deletionReasons"
            :is-other-reason="isOtherReason"
            :can-confirm-delete="canConfirmDelete"
            @confirm="confirmDelete"
        />

        <!-- Label Scope & Bulk Action Dialogs -->
        <ProductBulkAndLabelDialogs
            v-model:label-scope-dialog-open="labelScopeDialogOpen"
            v-model:bulk-category-dialog-open="bulkCategoryDialogOpen"
            v-model:bulk-category-id="bulkCategoryId"
            v-model:bulk-action-dialog-open="bulkActionDialogOpen"
            :pending-bulk-action="pendingBulkAction"
            :selected-count="selectedIds.size"
            :categories="categories"
            :bulk-action-processing="bulkActionProcessing"
            @confirm-filtered-labels="confirmFilteredLabels"
            @confirm-bulk-category="confirmBulkCategory"
            @confirm-bulk-action="confirmBulkAction"
        />

        <div
            v-if="undoManager.pendingActions.value.length > 0"
            class="fixed inset-x-3 bottom-3 z-50 flex flex-col gap-2 sm:right-4 sm:bottom-4 sm:left-auto sm:w-full sm:max-w-sm"
        >
            <ToastUndo
                v-for="action in undoManager.pendingActions.value"
                :id="action.id"
                :key="action.id"
                :resource-type="action.resourceType"
                :resource-id="action.resourceId"
                :resource-name="
                    String(action.data.label ?? `#${action.resourceId}`)
                "
                :on-undo="undoManager.undo"
                :on-dismiss="undoManager.cancel"
            />
        </div>
    </div>
</template>
