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
import { create, edit, index } from '@/routes/admin/departments';

type Row = {
    id: number;
    name: string;
    code: string | null;
    is_active: boolean;
    positions_count: number;
};
type PaginationLink = { url: string | null; label: string; active: boolean };

const props = defineProps<{
    filters: { search: string; active: boolean | null };
    departments: { data: Row[]; links: PaginationLink[] };
    can: { create: boolean };
}>();

defineOptions({
    name: 'AdminDepartmentsIndex',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: index() },
            { title: 'Departments', href: index() },
        ],
    },
});

const search = ref(props.filters.search ?? '');
const active = ref(
    props.filters.active === null ? '' : props.filters.active ? '1' : '0',
);
let timer: number | undefined;
const hasFilters = computed(() => Boolean(search.value || active.value));

watch([search, active], () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => {
        router.get(
            index().url,
            {
                search: search.value || undefined,
                active: active.value === '' ? undefined : active.value === '1',
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }, 250);
});
onBeforeUnmount(() => window.clearTimeout(timer));
</script>

<template>
    <Head title="Departments" />
    <div class="prism-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Departments"
                description="Manage the departments and offices that positions belong to."
            />
            <Button v-if="can.create" as-child
                ><Link :href="create()"
                    ><Plus aria-hidden="true" class="size-4" />Add
                    department</Link
                ></Button
            >
        </div>
        <div class="prism-panel grid grid-cols-1 gap-4 p-4 sm:grid-cols-3">
            <label
                class="grid min-w-0 gap-1.5 text-sm font-medium text-foreground sm:col-span-2"
            >
                Search departments
                <Input
                    v-model="search"
                    name="department_search"
                    autocomplete="off"
                    placeholder="Search by name or code"
                />
            </label>

            <label
                class="grid min-w-0 gap-1.5 text-sm font-medium text-foreground"
            >
                Status
                <select
                    v-model="active"
                    name="department_status"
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
            v-if="departments.data.length"
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:hidden"
        >
            <article
                v-for="row in departments.data"
                :key="`mobile-${row.id}`"
                class="prism-panel flex flex-col p-4"
            >
                <div class="flex items-start justify-between gap-3">
                    <h2 class="min-w-0 font-semibold wrap-break-word">
                        {{ row.name }}
                    </h2>
                    <AdminStatusBadge :active="row.is_active" />
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">Code</dt>
                        <dd class="mt-1">
                            <AdminCodeBadge :value="row.code" />
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">Positions</dt>
                        <dd class="mt-1">
                            <AdminCountBadge :value="row.positions_count" />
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
                {{
                    hasFilters
                        ? 'No matching departments'
                        : 'No departments yet'
                }}
            </p>
            <p class="mt-1 text-sm text-muted-foreground">
                {{
                    hasFilters
                        ? 'Try a different search or clear your filters.'
                        : can.create
                          ? 'Add your first department to start assigning positions.'
                          : 'Departments will appear here once they are added.'
                }}
            </p>
        </div>
        <AdminTableShell class="hidden md:block" min-width="760px">
            <colgroup>
                <col class="w-[38%]" />
                <col class="w-[18%]" />
                <col class="w-[14%]" />
                <col class="w-[17%]" />
                <col class="w-[13%]" />
            </colgroup>
            <thead class="border-b border-border text-left">
                <tr class="[&>th]:px-4 [&>th]:py-3 [&>th]:align-middle">
                    <th>Name</th>
                    <th>Code</th>
                    <th class="text-right">Positions</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                <tr
                    v-for="row in departments.data"
                    :key="row.id"
                    class="[&>td]:px-4 [&>td]:py-3 [&>td]:align-middle"
                >
                    <td class="font-medium wrap-break-word text-foreground">
                        {{ row.name }}
                    </td>
                    <td><AdminCodeBadge :value="row.code" /></td>
                    <td class="text-right">
                        <AdminCountBadge :value="row.positions_count" />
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
                <tr v-if="departments.data.length === 0">
                    <td colspan="5" class="px-4 py-10 text-center">
                        <p class="prism-section-title">
                            {{
                                hasFilters
                                    ? 'No matching departments'
                                    : 'No departments yet'
                            }}
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{
                                hasFilters
                                    ? 'Try a different search or clear your filters.'
                                    : can.create
                                      ? 'Add your first department to start assigning positions.'
                                      : 'Departments will appear here once they are added.'
                            }}
                        </p>
                    </td>
                </tr>
            </tbody>
        </AdminTableShell>
        <AdminPagination :links="departments.links" />
    </div>
</template>
