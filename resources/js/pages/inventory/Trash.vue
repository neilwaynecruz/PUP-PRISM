<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, shallowRef, watch } from 'vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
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
import { statusLabel } from '@/lib/statusLabels';
import { trash as inventoryTrash } from '@/routes/inventory';

defineOptions({
    name: 'InventoryTrashPage',
    layout: {
        breadcrumbs: [{ title: 'Trash', href: inventoryTrash() }],
    },
});

type PaginationLink = { url: string | null; label: string; active: boolean };

type UserStub = { id: number; name: string; email: string };

type TrashItem = {
    id: number;
    type: 'product' | 'booking' | 'requisition';
    label: string;
    meta: string | null;
    deleted_at: string;
    deleted_by: UserStub | null;
    deletion_reason: string | null;
    restore_url: string;
};

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
};

const props = defineProps<{
    filters: { search: string; type: string };
    items: Paginated<TrashItem>;
}>();

const search = shallowRef(props.filters.search ?? '');
const type = shallowRef(props.filters.type ?? '');

const dateTimeFormatter = new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
});

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return dateTimeFormatter.format(new Date(iso));
}

const hasActiveFilters = computed(
    () => search.value !== '' || type.value !== '',
);

const isFiltered = computed(() =>
    Boolean(props.filters.search || props.filters.type),
);
const emptyTitle = computed(() =>
    isFiltered.value ? 'No matching records' : 'Trash is empty',
);
const emptyDescription = computed(() =>
    isFiltered.value
        ? 'Try a different search or clear your filters.'
        : 'Products, bookings, and requests you move to trash will appear here.',
);

let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

function submitTrashFilters(): void {
    router.get(
        inventoryTrash.url(),
        { search: search.value, type: type.value },
        {
            only: ['items', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

watch(search, () => {
    if (searchDebounceTimer !== null) {
        clearTimeout(searchDebounceTimer);
    }

    searchDebounceTimer = setTimeout(() => {
        searchDebounceTimer = null;
        submitTrashFilters();
    }, 250);
});

watch(type, () => {
    if (searchDebounceTimer !== null) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }

    submitTrashFilters();
});

onBeforeUnmount(() => {
    if (searchDebounceTimer !== null) {
        clearTimeout(searchDebounceTimer);
    }
});

const selectedItem = shallowRef<TrashItem | null>(null);
const dialogOpen = shallowRef(false);

function openRestoreDialog(item: TrashItem): void {
    selectedItem.value = item;
    dialogOpen.value = true;
}

function confirmRestore(): void {
    if (!selectedItem.value) {
        return;
    }

    router.put(
        selectedItem.value.restore_url,
        {},
        {
            onSuccess: () => {
                dialogOpen.value = false;
                selectedItem.value = null;
            },
        },
    );
}

function typeLabel(itemType: string): string {
    return itemType === 'requisition' ? 'Request' : statusLabel(itemType);
}

function itemLabel(item: TrashItem): string {
    if (item.type === 'requisition') {
        return item.label.replace(/^Requisition #/, 'Request #');
    }

    if (item.type === 'booking') {
        const separator = item.label.lastIndexOf(' — ');

        if (separator !== -1) {
            return `${item.label.slice(0, separator)} — ${statusLabel(item.label.slice(separator + 3))}`;
        }
    }

    return item.label;
}

function itemDetails(item: TrashItem): string {
    if (!item.meta) {
        return '—';
    }

    return item.type === 'booking' ? item.meta : statusLabel(item.meta);
}

function typeBadgeClass(itemType: string): string {
    switch (itemType) {
        case 'product':
            return 'border-status-info/25 bg-status-info/10 text-status-info';
        case 'booking':
            return 'border-status-warning/30 bg-status-warning/10 text-status-warning';
        case 'requisition':
            return 'border-primary/25 bg-primary/10 text-primary';
        default:
            return 'border-border bg-muted text-muted-foreground';
    }
}
</script>

<template>
    <Head title="Trash" />

    <div class="prism-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Trash"
                description="Find deleted products, bookings, and requests, and restore the ones you still need."
            />
        </div>

        <fieldset class="prism-panel prism-toolbar p-4 sm:items-end sm:px-6">
            <legend class="sr-only">Filter trash</legend>
            <label
                class="grid min-w-0 gap-1.5 text-sm font-medium text-foreground sm:flex-1 sm:basis-64"
            >
                Search trash
                <Input
                    v-model="search"
                    name="trash_search"
                    autocomplete="off"
                    placeholder="Name or product code"
                    class="rounded-lg"
                />
            </label>
            <label
                class="grid min-w-0 gap-1.5 text-sm font-medium text-foreground sm:w-52"
            >
                Record type
                <select v-model="type" name="trash_type" class="prism-field">
                    <option value="">All types</option>
                    <option value="product">Products</option>
                    <option value="booking">Bookings</option>
                    <option value="requisition">Requests</option>
                </select>
            </label>

            <div v-if="hasActiveFilters" class="prism-actions">
                <Button
                    variant="ghost"
                    class="sm:h-9"
                    @click="
                        search = '';
                        type = '';
                    "
                >
                    Clear filters
                </Button>
            </div>
        </fieldset>

        <!-- Mobile Record Cards -->
        <div
            v-if="items.data.length"
            class="grid grid-cols-1 gap-3 md:hidden"
            data-testid="trash-mobile-list"
        >
            <article
                v-for="item in items.data"
                :key="`mobile-${item.type}-${item.id}`"
                class="prism-panel p-4"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            class="font-semibold wrap-break-word text-foreground"
                        >
                            {{ itemLabel(item) }}
                        </h2>
                        <p
                            v-if="item.meta"
                            class="mt-0.5 text-xs wrap-break-word text-muted-foreground"
                            :class="{ 'font-mono': item.type === 'booking' }"
                        >
                            {{ itemDetails(item) }}
                        </p>
                    </div>
                    <span class="prism-pill" :class="typeBadgeClass(item.type)">
                        {{ typeLabel(item.type) }}
                    </span>
                </div>
                <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">
                            Date deleted
                        </dt>
                        <dd class="mt-0.5 text-sm text-foreground tabular-nums">
                            {{ formatDateTime(item.deleted_at) }}
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">
                            Deleted by
                        </dt>
                        <dd
                            class="mt-0.5 text-sm wrap-break-word text-foreground"
                        >
                            {{ item.deleted_by?.name ?? '—' }}
                        </dd>
                    </div>
                    <div class="col-span-2 min-w-0">
                        <dt class="text-xs text-muted-foreground">Reason</dt>
                        <dd
                            class="mt-0.5 text-sm wrap-break-word text-foreground"
                        >
                            {{ item.deletion_reason ?? '—' }}
                        </dd>
                    </div>
                </dl>
                <Button
                    variant="outline"
                    class="mt-4 w-full"
                    @click="openRestoreDialog(item)"
                >
                    Restore
                </Button>
            </article>
        </div>
        <div
            v-else
            class="rounded-xl border border-dashed border-border px-4 py-10 text-center text-sm text-muted-foreground md:hidden"
        >
            <p class="font-medium text-foreground">{{ emptyTitle }}</p>
            <p class="mt-1">{{ emptyDescription }}</p>
        </div>

        <div class="prism-panel hidden overflow-hidden md:block">
            <div class="prism-table-scroll">
                <table :class="{ 'min-w-[880px]': items.data.length > 0 }">
                    <thead class="text-left">
                        <tr class="[&>th]:px-4 [&>th]:py-3">
                            <th>Type</th>
                            <th>Name</th>
                            <th>Details</th>
                            <th>Date deleted</th>
                            <th>Deleted by</th>
                            <th>Reason</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-if="items.data.length === 0">
                            <td
                                class="px-4 py-10 text-center text-sm text-muted-foreground"
                                colspan="7"
                            >
                                <p class="font-medium text-foreground">
                                    {{ emptyTitle }}
                                </p>
                                <p class="mt-1">{{ emptyDescription }}</p>
                            </td>
                        </tr>
                        <tr
                            v-for="item in items.data"
                            :key="item.type + '-' + item.id"
                            class="[&>td]:px-4 [&>td]:py-3"
                        >
                            <td>
                                <span
                                    class="prism-pill"
                                    :class="typeBadgeClass(item.type)"
                                >
                                    {{ typeLabel(item.type) }}
                                </span>
                            </td>
                            <td class="min-w-48 font-medium wrap-break-word">
                                {{ itemLabel(item) }}
                            </td>
                            <td
                                class="whitespace-nowrap text-muted-foreground"
                                :class="{
                                    'font-mono text-xs':
                                        item.type === 'booking',
                                }"
                            >
                                {{ itemDetails(item) }}
                            </td>
                            <td
                                class="whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{ formatDateTime(item.deleted_at) }}
                            </td>
                            <td class="text-muted-foreground">
                                {{ item.deleted_by?.name ?? '—' }}
                            </td>
                            <td
                                class="max-w-[240px] truncate text-muted-foreground"
                                :title="item.deletion_reason ?? undefined"
                            >
                                {{ item.deletion_reason ?? '—' }}
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="openRestoreDialog(item)"
                                >
                                    Restore
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent>
                <DialogHeader class="space-y-3">
                    <DialogTitle
                        >Restore this
                        {{
                            selectedItem
                                ? typeLabel(selectedItem.type).toLowerCase()
                                : 'record'
                        }}?</DialogTitle
                    >
                    <DialogDescription class="wrap-break-word">
                        <strong>{{
                            selectedItem ? itemLabel(selectedItem) : ''
                        }}</strong>
                        will leave the trash and return to its original list.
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

        <AdminPagination :links="items.links" label="Trash pages" />
    </div>
</template>
