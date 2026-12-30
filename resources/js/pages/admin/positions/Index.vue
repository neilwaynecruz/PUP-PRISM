<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminCodeBadge from '@/components/admin/AdminCodeBadge.vue';
import AdminCountBadge from '@/components/admin/AdminCountBadge.vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import AdminStatusBadge from '@/components/admin/AdminStatusBadge.vue';
import AdminTableShell from '@/components/admin/AdminTableShell.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, edit, index } from '@/routes/admin/positions';

type Dept = { id: number; name: string; is_active: boolean };
type Row = {
    id: number;
    title: string;
    code: string;
    is_active: boolean;
    department: string | null;
    users_count: number;
    assets_count: number;
};
type PaginationLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    filters: { search: string; department_id: number; active: boolean | null };
    positions: { data: Row[]; links: PaginationLink[] };
    departments: Dept[];
    can: { create: boolean };
}>();

defineOptions({
    name: 'AdminPositionsIndex',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: index() },
            { title: 'Positions', href: index() },
        ],
    },
});

const search = ref(props.filters.search ?? '');
const departmentId = ref(
    props.filters.department_id > 0 ? String(props.filters.department_id) : '',
);
const active = ref(
    props.filters.active === null ? '' : props.filters.active ? '1' : '0',
);
let timer: number | undefined;
const hasFilters = computed(() =>
    Boolean(search.value || departmentId.value || active.value),
);

watch([search, departmentId, active], () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => {
        router.get(
            index().url,
            {
                search: search.value || undefined,
                department_id: departmentId.value || undefined,
                active: active.value === '' ? undefined : active.value === '1',
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }, 250);
});
onBeforeUnmount(() => window.clearTimeout(timer));
</script>

<template>
    <Head title="Positions" />
    <div class="prism-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Positions"
                description="Manage the positions in each department that users and assets are assigned to."
            />
            <Button v-if="can.create" as-child
                ><Link :href="create()"
                    ><Plus aria-hidden="true" class="size-4" />Add
                    position</Link
                ></Button
            >
        </div>
        <div
            class="prism-panel grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4"
        >
            <label
                class="grid min-w-0 gap-1.5 text-sm font-medium text-foreground sm:col-span-2"
            >
                Search positions
                <Input
                    v-model="search"
                    name="position_search"
                    autocomplete="off"
                    placeholder="Search by title, code, or department"
                />
            </label>
            <label
                class="grid min-w-0 gap-1.5 text-sm font-medium text-foreground"
            >
                Department
                <select
                    v-model="departmentId"
                    name="position_department"
                    autocomplete="off"
                    class="prism-field"
                >
                    <option value="">All departments</option>
                    <option
                        v-for="dept in departments"
                        :key="dept.id"
                        :value="String(dept.id)"
                    >
                        {{ dept.name }}
                    </option>
                </select>
            </label>
            <label
                class="grid min-w-0 gap-1.5 text-sm font-medium text-foreground"
            >
                Status
                <select
                    v-model="active"
                    name="position_status"
                    autocomplete="off"
                    class="prism-field"
                >
                    <option value="">All statuses</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </label>
        </div>
        <div
            v-if="positions.data.length"
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:hidden"
        >
            <article
                v-for="row in positions.data"
                :key="`mobile-${row.id}`"
                class="prism-panel flex flex-col p-4"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-semibold wrap-break-word">
                            {{ row.title }}
                        </h2>
                        <p
                            class="mt-1 text-sm wrap-break-word text-muted-foreground"
                        >
                            {{ row.department ?? 'No department' }}
                        </p>
                    </div>
                    <AdminStatusBadge :active="row.is_active" />
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div class="col-span-2 min-w-0">
                        <dt class="text-xs text-muted-foreground">Code</dt>
                        <dd class="mt-1">
                            <AdminCodeBadge :value="row.code" />
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">Users</dt>
                        <dd class="mt-1">
                            <AdminCountBadge :value="row.users_count" />
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">Assets</dt>
                        <dd class="mt-1">
                            <AdminCountBadge :value="row.assets_count" />
                        </dd>
                    </div>
                </dl>
                <div class="mt-auto pt-4">
                    <Button variant="outline" class="w-full" as-child
                        ><Link :href="edit(row.id)">Edit</Link></Button
                    >
                </div>
            </article>
        </div>
        <div
            v-else
            class="rounded-xl border border-dashed border-border px-4 py-10 text-center md:hidden"
        >
            <p class="prism-section-title">
                {{ hasFilters ? 'No matching positions' : 'No positions yet' }}
            </p>
            <p class="mt-1 text-sm text-muted-foreground">
                {{
                    hasFilters
                        ? 'Try a different search or clear your filters.'
                        : can.create
                          ? 'Add your first position so you can assign users and assets to it.'
                          : 'Positions will appear here once they are added.'
                }}
            </p>
        </div>
        <AdminTableShell class="hidden md:block" min-width="960px">
            <colgroup>
                <col class="w-[24%]" />
                <col class="w-[15%]" />
                <col class="w-[21%]" />
                <col class="w-[9%]" />
                <col class="w-[9%]" />
                <col class="w-[13%]" />
                <col class="w-[9%]" />
            </colgroup>
            <thead class="border-b border-border text-left">
                <tr class="[&>th]:px-4 [&>th]:py-3 [&>th]:align-middle">
                    <th>Title</th>
                    <th>Code</th>
                    <th>Department</th>
                    <th class="text-right">Users</th>
                    <th class="text-right">Assets</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                <tr
                    v-for="row in positions.data"
                    :key="row.id"
                    class="[&>td]:px-4 [&>td]:py-3 [&>td]:align-middle"
                >
                    <td class="font-medium wrap-break-word text-foreground">
                        {{ row.title }}
                    </td>
                    <td><AdminCodeBadge :value="row.code" /></td>
                    <td class="wrap-break-word text-muted-foreground">
                        {{ row.department ?? '—' }}
                    </td>
                    <td class="text-right">
                        <AdminCountBadge :value="row.users_count" />
                    </td>
                    <td class="text-right">
                        <AdminCountBadge :value="row.assets_count" />
                    </td>
                    <td><AdminStatusBadge :active="row.is_active" /></td>
                    <td class="text-right">
                        <Button
                            variant="ghost"
                            size="sm"
                            class="text-primary hover:bg-primary/10 hover:text-primary"
                            as-child
                            ><Link :href="edit(row.id)">Edit</Link></Button
                        >
                    </td>
                </tr>
                <tr v-if="positions.data.length === 0">
                    <td colspan="7" class="px-4 py-10 text-center">
                        <p class="prism-section-title">
                            {{
                                hasFilters
                                    ? 'No matching positions'
                                    : 'No positions yet'
                            }}
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{
                                hasFilters
                                    ? 'Try a different search or clear your filters.'
                                    : can.create
                                      ? 'Add your first position so you can assign users and assets to it.'
                                      : 'Positions will appear here once they are added.'
                            }}
                        </p>
                    </td>
                </tr>
            </tbody>
        </AdminTableShell>
        <AdminPagination :links="positions.links" />
    </div>
</template>
