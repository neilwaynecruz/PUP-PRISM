<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import UserManagementController from '@/actions/App/Http/Controllers/Admin/UserManagementController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    create as usersCreate,
    index as usersIndex,
} from '@/routes/admin/users';

type PositionOption = {
    id: number;
    title: string;
    code: string;
    department: string | null;
    is_active: boolean;
    label: string;
};

type RoleDescription = { summary: string; abilities: string[] };

const props = defineProps<{
    roles: string[];
    roleDescriptions: Record<string, RoleDescription>;
    positions: PositionOption[];
}>();

defineOptions({
    name: 'AdminUserCreatePage',
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: usersIndex() },
            { title: 'Users', href: usersIndex() },
            { title: 'Add', href: usersCreate() },
        ],
    },
});

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    role: '',
    position_id: '',
});

const groupedPositions = computed(() => {
    const groups = new Map<string, PositionOption[]>();

    for (const position of props.positions) {
        const department = position.department ?? 'No department';
        groups.set(department, [...(groups.get(department) ?? []), position]);
    }

    return [...groups.entries()]
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([department, positions]) => ({ department, positions }));
});

function submit(): void {
    form.post(UserManagementController.store().url);
}
</script>

<template>
    <Head title="Add user" />

    <div class="prism-page">
        <Heading
            variant="small"
            title="Add user"
            description="Add an account for a faculty or staff member. Their role controls what they can do, and their position links them to the assets they are responsible for."
        />

        <form
            class="prism-panel prism-panel-body grid w-full max-w-4xl grid-cols-1 gap-6"
            @submit.prevent="submit"
        >
            <div
                class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2 sm:gap-x-6 sm:gap-y-5"
            >
                <div class="grid min-w-0 gap-2">
                    <Label for="name">Full name</Label>
                    <Input id="name" v-model="form.name" required />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="grid min-w-0 gap-2">
                    <Label for="email">Email address</Label>
                    <Input
                        id="email"
                        v-model="form.email"
                        type="email"
                        required
                    />
                    <InputError :message="form.errors.email" />
                </div>

                <div class="grid min-w-0 gap-2">
                    <Label for="role">Role</Label>
                    <select
                        id="role"
                        v-model="form.role"
                        class="prism-field"
                        required
                    >
                        <option value="">Select a role</option>
                        <option v-for="role in roles" :key="role" :value="role">
                            {{ role }}
                        </option>
                    </select>
                    <InputError :message="form.errors.role" />
                    <div
                        v-if="form.role && roleDescriptions[form.role]"
                        class="rounded-lg border border-border bg-muted/40 p-3 text-xs leading-relaxed"
                        data-testid="role-description"
                    >
                        <p class="font-medium text-foreground">
                            {{ roleDescriptions[form.role].summary }}
                        </p>
                        <ul
                            class="mt-1 list-disc space-y-0.5 pl-4 text-muted-foreground"
                        >
                            <li
                                v-for="ability in roleDescriptions[form.role]
                                    .abilities"
                                :key="ability"
                            >
                                {{ ability }}
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="grid min-w-0 gap-2">
                    <Label for="position_id">Position (optional)</Label>
                    <select
                        id="position_id"
                        v-model="form.position_id"
                        class="prism-field"
                    >
                        <option value="">No position</option>
                        <optgroup
                            v-for="group in groupedPositions"
                            :key="group.department"
                            :label="group.department"
                        >
                            <option
                                v-for="position in group.positions"
                                :key="position.id"
                                :value="String(position.id)"
                            >
                                {{ position.title }} ({{ position.code }}){{
                                    position.is_active ? '' : ' — inactive'
                                }}
                            </option>
                        </optgroup>
                    </select>
                    <p class="text-xs text-muted-foreground">
                        This user needs a position before they can receive
                        handovers.
                    </p>
                    <InputError :message="form.errors.position_id" />
                </div>

                <div class="grid min-w-0 gap-2">
                    <Label for="password">Temporary password</Label>
                    <PasswordInput
                        id="password"
                        v-model="form.password"
                        name="password"
                        autocomplete="new-password"
                        required
                    />
                    <InputError :message="form.errors.password" />
                </div>

                <div class="grid min-w-0 gap-2">
                    <Label for="password_confirmation">Confirm password</Label>
                    <PasswordInput
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        name="password_confirmation"
                        autocomplete="new-password"
                        required
                    />
                    <InputError :message="form.errors.password_confirmation" />
                </div>
            </div>

            <div class="prism-actions sm:justify-end">
                <Button variant="ghost" as-child>
                    <Link :href="usersIndex()">Cancel</Link>
                </Button>
                <Button :disabled="form.processing">{{
                    form.processing ? 'Saving…' : 'Add user'
                }}</Button>
            </div>
        </form>
    </div>
</template>
