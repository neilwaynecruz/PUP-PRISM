<script setup lang="ts">
defineOptions({
    name: 'ProductTrashPage',
    layout: {
        breadcrumbs: [
            { title: 'Products', href: productsIndex() },
            { title: 'Deleted products', href: productsTrash() },
        ],
    },
});

import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Filter,
    RotateCcw,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';

import EmptyState from '@/components/EmptyState.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useBulkSelection } from '@/composables/useBulkSelection';
import { statusLabel } from '@/lib/statusLabels';
import {
    bulkForceDelete,
    bulkRestore,
    forceDelete,
    index as productsIndex,
    restore,
    trash as productsTrash,
} from '@/routes/inventory/products';

type PaginationLink = { url: string | null; label: string; active: boolean };

type UserStub = { id: number; name: string; email: string };

type ProductRow = {
    id: number;
    sku: string;
    name: string;
    type: 'asset' | 'consumable';
    category: string | null;
    origin: string | null;
    deleted_at: string;
    deleted_by: UserStub | null;
    deletion_reason: string | null;
};

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    current_page?: number;
    last_page?: number;
    per_page?: number;
    total?: number;
};

const props = defineProps<{
    products: Paginated<ProductRow>;
    filters: {
        search: string;
        date_from: string;
        date_to: string;
        deleted_by: number | null;
    };
    deleters: { id: number; name: string }[];
}>();

const search = ref(props.filters.search ?? '');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');
const deletedBy = ref(
    props.filters.deleted_by ? String(props.filters.deleted_by) : '',
);

const deletedBySelection = computed({
    get: () => deletedBy.value || 'all',
    set: (value: string) => {
        deletedBy.value = value === 'all' ? '' : value;
    },
});

const hasActiveFilters = computed(() => {
    return (
        Boolean(search.value.trim()) ||
        Boolean(dateFrom.value) ||
        Boolean(dateTo.value) ||
        Boolean(deletedBy.value)
    );
});

function applyFilters(): void {
    router.get(
        productsTrash.url(),
        {
            search: search.value || null,
            date_from: dateFrom.value || null,
            date_to: dateTo.value || null,
            deleted_by: deletedBy.value || null,
        },
        { preserveState: true, preserveScroll: true },
    );
}

function resetFilters(): void {
    search.value = '';
    dateFrom.value = '';
    dateTo.value = '';
    deletedBy.value = '';
    applyFilters();
}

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

// ── Bulk & Single Dialogs ──
const selectedProduct = ref<ProductRow | null>(null);
const restoreDialogOpen = ref(false);
const forceDeleteDialogOpen = ref(false);
const bulkRestoreDialogOpen = ref(false);
const bulkForceDeleteDialogOpen = ref(false);
const isProcessing = ref(false);

const {
    selectedIds,
    allSelected,
    someSelected,
    hasSelection,
    toggleSelectAll,
    toggleSelect,
    clearSelection,
} = useBulkSelection(() => props.products.data);

function openRestoreDialog(product: ProductRow): void {
    selectedProduct.value = product;
    restoreDialogOpen.value = true;
}

function openForceDeleteDialog(product: ProductRow): void {
    selectedProduct.value = product;
    forceDeleteDialogOpen.value = true;
}

function openBulkRestoreDialog(): void {
    bulkRestoreDialogOpen.value = true;
}

function openBulkForceDeleteDialog(): void {
    bulkForceDeleteDialogOpen.value = true;
}

function confirmRestore(): void {
    if (!selectedProduct.value || isProcessing.value) {
        return;
    }

    isProcessing.value = true;
    router.put(
        restore.url(selectedProduct.value.id),
        {},
        {
            onSuccess: () => {
                restoreDialogOpen.value = false;
                selectedProduct.value = null;
            },
            onFinish: () => {
                isProcessing.value = false;
            },
        },
    );
}

function confirmForceDelete(): void {
    if (!selectedProduct.value || isProcessing.value) {
        return;
    }

    isProcessing.value = true;
    router.delete(forceDelete.url(selectedProduct.value.id), {
        onSuccess: () => {
            forceDeleteDialogOpen.value = false;
            selectedProduct.value = null;
        },
        onFinish: () => {
            isProcessing.value = false;
        },
    });
}

function confirmBulkRestore(): void {
    if (isProcessing.value) {
        return;
    }

    isProcessing.value = true;
    router.post(
        bulkRestore.url(),
        {
            ids: Array.from(selectedIds.value),
        },
        {
            onSuccess: () => {
                bulkRestoreDialogOpen.value = false;
                clearSelection();
            },
            onFinish: () => {
                isProcessing.value = false;
            },
        },
    );
}

function confirmBulkForceDelete(): void {
    if (isProcessing.value) {
        return;
    }

    isProcessing.value = true;
    router.post(
        bulkForceDelete.url(),
        {
            ids: Array.from(selectedIds.value),
        },
        {
            onSuccess: () => {
                bulkForceDeleteDialogOpen.value = false;
                clearSelection();
            },
            onFinish: () => {
                isProcessing.value = false;
            },
        },
    );
}
</script>

<template>
    <Head title="Deleted products" />

    <div class="prism-page">
        <!-- Page Header -->
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Deleted products"
                description="Review products moved to trash. You can restore them or delete them permanently."
                class="min-w-0"
            />
            <div class="prism-actions">
                <Button variant="outline" as-child>
                    <Link :href="productsIndex.url()">
                        <ArrowLeft />
                        <span>Back to products</span>
                    </Link>
                </Button>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="prism-panel p-4">
            <div
                class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3"
            >
                <div class="flex items-center gap-2">
                    <Filter class="size-4 shrink-0 text-primary" />
                    <span class="text-sm font-semibold text-foreground"
                        >Filters</span
                    >
                </div>
                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="min-h-11 rounded-lg px-2 text-sm text-muted-foreground hover:text-foreground hover:underline sm:min-h-8"
                    @click="resetFilters"
                >
                    Clear filters
                </button>
            </div>

            <div
                class="grid grid-cols-1 items-end gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-[minmax(0,1.6fr)_repeat(3,minmax(0,1fr))_auto]"
            >
                <div
                    class="grid min-w-0 grid-cols-1 content-start gap-1.5 sm:col-span-2 lg:col-span-3 xl:col-span-1"
                >
                    <Label for="search" class="leading-snug text-foreground"
                        >Search</Label
                    >
                    <Input
                        id="search"
                        v-model="search"
                        aria-label="Search deleted products"
                        placeholder="Name or product code"
                        class="rounded-lg"
                        @keyup.enter="applyFilters"
                    />
                </div>
                <div class="grid min-w-0 grid-cols-1 content-start gap-1.5">
                    <Label for="date_from" class="leading-snug text-foreground"
                        >Deleted from</Label
                    >
                    <Input
                        id="date_from"
                        v-model="dateFrom"
                        type="date"
                        class="rounded-lg"
                    />
                </div>
                <div class="grid min-w-0 grid-cols-1 content-start gap-1.5">
                    <Label for="date_to" class="leading-snug text-foreground"
                        >Deleted until</Label
                    >
                    <Input
                        id="date_to"
                        v-model="dateTo"
                        type="date"
                        class="rounded-lg"
                    />
                </div>
                <div class="grid min-w-0 grid-cols-1 content-start gap-1.5">
                    <Label for="deleted_by" class="leading-snug text-foreground"
                        >Deleted by</Label
                    >
                    <Select v-model="deletedBySelection">
                        <SelectTrigger
                            id="deleted_by"
                            class="w-full min-w-0 rounded-lg"
                        >
                            <SelectValue placeholder="All users" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All users</SelectItem>
                            <SelectItem
                                v-for="user in deleters"
                                :key="user.id"
                                :value="String(user.id)"
                            >
                                {{ user.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div
                    class="flex min-w-0 items-center gap-2 lg:col-span-3 lg:justify-end xl:col-span-1"
                >
                    <Button class="flex-1 lg:flex-none" @click="applyFilters"
                        >Apply filters</Button
                    >
                    <Button
                        v-if="hasActiveFilters"
                        variant="outline"
                        size="icon"
                        aria-label="Clear filters"
                        title="Clear filters"
                        @click="resetFilters"
                    >
                        <RotateCcw />
                    </Button>
                </div>
            </div>
        </div>

        <!-- Bulk Action Bar -->
        <div
            v-if="hasSelection"
            class="flex flex-col gap-3 rounded-xl border border-primary/25 bg-primary/5 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between dark:border-primary/30 dark:bg-primary/10"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-3 sm:justify-start"
            >
                <span
                    class="prism-pill border-primary/25 bg-primary/10 text-primary"
                    >{{ selectedIds.size }} selected</span
                >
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
                    class="text-primary"
                    @click="openBulkRestoreDialog"
                >
                    <RotateCcw />
                    <span>Restore</span>
                </Button>
                <Button
                    variant="destructive"
                    size="sm"
                    @click="openBulkForceDeleteDialog"
                >
                    <Trash2 />
                    <span>Delete permanently</span>
                </Button>
            </div>
        </div>

        <!-- Main Deleted Products Content -->
        <div class="flex min-w-0 flex-col gap-4">
            <!-- Mobile Cards (< 768px) -->
            <div class="grid grid-cols-1 gap-4 md:hidden">
                <div
                    v-if="products.data.length === 0"
                    class="rounded-xl border border-dashed border-border text-center"
                >
                    <EmptyState
                        icon="trash"
                        :title="
                            hasActiveFilters
                                ? 'No matching deleted products'
                                : 'No deleted products yet'
                        "
                        :description="
                            hasActiveFilters
                                ? 'Try a different search or clear your filters.'
                                : 'Products you move to trash will appear here, where you can restore them or delete them permanently.'
                        "
                        :action-label="
                            hasActiveFilters
                                ? 'Clear filters'
                                : 'Back to products'
                        "
                        :action-href="
                            hasActiveFilters ? undefined : productsIndex.url()
                        "
                        @action="hasActiveFilters ? resetFilters() : undefined"
                    />
                </div>
                <div
                    v-for="p in products.data"
                    :key="p.id"
                    class="prism-panel flex flex-col p-4"
                    :class="{
                        'border-primary/40 bg-primary/3 ring-1 ring-primary/20':
                            selectedIds.has(p.id),
                    }"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-start gap-3">
                            <Checkbox
                                :model-value="selectedIds.has(p.id)"
                                @update:model-value="() => toggleSelect(p.id)"
                                aria-label="Select product"
                                class="mt-1"
                            />
                            <div class="min-w-0">
                                <div
                                    class="font-medium wrap-break-word text-foreground"
                                >
                                    {{ p.name }}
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
                                        >{{ statusLabel(p.type) }}</span
                                    >
                                </div>
                            </div>
                        </div>
                    </div>
                    <div
                        class="mt-4 grid grid-cols-1 gap-2 border-t border-border pt-3 text-sm"
                    >
                        <div class="flex items-start justify-between gap-4">
                            <span class="shrink-0 text-muted-foreground"
                                >Date deleted:</span
                            >
                            <span
                                class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                                >{{ formatDateTime(p.deleted_at) }}</span
                            >
                        </div>
                        <div class="flex items-start justify-between gap-4">
                            <span class="shrink-0 text-muted-foreground"
                                >Deleted by:</span
                            >
                            <span
                                class="min-w-0 text-right font-medium wrap-break-word text-foreground tabular-nums"
                                >{{ p.deleted_by?.name ?? 'System' }}</span
                            >
                        </div>
                        <div
                            v-if="p.deletion_reason"
                            class="flex flex-col gap-0.5"
                        >
                            <span class="text-muted-foreground">Reason:</span>
                            <span class="wrap-break-word text-foreground">{{
                                p.deletion_reason
                            }}</span>
                        </div>
                    </div>
                    <div
                        class="mt-4 flex flex-col gap-2 border-t border-border pt-3 min-[400px]:flex-row"
                    >
                        <Button
                            variant="outline"
                            size="sm"
                            class="min-h-11 min-[400px]:flex-1"
                            @click="openRestoreDialog(p)"
                        >
                            <RotateCcw class="text-primary" />
                            <span>Restore</span>
                        </Button>
                        <Button
                            variant="destructive"
                            size="sm"
                            class="min-h-11 min-[400px]:flex-1"
                            @click="openForceDeleteDialog(p)"
                        >
                            <Trash2 />
                            <span>Delete permanently</span>
                        </Button>
                    </div>
                </div>
            </div>

            <!-- Desktop Table (>= 768px) -->
            <div class="prism-panel hidden overflow-hidden md:block">
                <div class="prism-table-scroll">
                    <table
                        class="table-fixed"
                        :class="
                            products.data.length > 0 ? 'min-w-[1480px]' : ''
                        "
                    >
                        <caption class="sr-only">
                            Deleted products in trash
                        </caption>
                        <colgroup v-if="products.data.length > 0">
                            <col class="w-12" />
                            <col class="w-40" />
                            <col />
                            <col class="w-28" />
                            <col class="w-36" />
                            <col class="w-44" />
                            <col class="w-36" />
                            <col class="w-40" />
                            <col class="w-72" />
                        </colgroup>
                        <thead class="border-b border-border text-left">
                            <tr>
                                <th class="px-4 py-3.5">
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
                                <th scope="col" class="px-4 py-3.5">
                                    Product code
                                </th>
                                <th scope="col" class="px-4 py-3.5">
                                    Product name
                                </th>
                                <th scope="col" class="px-4 py-3.5">Type</th>
                                <th scope="col" class="px-4 py-3.5">
                                    Category
                                </th>
                                <th scope="col" class="px-4 py-3.5">
                                    Date deleted
                                </th>
                                <th scope="col" class="px-4 py-3.5">
                                    Deleted by
                                </th>
                                <th scope="col" class="px-4 py-3.5">Reason</th>
                                <th scope="col" class="px-4 py-3.5 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-if="products.data.length === 0">
                                <td colspan="9" class="p-0 text-center">
                                    <EmptyState
                                        icon="trash"
                                        :title="
                                            hasActiveFilters
                                                ? 'No matching deleted products'
                                                : 'No deleted products yet'
                                        "
                                        :description="
                                            hasActiveFilters
                                                ? 'Try a different search or clear your filters.'
                                                : 'Products you move to trash will appear here, where you can restore them or delete them permanently.'
                                        "
                                        :action-label="
                                            hasActiveFilters
                                                ? 'Clear filters'
                                                : 'Back to products'
                                        "
                                        :action-href="
                                            hasActiveFilters
                                                ? undefined
                                                : productsIndex.url()
                                        "
                                        @action="
                                            hasActiveFilters
                                                ? resetFilters()
                                                : undefined
                                        "
                                    />
                                </td>
                            </tr>
                            <tr
                                v-for="p in products.data"
                                :key="p.id"
                                class="transition-colors hover:bg-muted/30"
                                :class="{
                                    'bg-primary/5 hover:bg-primary/8':
                                        selectedIds.has(p.id),
                                }"
                            >
                                <td class="px-4 py-3">
                                    <Checkbox
                                        :model-value="selectedIds.has(p.id)"
                                        @update:model-value="
                                            () => toggleSelect(p.id)
                                        "
                                        aria-label="Select product"
                                    />
                                </td>
                                <td class="px-4 py-3">
                                    <AdminCodeBadge
                                        :value="p.sku"
                                        class="max-w-full break-all"
                                    />
                                </td>
                                <td
                                    class="px-4 py-3 font-medium wrap-break-word text-foreground"
                                >
                                    {{ p.name }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span
                                        class="prism-pill"
                                        :class="
                                            p.type === 'consumable'
                                                ? 'border-border bg-muted text-foreground'
                                                : 'border-status-info/25 bg-status-info/10 text-status-info'
                                        "
                                        >{{ statusLabel(p.type) }}</span
                                    >
                                </td>
                                <td
                                    class="truncate px-4 py-3 text-muted-foreground"
                                    :title="p.category ?? undefined"
                                >
                                    {{ p.category ?? '—' }}
                                </td>
                                <td
                                    class="px-4 py-3 text-muted-foreground tabular-nums"
                                >
                                    {{ formatDateTime(p.deleted_at) }}
                                </td>
                                <td
                                    class="truncate px-4 py-3 text-muted-foreground"
                                    :title="p.deleted_by?.name ?? undefined"
                                >
                                    {{ p.deleted_by?.name ?? '—' }}
                                </td>
                                <td
                                    class="truncate px-4 py-3 text-muted-foreground"
                                    :title="p.deletion_reason ?? undefined"
                                >
                                    {{ p.deletion_reason ?? 'No reason given' }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap"
                                >
                                    <div
                                        class="flex items-center justify-end gap-1.5 whitespace-nowrap"
                                    >
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            @click="openRestoreDialog(p)"
                                        >
                                            <RotateCcw class="text-primary" />
                                            <span>Restore</span>
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            class="text-status-danger hover:bg-status-danger/10 hover:text-status-danger"
                                            @click="openForceDeleteDialog(p)"
                                        >
                                            <Trash2 />
                                            <span>Delete permanently</span>
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pagination -->
            <div
                v-if="products.links.length > 3"
                class="flex min-w-0 items-center justify-center"
            >
                <AdminPagination :links="products.links" />
            </div>
        </div>

        <Dialog v-model:open="restoreDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader class="min-w-0">
                    <DialogTitle class="flex items-start gap-2 leading-snug">
                        <RotateCcw
                            class="mt-0.5 size-5 shrink-0 text-primary"
                        />
                        <span>Restore this product?</span>
                    </DialogTitle>
                    <DialogDescription class="wrap-break-word"
                        ><strong class="text-foreground">{{
                            selectedProduct?.name
                        }}</strong>
                        <span class="font-mono text-xs"
                            >({{ selectedProduct?.sku }})</span
                        >
                        will return to your product list with the same status as
                        before.</DialogDescription
                    >
                </DialogHeader>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button :disabled="isProcessing" @click="confirmRestore">
                        {{ isProcessing ? 'Restoring…' : 'Restore' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="forceDeleteDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader class="min-w-0">
                    <DialogTitle
                        class="flex items-start gap-2 leading-snug text-status-danger"
                    >
                        <AlertTriangle class="mt-0.5 size-5 shrink-0" />
                        <span>Delete this product permanently?</span>
                    </DialogTitle>
                    <DialogDescription class="wrap-break-word"
                        ><strong class="text-foreground">{{
                            selectedProduct?.name
                        }}</strong>
                        <span class="font-mono text-xs"
                            >({{ selectedProduct?.sku }})</span
                        >
                        will be removed from PRISM for good.</DialogDescription
                    >
                </DialogHeader>
                <div
                    class="rounded-lg border border-status-danger/25 bg-status-danger/10 p-4 text-sm text-foreground"
                >
                    <span class="font-semibold text-status-danger"
                        >Warning:</span
                    >
                    You can't undo this. You won't be able to restore this
                    product.
                </div>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="isProcessing"
                        @click="confirmForceDelete"
                    >
                        {{ isProcessing ? 'Deleting…' : 'Delete permanently' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="bulkRestoreDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader class="min-w-0">
                    <DialogTitle class="flex items-start gap-2 leading-snug">
                        <RotateCcw
                            class="mt-0.5 size-5 shrink-0 text-primary"
                        />
                        <span>Restore the selected products?</span>
                    </DialogTitle>
                    <DialogDescription class="wrap-break-word"
                        ><strong class="text-foreground tabular-nums"
                            >{{ selectedIds.size }} selected
                            {{
                                selectedIds.size === 1 ? 'product' : 'products'
                            }}</strong
                        >
                        will return to your product list with the same status as
                        before.</DialogDescription
                    >
                </DialogHeader>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        :disabled="isProcessing"
                        @click="confirmBulkRestore"
                    >
                        {{ isProcessing ? 'Restoring…' : 'Restore' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="bulkForceDeleteDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader class="min-w-0">
                    <DialogTitle
                        class="flex items-start gap-2 leading-snug text-status-danger"
                    >
                        <AlertTriangle class="mt-0.5 size-5 shrink-0" />
                        <span>Delete the selected products permanently?</span>
                    </DialogTitle>
                    <DialogDescription class="wrap-break-word"
                        ><strong class="text-foreground tabular-nums"
                            >{{ selectedIds.size }} selected
                            {{
                                selectedIds.size === 1 ? 'product' : 'products'
                            }}</strong
                        >
                        will be removed from PRISM for good.</DialogDescription
                    >
                </DialogHeader>
                <div
                    class="rounded-lg border border-status-danger/25 bg-status-danger/10 p-4 text-sm text-foreground"
                >
                    <span class="font-semibold text-status-danger"
                        >Warning:</span
                    >
                    You can't undo this. Products linked to other records, such
                    as purchase orders, can't be deleted permanently.
                </div>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="isProcessing"
                        @click="confirmBulkForceDelete"
                    >
                        {{ isProcessing ? 'Deleting…' : 'Delete permanently' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
