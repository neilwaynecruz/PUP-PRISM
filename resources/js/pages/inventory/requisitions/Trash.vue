<script setup lang="ts">
defineOptions({
    name: 'RequisitionTrashPage',
    layout: {
        breadcrumbs: [
            { title: 'Requests', href: requisitionsIndex() },
            { title: 'Deleted requests', href: requisitionsTrash() },
        ],
    },
});

import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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
    index as requisitionsIndex,
    restore,
    trash as requisitionsTrash,
} from '@/routes/inventory/requisitions';

type PaginationLink = { url: string | null; label: string; active: boolean };

type UserStub = { id: number; name: string; email: string };

type RequisitionRow = {
    id: number;
    status: string;
    requester: { name: string } | null;
    created_at: string;
    deleted_at: string;
    deleted_by: UserStub | null;
    deletion_reason: string | null;
};

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
};

const props = defineProps<{
    requisitions: Paginated<RequisitionRow>;
    filters: {
        search: string;
        date_from: string;
        date_to: string;
        deleted_by: number | null;
    };
    deleters: { id: number; name: string }[];
}>();

const search = ref(props.filters.search);
const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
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
    return search.value || dateFrom.value || dateTo.value || deletedBy.value;
});

const isFiltered = computed(() =>
    Boolean(
        props.filters.search ||
        props.filters.date_from ||
        props.filters.date_to ||
        props.filters.deleted_by,
    ),
);

const emptyTitle = computed(() =>
    isFiltered.value ? 'No matching requests' : 'No deleted requests yet',
);

const emptyDescription = computed(() =>
    isFiltered.value
        ? 'Try a different search or clear your filters.'
        : 'Requests moved to trash appear here. You have 30 days to restore them before they are deleted permanently.',
);

function statusBadgeClass(value: string): string {
    switch (value.toLowerCase()) {
        case 'submitted':
        case 'backordered':
            return 'border-status-warning/25 bg-status-warning/10 text-status-warning';
        case 'approved':
            return 'border-status-info/25 bg-status-info/10 text-status-info';
        case 'partiallyissued':
            return 'border-primary/25 bg-primary/10 text-primary';
        case 'issued':
        case 'closed':
            return 'border-status-success/25 bg-status-success/10 text-status-success';
        case 'rejected':
            return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
        default:
            return 'border-border bg-muted/60 text-muted-foreground';
    }
}

function applyFilters(): void {
    router.get(
        requisitionsTrash.url(),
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
        return '—';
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

const selectedRequisition = ref<RequisitionRow | null>(null);
const restoreDialogOpen = ref(false);
const forceDeleteDialogOpen = ref(false);
const bulkRestoreDialogOpen = ref(false);
const bulkForceDeleteDialogOpen = ref(false);
const {
    selectedIds,
    allSelected,
    someSelected,
    hasSelection,
    toggleSelectAll,
    toggleSelect,
    clearSelection,
} = useBulkSelection(() => props.requisitions.data);

const selectedLabel = computed(
    () =>
        `${selectedIds.value.size} ${selectedIds.value.size === 1 ? 'request' : 'requests'}`,
);

function openRestoreDialog(requisition: RequisitionRow): void {
    selectedRequisition.value = requisition;
    restoreDialogOpen.value = true;
}

function openForceDeleteDialog(requisition: RequisitionRow): void {
    selectedRequisition.value = requisition;
    forceDeleteDialogOpen.value = true;
}

function openBulkRestoreDialog(): void {
    bulkRestoreDialogOpen.value = true;
}

function openBulkForceDeleteDialog(): void {
    bulkForceDeleteDialogOpen.value = true;
}

function confirmRestore(): void {
    if (!selectedRequisition.value) {
        return;
    }

    router.put(
        restore.url(selectedRequisition.value.id),
        {},
        {
            onSuccess: () => {
                restoreDialogOpen.value = false;
                selectedRequisition.value = null;
            },
        },
    );
}

function confirmForceDelete(): void {
    if (!selectedRequisition.value) {
        return;
    }

    router.delete(forceDelete.url(selectedRequisition.value.id), {
        onSuccess: () => {
            forceDeleteDialogOpen.value = false;
            selectedRequisition.value = null;
        },
    });
}

function confirmBulkRestore(): void {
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
        },
    );
}

function confirmBulkForceDelete(): void {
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
        },
    );
}
</script>

<template>
    <Head title="Deleted requests" />

    <div class="prism-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Deleted requests"
                description="Restore requests that were moved to trash, or delete them permanently."
                class="min-w-0 sm:flex-1 sm:basis-72"
            />
            <div class="prism-actions">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="requisitionsIndex.url()"
                        >Back to requests</Link
                    >
                </Button>
            </div>
        </div>

        <!-- Filters -->
        <div class="prism-panel">
            <div class="border-b border-border px-4 py-4 sm:px-6">
                <h2 class="prism-section-title">Filters</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Find a request by keyword, date deleted, or who deleted it.
                </p>
            </div>
            <div
                class="grid grid-cols-1 items-end gap-4 p-4 sm:grid-cols-2 sm:p-6 xl:grid-cols-4"
            >
                <div class="grid min-w-0 gap-2">
                    <Label for="search">Search</Label>
                    <Input
                        id="search"
                        v-model="search"
                        aria-label="Search deleted requests"
                        placeholder="Search by number or name"
                        @keyup.enter="applyFilters"
                    />
                </div>
                <div class="grid min-w-0 gap-2">
                    <Label for="date_from">Deleted from</Label>
                    <Input id="date_from" v-model="dateFrom" type="date" />
                </div>
                <div class="grid min-w-0 gap-2">
                    <Label for="date_to">Deleted until</Label>
                    <Input id="date_to" v-model="dateTo" type="date" />
                </div>
                <div class="grid min-w-0 grid-cols-1 gap-2">
                    <Label for="deleted_by">Deleted by</Label>
                    <Select v-model="deletedBySelection">
                        <SelectTrigger id="deleted_by" class="w-full min-w-0">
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
                <div class="prism-actions sm:col-span-2 xl:col-span-4">
                    <Button @click="applyFilters">Apply filters</Button>
                    <Button
                        v-if="hasActiveFilters"
                        variant="ghost"
                        @click="resetFilters"
                        >Clear filters</Button
                    >
                </div>
            </div>
        </div>

        <!-- Bulk action bar -->
        <div
            v-if="hasSelection"
            class="prism-toolbar rounded-xl border border-primary/20 bg-primary/5 px-4 py-3 text-sm sm:justify-between"
        >
            <span class="font-medium text-primary tabular-nums"
                >{{ selectedIds.size }} selected</span
            >
            <div class="prism-actions">
                <Button
                    variant="outline"
                    size="sm"
                    @click="openBulkRestoreDialog"
                    >Restore</Button
                >
                <Button
                    variant="destructive"
                    size="sm"
                    @click="openBulkForceDeleteDialog"
                    >Delete permanently</Button
                >
            </div>
        </div>

        <div class="prism-panel overflow-hidden">
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-4 sm:px-6"
            >
                <h2 class="prism-section-title">Requests in trash</h2>
                <span
                    class="prism-pill border-border bg-muted/60 text-muted-foreground"
                    >{{ requisitions.data.length }} on this page</span
                >
            </div>

            <!-- Mobile Record Cards -->
            <div
                v-if="requisitions.data.length"
                class="grid grid-cols-1 gap-3 p-3 sm:grid-cols-2 sm:p-4 md:hidden"
                data-testid="requisitions-trash-mobile-list"
            >
                <article
                    v-for="r in requisitions.data"
                    :key="`mobile-${r.id}`"
                    class="min-w-0 rounded-xl border border-border bg-background/60 p-4"
                    :class="{ 'bg-primary/5': selectedIds.has(r.id) }"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <Checkbox
                                :model-value="selectedIds.has(r.id)"
                                class="mt-0.5"
                                :aria-label="`Select request #${r.id}`"
                                @update:model-value="() => toggleSelect(r.id)"
                            />
                            <div class="min-w-0">
                                <h3 class="font-mono text-sm font-semibold">
                                    Request #{{ r.id }}
                                </h3>
                                <p
                                    class="mt-0.5 text-xs wrap-break-word text-muted-foreground"
                                >
                                    {{ r.requester?.name ?? '—' }}
                                </p>
                            </div>
                        </div>
                        <span
                            class="prism-pill"
                            :class="statusBadgeClass(r.status)"
                        >
                            {{ statusLabel(r.status) }}
                        </span>
                    </div>
                    <dl class="mt-3 grid grid-cols-2 gap-2 text-xs">
                        <div class="min-w-0">
                            <dt class="text-muted-foreground">Date created</dt>
                            <dd class="mt-0.5 text-foreground tabular-nums">
                                {{ formatDateTime(r.created_at) }}
                            </dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-muted-foreground">Date deleted</dt>
                            <dd class="mt-0.5 text-foreground tabular-nums">
                                {{ formatDateTime(r.deleted_at) }}
                            </dd>
                        </div>
                        <div class="col-span-2 min-w-0">
                            <dt class="text-muted-foreground">Reason</dt>
                            <dd class="mt-0.5 wrap-break-word text-foreground">
                                {{ r.deletion_reason ?? '—' }}
                            </dd>
                        </div>
                    </dl>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            class="flex-1"
                            @click="openRestoreDialog(r)"
                        >
                            Restore
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            class="flex-1 text-status-danger hover:text-status-danger"
                            @click="openForceDeleteDialog(r)"
                        >
                            Delete permanently
                        </Button>
                    </div>
                </article>
            </div>
            <div v-else class="md:hidden">
                <EmptyState
                    icon="requisition"
                    :title="emptyTitle"
                    :description="emptyDescription"
                    :action-label="isFiltered ? '' : 'Back to requests'"
                    :action-href="requisitionsIndex.url()"
                />
            </div>

            <div class="prism-table-scroll hidden md:block">
                <table
                    class="text-sm"
                    :class="{ 'min-w-[900px]': requisitions.data.length }"
                >
                    <thead class="text-left">
                        <tr class="[&>th]:px-2.5 [&>th]:py-3">
                            <th class="w-10">
                                <Checkbox
                                    :model-value="
                                        allSelected
                                            ? true
                                            : someSelected
                                              ? 'indeterminate'
                                              : false
                                    "
                                    @update:model-value="toggleSelectAll"
                                    aria-label="Select all deleted requests on this page"
                                />
                            </th>
                            <th>Request</th>
                            <th>Status</th>
                            <th>Requested by</th>
                            <th>Date created</th>
                            <th>Date deleted</th>
                            <th>Deleted by</th>
                            <th>Reason</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-if="requisitions.data.length === 0">
                            <td colspan="9" class="p-0">
                                <EmptyState
                                    icon="requisition"
                                    :title="emptyTitle"
                                    :description="emptyDescription"
                                    :action-label="
                                        isFiltered ? '' : 'Back to requests'
                                    "
                                    :action-href="requisitionsIndex.url()"
                                />
                            </td>
                        </tr>
                        <tr
                            v-for="r in requisitions.data"
                            :key="r.id"
                            class="transition-colors [&>td]:px-2.5 [&>td]:py-3"
                            :class="{ 'bg-primary/5': selectedIds.has(r.id) }"
                        >
                            <td>
                                <Checkbox
                                    :model-value="selectedIds.has(r.id)"
                                    @update:model-value="
                                        () => toggleSelect(r.id)
                                    "
                                    :aria-label="`Select request #${r.id}`"
                                />
                            </td>
                            <td
                                class="font-mono text-xs text-muted-foreground tabular-nums"
                            >
                                #{{ r.id }}
                            </td>
                            <td>
                                <span
                                    class="prism-pill"
                                    :class="statusBadgeClass(r.status)"
                                >
                                    {{ statusLabel(r.status) }}
                                </span>
                            </td>
                            <td class="min-w-28 text-muted-foreground">
                                {{ r.requester?.name ?? '—' }}
                            </td>
                            <td
                                class="min-w-24 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ formatDateTime(r.created_at) }}
                            </td>
                            <td
                                class="min-w-24 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ formatDateTime(r.deleted_at) }}
                            </td>
                            <td class="min-w-28 text-muted-foreground">
                                {{ r.deleted_by?.name ?? '—' }}
                            </td>
                            <td
                                class="max-w-[120px] truncate text-muted-foreground"
                                :title="r.deletion_reason ?? undefined"
                            >
                                {{ r.deletion_reason ?? '—' }}
                            </td>
                            <td class="text-right">
                                <div
                                    class="flex flex-col items-end gap-1 2xl:flex-row 2xl:items-center 2xl:justify-end"
                                >
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        class="px-2"
                                        @click="openRestoreDialog(r)"
                                    >
                                        Restore
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        class="px-2 text-status-danger hover:text-status-danger"
                                        @click="openForceDeleteDialog(r)"
                                    >
                                        Delete permanently
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <Dialog v-model:open="restoreDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Restore this request?</DialogTitle>
                    <DialogDescription>
                        Request
                        <strong>#{{ selectedRequisition?.id }}</strong> will
                        return to the requests list.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button @click="confirmRestore">Restore</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="forceDeleteDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle class="text-status-danger"
                        >Delete this request permanently?</DialogTitle
                    >
                    <DialogDescription>
                        Request
                        <strong>#{{ selectedRequisition?.id }}</strong> will be
                        removed for good.
                        <span class="mt-2 block font-medium text-status-danger"
                            >You can't undo this.</span
                        >
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button variant="destructive" @click="confirmForceDelete"
                        >Delete permanently</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="bulkRestoreDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Restore {{ selectedLabel }}?</DialogTitle>
                    <DialogDescription>
                        <strong>{{ selectedLabel }}</strong> will return to the
                        requests list.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button @click="confirmBulkRestore">Restore</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="bulkForceDeleteDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle class="text-status-danger"
                        >Delete {{ selectedLabel }} permanently?</DialogTitle
                    >
                    <DialogDescription>
                        <strong>{{ selectedLabel }}</strong> will be removed for
                        good.
                        <span class="mt-2 block font-medium text-status-danger"
                            >You can't undo this.</span
                        >
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        @click="confirmBulkForceDelete"
                        >Delete permanently</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <AdminPagination
            :links="requisitions.links"
            label="Deleted request pages"
        />
    </div>
</template>
