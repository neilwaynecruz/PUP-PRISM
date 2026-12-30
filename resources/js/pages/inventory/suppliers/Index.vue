<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { shouldApplyDebouncedVisit } from '@/lib/inertiaNavigation';
import {
    create as suppliersCreate,
    index as suppliersIndex,
    show as suppliersShow,
} from '@/routes/inventory/suppliers';

type SupplierRow = {
    id: number;
    name: string;
    contact_person: string | null;
    email: string | null;
    phone: string | null;
    lead_time_days: number | null;
    is_active: boolean;
    products_count: number | null;
    purchase_orders_count: number | null;
};

type PaginationLink = { url: string | null; label: string; active: boolean };

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
};

const props = defineProps<{
    filters: {
        search: string;
        active: boolean | null;
    };
    suppliers: Paginated<SupplierRow>;
    can: {
        create: boolean;
    };
}>();

defineOptions({
    name: 'InventorySupplierIndexPage',
    inheritAttrs: false,
    layout: {
        breadcrumbs: [{ title: 'Suppliers', href: suppliersIndex() }],
    },
});

const search = ref(props.filters.search ?? '');
const active = ref(
    props.filters.active === null ? '' : props.filters.active ? '1' : '0',
);

const isFiltered = computed(
    () => (props.filters.search ?? '') !== '' || props.filters.active !== null,
);

const emptyTitle = computed(() =>
    isFiltered.value ? 'No matching suppliers' : 'No suppliers yet',
);

const emptyDescription = computed(() => {
    if (isFiltered.value) {
        return 'Try a different search or clear your filters.';
    }

    return props.can.create
        ? 'Add your first supplier to start creating purchase orders.'
        : 'Suppliers will appear here once they are added.';
});

let refreshTimer: number | undefined;
let isComponentActive = true;

watch([search, active], () => {
    window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => {
        if (
            !isComponentActive ||
            !shouldApplyDebouncedVisit('/inventory/suppliers')
        ) {
            return;
        }

        router.get(
            suppliersIndex().url,
            {
                search: search.value || undefined,
                active: active.value === '' ? undefined : active.value === '1',
            },
            {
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
</script>

<template>
    <Head title="Suppliers" />

    <div class="prism-page" data-testid="suppliers-index-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Suppliers"
                description="Find suppliers and manage their contact details, delivery times, and status."
            />

            <Button v-if="can.create" as-child>
                <Link :href="suppliersCreate()">Add supplier</Link>
            </Button>
        </div>

        <fieldset class="prism-panel prism-toolbar p-4 sm:items-end sm:p-6">
            <legend class="sr-only">Filter suppliers</legend>
            <label
                class="grid min-w-0 grid-cols-1 gap-1.5 text-sm font-medium text-foreground sm:flex-1"
            >
                Search suppliers
                <Input
                    v-model="search"
                    name="supplier_search"
                    autocomplete="off"
                    placeholder="Search by name, contact, email, or phone"
                    class="font-normal"
                />
            </label>

            <label
                class="grid min-w-0 grid-cols-1 gap-1.5 text-sm font-medium text-foreground sm:w-48"
            >
                Status
                <select
                    v-model="active"
                    name="supplier_status"
                    class="prism-field font-normal sm:h-9 sm:py-1"
                >
                    <option value="">All statuses</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </label>
        </fieldset>

        <!-- Mobile Record Cards -->
        <div
            v-if="suppliers.data.length"
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:hidden"
            data-testid="suppliers-mobile-list"
        >
            <article
                v-for="supplier in suppliers.data"
                :key="`mobile-${supplier.id}`"
                class="prism-panel flex flex-col p-4"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            class="font-semibold wrap-break-word text-foreground"
                        >
                            {{ supplier.name }}
                        </h2>
                        <p
                            class="mt-0.5 truncate text-xs text-muted-foreground"
                            :title="supplier.email ?? undefined"
                        >
                            {{ supplier.email ?? 'No email' }}
                        </p>
                    </div>
                    <span
                        class="prism-pill"
                        :class="
                            supplier.is_active
                                ? 'border-status-success/25 bg-status-success/10 text-status-success'
                                : 'border-border bg-muted text-muted-foreground'
                        "
                    >
                        {{ supplier.is_active ? 'Active' : 'Inactive' }}
                    </span>
                </div>

                <dl class="mt-4 mb-4 grid grid-cols-2 gap-3 text-sm">
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">
                            Contact person
                        </dt>
                        <dd
                            class="mt-0.5 font-medium wrap-break-word text-foreground"
                        >
                            {{ supplier.contact_person ?? '—' }}
                        </dd>
                        <dd
                            class="text-xs wrap-break-word text-muted-foreground tabular-nums"
                        >
                            {{ supplier.phone ?? '—' }}
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">
                            Delivery time
                        </dt>
                        <dd
                            class="mt-0.5 font-medium text-foreground tabular-nums"
                        >
                            {{
                                supplier.lead_time_days !== null
                                    ? `${supplier.lead_time_days} ${supplier.lead_time_days === 1 ? 'day' : 'days'}`
                                    : '—'
                            }}
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">Products</dt>
                        <dd
                            class="mt-0.5 font-mono text-foreground tabular-nums"
                        >
                            {{ supplier.products_count ?? 0 }}
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">
                            Purchase orders
                        </dt>
                        <dd
                            class="mt-0.5 font-mono text-foreground tabular-nums"
                        >
                            {{ supplier.purchase_orders_count ?? 0 }}
                        </dd>
                    </div>
                </dl>

                <Button variant="outline" class="mt-auto w-full" as-child>
                    <Link :href="suppliersShow(supplier.id)">View details</Link>
                </Button>
            </article>
        </div>
        <div
            v-else
            class="rounded-xl border border-dashed border-border px-4 py-10 text-center text-sm md:hidden"
        >
            <p class="font-semibold text-foreground">{{ emptyTitle }}</p>
            <p class="mt-1 text-muted-foreground">{{ emptyDescription }}</p>
        </div>

        <div class="prism-panel prism-table-scroll hidden md:block">
            <table
                class="w-full text-sm"
                :class="suppliers.data.length ? 'min-w-[860px]' : ''"
            >
                <thead class="border-b border-border text-left">
                    <tr class="[&>th]:px-4 [&>th]:py-3">
                        <th>Supplier</th>
                        <th>Contact person</th>
                        <th class="text-right">Delivery time</th>
                        <th class="text-right">Products</th>
                        <th class="text-right">Purchase orders</th>
                        <th class="text-right">Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-if="suppliers.data.length === 0">
                        <td colspan="7" class="px-4 py-10 text-center text-sm">
                            <p class="font-semibold text-foreground">
                                {{ emptyTitle }}
                            </p>
                            <p class="mt-1 text-muted-foreground">
                                {{ emptyDescription }}
                            </p>
                        </td>
                    </tr>

                    <tr
                        v-for="supplier in suppliers.data"
                        :key="supplier.id"
                        class="transition-colors hover:bg-muted/30 [&>td]:px-4 [&>td]:py-3"
                    >
                        <td class="max-w-72 wrap-break-word">
                            <div class="font-medium">{{ supplier.name }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{ supplier.email ?? 'No email' }}
                            </div>
                        </td>
                        <td class="max-w-56 wrap-break-word">
                            <div>{{ supplier.contact_person ?? '—' }}</div>
                            <div
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ supplier.phone ?? '—' }}
                            </div>
                        </td>
                        <td
                            class="text-right whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{
                                supplier.lead_time_days !== null
                                    ? `${supplier.lead_time_days} ${supplier.lead_time_days === 1 ? 'day' : 'days'}`
                                    : '—'
                            }}
                        </td>
                        <td class="text-right font-mono tabular-nums">
                            {{ supplier.products_count ?? 0 }}
                        </td>
                        <td class="text-right font-mono tabular-nums">
                            {{ supplier.purchase_orders_count ?? 0 }}
                        </td>
                        <td class="text-right">
                            <span
                                class="prism-pill"
                                :class="
                                    supplier.is_active
                                        ? 'border-status-success/25 bg-status-success/10 text-status-success'
                                        : 'border-border bg-muted text-muted-foreground'
                                "
                            >
                                {{ supplier.is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="text-right">
                            <Button variant="ghost" size="sm" as-child>
                                <Link :href="suppliersShow(supplier.id)"
                                    >View details</Link
                                >
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <AdminPagination :links="suppliers.links" label="Supplier pages" />
    </div>
</template>
