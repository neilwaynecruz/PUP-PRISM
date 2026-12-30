<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronDown, Plus, ShieldCheck } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AdminPagination from '@/components/admin/AdminPagination.vue';
import AdminStatusBadge from '@/components/admin/AdminStatusBadge.vue';
import AdminTableShell from '@/components/admin/AdminTableShell.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    create as usersCreate,
    edit as usersEdit,
    index as usersIndex,
} from '@/routes/admin/users';

type UserRow = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    position: string | null;
    is_active: boolean;
    invited_at: string | null;
};

type PaginationLink = { url: string | null; label: string; active: boolean };

type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    total: number;
};

type RoleDescription = { summary: string; abilities: string[] };

const props = defineProps<{
    filters: {
        search: string;
        role: string;
        active: boolean | null;
        department_id: number;
    };
    users: Paginated<UserRow>;
    roles: string[];
    roleDescriptions: Record<string, RoleDescription>;
    departments: { id: number; name: string }[];
    can: {
        create: boolean;
    };
}>();

defineOptions({
    name: 'AdminUserIndexPage',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: usersIndex() },
            { title: 'Users', href: usersIndex() },
        ],
    },
});

const search = ref(props.filters.search ?? '');
const role = ref(props.filters.role ?? '');
const active = ref(
    props.filters.active === null ? '' : props.filters.active ? '1' : '0',
);
const departmentId = ref(
    props.filters.department_id > 0 ? String(props.filters.department_id) : '',
);
const showRoleGuide = ref(false);

const hasFilters = computed(() =>
    Boolean(search.value || role.value || active.value || departmentId.value),
);

let refreshTimer: number | undefined;

watch([search, role, active, departmentId], () => {
    window.clearTimeout(refreshTimer);
    refreshTimer = window.setTimeout(() => {
        router.get(
            usersIndex().url,
            {
                search: search.value || undefined,
                role: role.value || undefined,
                active: active.value === '' ? undefined : active.value === '1',
                department_id: departmentId.value || undefined,
            },
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }, 250);
});

onBeforeUnmount(() => {
    window.clearTimeout(refreshTimer);
});

function clearFilters(): void {
    search.value = '';
    role.value = '';
    active.value = '';
    departmentId.value = '';
}

function formatProvisionedAt(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

const roleBadgeClass: Record<string, string> = {
    Admin: 'border-primary/25 bg-primary/10 text-primary',
    'Supply Head':
        'border-status-warning/30 bg-status-warning/10 text-status-warning',
    'Property Custodian':
        'border-status-info/25 bg-status-info/10 text-status-info',
};
</script>

<template>
    <Head title="Users" />

    <div class="prism-page">
        <div class="prism-page-header">
            <Heading
                variant="small"
                title="Users"
                description="Add user accounts, assign roles and positions, and manage who can sign in."
            />

            <div class="prism-actions">
                <Button
                    variant="outline"
                    :aria-expanded="showRoleGuide"
                    aria-controls="role-guide"
                    @click="showRoleGuide = !showRoleGuide"
                >
                    <ShieldCheck aria-hidden="true" class="size-4" />
                    What can each role do?
                    <ChevronDown
                        aria-hidden="true"
                        class="size-4 transition-transform"
                        :class="{ 'rotate-180': showRoleGuide }"
                    />
                </Button>
                <Button v-if="can.create" as-child>
                    <Link :href="usersCreate()">
                        <Plus aria-hidden="true" class="size-4" />Add user
                    </Link>
                </Button>
            </div>
        </div>

        <div
            v-if="showRoleGuide"
            id="role-guide"
            class="grid grid-cols-1 gap-4 lg:grid-cols-3"
        >
            <div
                v-for="(description, roleName) in roleDescriptions"
                :key="roleName"
                class="prism-panel prism-panel-body"
            >
                <span
                    class="prism-pill"
                    :class="roleBadgeClass[roleName] ?? 'border-border'"
                    >{{ roleName }}</span
                >
                <p class="mt-3 text-sm font-medium">
                    {{ description.summary }}
                </p>
                <ul
                    class="mt-2 list-disc space-y-1 pl-4 text-sm text-muted-foreground"
                >
                    <li v-for="ability in description.abilities" :key="ability">
                        {{ ability }}
                    </li>
                </ul>
            </div>
        </div>

        <div class="prism-panel prism-toolbar p-4">
            <Input
                v-model="search"
                type="search"
                aria-label="Search users"
                placeholder="Search by name, email, or role"
                class="sm:min-w-60 sm:flex-[2_1_16rem]"
            />
            <select
                v-model="role"
                aria-label="Role"
                class="prism-field sm:w-auto sm:min-w-40 sm:flex-1"
            >
                <option value="">All roles</option>
                <option
                    v-for="roleOption in roles"
                    :key="roleOption"
                    :value="roleOption"
                >
                    {{ roleOption }}
                </option>
            </select>
            <select
                v-model="departmentId"
                aria-label="Department"
                class="prism-field sm:w-auto sm:min-w-40 sm:flex-1"
            >
                <option value="">All departments</option>
                <option
                    v-for="department in departments"
                    :key="department.id"
                    :value="String(department.id)"
                >
                    {{ department.name }}
                </option>
            </select>
            <select
                v-model="active"
                aria-label="Status"
                class="prism-field sm:w-auto sm:min-w-36 sm:flex-1"
            >
                <option value="">All statuses</option>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>
            <Button v-if="hasFilters" variant="ghost" @click="clearFilters">
                Clear filters
            </Button>
        </div>

        <section
            class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:hidden"
            aria-label="Users"
            data-testid="users-mobile-list"
        >
            <div
                v-if="users.data.length === 0"
                class="rounded-xl border border-dashed border-border bg-card px-4 py-10 text-center sm:col-span-2"
            >
                <p class="prism-section-title">
                    {{ hasFilters ? 'No matching users' : 'No users yet' }}
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        hasFilters
                            ? 'Try a different search or clear your filters.'
                            : 'Add a user to give them access to PRISM.'
                    }}
                </p>
            </div>

            <article
                v-for="user in users.data"
                :key="user.id"
                class="prism-panel flex flex-col p-4"
                :class="{ 'bg-muted/40': !user.is_active }"
            >
                <div class="flex min-w-0 items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-semibold wrap-break-word">
                            {{ user.name }}
                        </h2>
                        <p
                            class="mt-0.5 text-sm break-all text-muted-foreground"
                        >
                            {{ user.email }}
                        </p>
                    </div>
                    <AdminStatusBadge :active="user.is_active" />
                </div>

                <dl
                    class="mt-4 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-3 text-sm"
                >
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">Role</dt>
                        <dd class="mt-1">
                            <span
                                v-if="user.role"
                                class="prism-pill"
                                :class="
                                    roleBadgeClass[user.role] ?? 'border-border'
                                "
                            >
                                {{ user.role }}
                            </span>
                            <span v-else class="text-muted-foreground">—</span>
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">
                            Date created
                        </dt>
                        <dd class="mt-1 font-medium tabular-nums">
                            {{ formatProvisionedAt(user.invited_at) }}
                        </dd>
                    </div>
                    <div class="col-span-2 min-w-0">
                        <dt class="text-xs text-muted-foreground">Position</dt>
                        <dd class="mt-1 font-medium wrap-break-word">
                            {{ user.position ?? 'No position' }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-auto pt-4">
                    <Button variant="outline" class="w-full" as-child>
                        <Link
                            :href="usersEdit(user.id)"
                            :aria-label="`Edit ${user.name}`"
                        >
                            Edit
                        </Link>
                    </Button>
                </div>
            </article>
        </section>

        <div class="hidden min-w-0 md:block">
            <AdminTableShell min-width="960px">
                <colgroup>
                    <col class="w-[26%]" />
                    <col class="w-[19%]" />
                    <col class="w-[20%]" />
                    <col class="w-[13%]" />
                    <col class="w-[13%]" />
                    <col class="w-[9%]" />
                </colgroup>
                <thead class="border-b border-border text-left">
                    <tr class="[&>th]:px-4 [&>th]:py-3">
                        <th>User</th>
                        <th>Role</th>
                        <th>Position</th>
                        <th>Date created</th>
                        <th>Status</th>
                        <th class="text-right">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-if="users.data.length === 0">
                        <td colspan="6" class="px-4 py-10 text-center">
                            <p class="prism-section-title">
                                {{
                                    hasFilters
                                        ? 'No matching users'
                                        : 'No users yet'
                                }}
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{
                                    hasFilters
                                        ? 'Try a different search or clear your filters.'
                                        : 'Add a user to give them access to PRISM.'
                                }}
                            </p>
                        </td>
                    </tr>

                    <tr
                        v-for="user in users.data"
                        :key="user.id"
                        class="[&>td]:px-4 [&>td]:py-3 [&>td]:align-middle"
                        :class="{ 'bg-muted/40': !user.is_active }"
                    >
                        <td>
                            <div
                                class="truncate font-medium"
                                :title="user.name"
                            >
                                {{ user.name }}
                            </div>
                            <div
                                class="truncate text-xs text-muted-foreground"
                                :title="user.email"
                            >
                                {{ user.email }}
                            </div>
                        </td>
                        <td>
                            <span
                                v-if="user.role"
                                class="prism-pill"
                                :class="
                                    roleBadgeClass[user.role] ?? 'border-border'
                                "
                                >{{ user.role }}</span
                            >
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td
                            class="truncate text-muted-foreground"
                            :title="user.position ?? undefined"
                        >
                            {{ user.position ?? 'No position' }}
                        </td>
                        <td
                            class="text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{ formatProvisionedAt(user.invited_at) }}
                        </td>
                        <td>
                            <AdminStatusBadge :active="user.is_active" />
                        </td>
                        <td class="text-right">
                            <Button
                                variant="ghost"
                                size="sm"
                                class="text-primary hover:bg-primary/10 hover:text-primary"
                                as-child
                            >
                                <Link
                                    :href="usersEdit(user.id)"
                                    :aria-label="`Edit ${user.name}`"
                                    >Edit</Link
                                >
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </AdminTableShell>
        </div>

        <AdminPagination :links="users.links" />
    </div>
</template>
