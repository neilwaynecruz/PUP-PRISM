<script setup lang="ts">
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
    index as bookingsIndex,
    restore,
    trash as bookingsTrash,
} from '@/routes/inventory/bookings';

type PaginationLink = { url: string | null; label: string; active: boolean };

type UserStub = { id: number; name: string; email: string };

type BookingRow = {
    id: number;
    asset_label: string | null;
    status: string;
    start: string;
    end: string;
    requester: { name: string } | null;
    deleted_at: string;
    deleted_by: UserStub | null;
    deletion_reason: string | null;
};

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
};

const props = defineProps<{
    bookings: Paginated<BookingRow>;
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
const deletedBy = ref(props.filters.deleted_by ?? '');

const deletedBySelection = computed({
    get: () => String(deletedBy.value || 'all'),
    set: (value: string) => {
        deletedBy.value = value === 'all' ? '' : value;
    },
});

defineOptions({
    name: 'BookingTrashPage',
    layout: {
        breadcrumbs: [
            { title: 'Bookings', href: bookingsIndex() },
            { title: 'Deleted bookings', href: bookingsTrash() },
        ],
    },
});

const hasActiveFilters = computed(() => {
    return search.value || dateFrom.value || dateTo.value || deletedBy.value;
});

const hasAppliedFilters = computed(() =>
    Boolean(
        props.filters.search ||
        props.filters.date_from ||
        props.filters.date_to ||
        props.filters.deleted_by,
    ),
);

const emptyStateTitle = computed(() =>
    hasAppliedFilters.value
        ? 'No matching deleted bookings'
        : 'No deleted bookings',
);

const emptyStateDescription = computed(() =>
    hasAppliedFilters.value
        ? 'Try a different search or clear your filters.'
        : 'Bookings moved to trash appear here. You have 30 days to restore them before they are deleted permanently.',
);

function statusPillClass(status: string): string {
    switch (status.toLowerCase()) {
        case 'approved':
            return 'border-status-success/30 bg-status-success/10 text-status-success';
        case 'rejected':
            return 'border-status-danger/30 bg-status-danger/10 text-status-danger';
        case 'cancelled':
            return 'border-border bg-muted text-muted-foreground';
        default:
            return 'border-status-warning/30 bg-status-warning/10 text-status-warning';
    }
}

function applyFilters(): void {
    router.get(
        bookingsTrash.url(),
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

const selectedBooking = ref<BookingRow | null>(null);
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
} = useBulkSelection(() => props.bookings.data);

function openRestoreDialog(booking: BookingRow): void {
    selectedBooking.value = booking;
    restoreDialogOpen.value = true;
}

function openForceDeleteDialog(booking: BookingRow): void {
    selectedBooking.value = booking;
    forceDeleteDialogOpen.value = true;
}

function openBulkRestoreDialog(): void {
    bulkRestoreDialogOpen.value = true;
}

function openBulkForceDeleteDialog(): void {
    bulkForceDeleteDialogOpen.value = true;
}

function confirmRestore(): void {
    if (!selectedBooking.value) {
        return;
    }

    router.put(
        restore.url(selectedBooking.value.id),
        {},
        {
            onSuccess: () => {
                restoreDialogOpen.value = false;
                selectedBooking.value = null;
            },
        },
    );
}

function confirmForceDelete(): void {
    if (!selectedBooking.value) {
        return;
    }

    router.delete(forceDelete.url(selectedBooking.value.id), {
        onSuccess: () => {
            forceDeleteDialogOpen.value = false;
            selectedBooking.value = null;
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
    <Head title="Deleted bookings" />

    <div class="prism-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Deleted bookings"
                description="Restore bookings that were moved to trash, or delete them permanently."
            />
            <div class="prism-actions">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="bookingsIndex.url()">Back to bookings</Link>
                </Button>
            </div>
        </div>

        <!-- Filters -->
        <div class="prism-panel">
            <div class="space-y-1 border-b border-border px-4 py-4 sm:px-6">
                <div class="prism-section-title">Filters</div>
                <div class="text-sm text-muted-foreground">
                    Find deleted bookings by asset tag, date deleted, or who
                    deleted them.
                </div>
            </div>
            <div
                class="prism-panel-body grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 [&>div]:min-w-0"
            >
                <div class="grid grid-cols-1 gap-2">
                    <Label for="search">Search</Label>
                    <Input
                        id="search"
                        v-model="search"
                        aria-label="Search deleted bookings"
                        placeholder="Search by asset tag"
                        class="rounded-lg"
                        @keyup.enter="applyFilters"
                    />
                </div>
                <div class="grid grid-cols-1 gap-2">
                    <Label for="date_from">Deleted on or after</Label>
                    <Input
                        id="date_from"
                        v-model="dateFrom"
                        type="date"
                        class="rounded-lg"
                    />
                </div>
                <div class="grid grid-cols-1 gap-2">
                    <Label for="date_to">Deleted on or before</Label>
                    <Input
                        id="date_to"
                        v-model="dateTo"
                        type="date"
                        class="rounded-lg"
                    />
                </div>
                <div class="grid grid-cols-1 gap-2">
                    <Label for="deleted_by">Deleted by</Label>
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
                <div class="prism-actions sm:col-span-full sm:justify-end">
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
            class="flex flex-col gap-2 rounded-lg border border-primary/20 bg-primary/5 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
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
                <div class="prism-section-title min-w-0">Bookings in trash</div>
                <span
                    class="prism-pill border-border bg-muted/60 text-muted-foreground"
                    >{{ bookings.data.length }} on this page</span
                >
            </div>

            <!-- Mobile Record Cards -->
            <div
                v-if="bookings.data.length"
                class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 md:hidden"
                data-testid="bookings-trash-mobile-list"
            >
                <article
                    v-for="b in bookings.data"
                    :key="`mobile-${b.id}`"
                    class="flex min-w-0 flex-col rounded-xl border border-border bg-background/60 p-4"
                    :class="{ 'bg-primary/5': selectedIds.has(b.id) }"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div
                            class="flex min-w-0 flex-1 basis-36 items-start gap-3"
                        >
                            <Checkbox
                                :model-value="selectedIds.has(b.id)"
                                class="mt-1 shrink-0"
                                aria-label="Select booking"
                                @update:model-value="() => toggleSelect(b.id)"
                            />
                            <div class="min-w-0 wrap-break-word">
                                <h2 class="font-semibold text-foreground">
                                    {{ b.asset_label ?? '—' }}
                                </h2>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    Requested by
                                    {{ b.requester?.name ?? 'an unknown user' }}
                                </p>
                            </div>
                        </div>
                        <span
                            class="prism-pill"
                            :class="statusPillClass(b.status)"
                        >
                            {{ statusLabel(b.status) }}
                        </span>
                    </div>
                    <dl
                        class="mt-4 mb-4 grid grid-cols-1 gap-3 text-xs [&_dd]:wrap-break-word [&>div]:min-w-0"
                    >
                        <div>
                            <dt class="text-muted-foreground">Schedule</dt>
                            <dd class="mt-0.5 text-foreground tabular-nums">
                                {{ formatDateTime(b.start) }} –
                                {{ formatDateTime(b.end) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Date deleted</dt>
                            <dd class="mt-0.5 text-foreground tabular-nums">
                                {{ formatDateTime(b.deleted_at) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Reason</dt>
                            <dd class="mt-0.5 text-foreground">
                                {{ b.deletion_reason ?? '—' }}
                            </dd>
                        </div>
                    </dl>
                    <div class="mt-auto grid grid-cols-1 gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            @click="openRestoreDialog(b)"
                        >
                            Restore
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            class="text-status-danger hover:text-status-danger"
                            @click="openForceDeleteDialog(b)"
                        >
                            Delete permanently
                        </Button>
                    </div>
                </article>
            </div>
            <div v-else class="md:hidden">
                <EmptyState
                    icon="booking"
                    :title="emptyStateTitle"
                    :description="emptyStateDescription"
                    action-label="Back to bookings"
                    :action-href="bookingsIndex.url()"
                />
            </div>

            <div class="prism-table-scroll hidden md:block">
                <table
                    class="w-full text-sm"
                    :class="{ 'min-w-[1200px]': bookings.data.length > 0 }"
                >
                    <thead class="border-b border-border text-left">
                        <tr class="[&>th]:px-4 [&>th]:py-3">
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
                                    aria-label="Select all bookings"
                                />
                            </th>
                            <th>Asset</th>
                            <th>Status</th>
                            <th>Requested by</th>
                            <th>Start</th>
                            <th>End</th>
                            <th>Date deleted</th>
                            <th>Deleted by</th>
                            <th>Reason</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-if="bookings.data.length === 0">
                            <td colspan="10" class="p-0">
                                <EmptyState
                                    icon="booking"
                                    :title="emptyStateTitle"
                                    :description="emptyStateDescription"
                                    action-label="Back to bookings"
                                    :action-href="bookingsIndex.url()"
                                />
                            </td>
                        </tr>
                        <tr
                            v-for="b in bookings.data"
                            :key="b.id"
                            class="transition-colors hover:bg-muted/30 [&>td]:px-4 [&>td]:py-3"
                            :class="{ 'bg-primary/5': selectedIds.has(b.id) }"
                        >
                            <td>
                                <Checkbox
                                    :model-value="selectedIds.has(b.id)"
                                    @update:model-value="
                                        () => toggleSelect(b.id)
                                    "
                                    aria-label="Select booking"
                                />
                            </td>
                            <td class="min-w-40 font-medium wrap-break-word">
                                {{ b.asset_label ?? '—' }}
                            </td>
                            <td>
                                <span
                                    class="prism-pill"
                                    :class="statusPillClass(b.status)"
                                >
                                    {{ statusLabel(b.status) }}
                                </span>
                            </td>
                            <td class="text-muted-foreground">
                                {{ b.requester?.name ?? '—' }}
                            </td>
                            <td
                                class="whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ formatDateTime(b.start) }}
                            </td>
                            <td
                                class="whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ formatDateTime(b.end) }}
                            </td>
                            <td
                                class="whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ formatDateTime(b.deleted_at) }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ b.deleted_by?.name ?? '—' }}
                            </td>
                            <td
                                class="max-w-[200px] truncate text-muted-foreground"
                                :title="b.deletion_reason ?? undefined"
                            >
                                {{ b.deletion_reason ?? '—' }}
                            </td>
                            <td class="text-right">
                                <div
                                    class="flex items-center justify-end gap-1"
                                >
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        @click="openRestoreDialog(b)"
                                    >
                                        Restore
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        class="text-status-danger hover:text-status-danger"
                                        @click="openForceDeleteDialog(b)"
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
                <DialogHeader class="min-w-0">
                    <DialogTitle>Restore this booking?</DialogTitle>
                    <DialogDescription class="wrap-break-word">
                        The booking for
                        <strong>{{
                            selectedBooking?.asset_label ?? 'this asset'
                        }}</strong>
                        will return to the bookings list.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button @click="confirmRestore">Restore</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="forceDeleteDialogOpen">
            <DialogContent>
                <DialogHeader class="min-w-0">
                    <DialogTitle class="text-status-danger"
                        >Delete this booking permanently?</DialogTitle
                    >
                    <DialogDescription class="wrap-break-word">
                        The booking for
                        <strong>{{
                            selectedBooking?.asset_label ?? 'this asset'
                        }}</strong>
                        will be removed for good.
                        <span class="font-medium text-status-danger"
                            >You can't undo this.</span
                        >
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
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
                    <DialogTitle>Restore the selected bookings?</DialogTitle>
                    <DialogDescription>
                        <strong
                            >{{ selectedIds.size }}
                            {{
                                selectedIds.size === 1 ? 'booking' : 'bookings'
                            }}</strong
                        >
                        will return to the bookings list.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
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
                        >Delete the selected bookings permanently?</DialogTitle
                    >
                    <DialogDescription>
                        <strong
                            >{{ selectedIds.size }}
                            {{
                                selectedIds.size === 1 ? 'booking' : 'bookings'
                            }}</strong
                        >
                        will be removed for good.
                        <span class="font-medium text-status-danger"
                            >You can't undo this.</span
                        >
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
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
            :links="bookings.links"
            label="Deleted booking pages"
        />
    </div>
</template>
