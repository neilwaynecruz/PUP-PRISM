<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { BadgeCheck, Building2, ShieldCheck, UserCheck } from 'lucide-vue-next';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

type AccountSummary = {
    roles: string[];
    position_title: string | null;
    department_name: string | null;
    email_verified: boolean;
    member_since: string | null;
};

type DeletionGuard = {
    can_delete: boolean;
    reason: string | null;
};

type Props = {
    mustVerifyEmail: boolean;
    status?: string;
    accountSummary?: AccountSummary;
    deletionGuard?: DeletionGuard;
};

const props = defineProps<Props>();

defineOptions({
    name: 'ProfileSettingsPage',
    layout: {
        breadcrumbs: [
            { title: 'Settings', href: edit() },
            {
                title: 'Profile',
                href: edit(),
            },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);

const displayRoles = computed(() => {
    const roles = props.accountSummary?.roles ?? page.props.auth.roles ?? [];

    return roles.length > 0 ? roles : ['Standard Staff'];
});
</script>

<template>
    <Head title="Profile settings" />

    <div
        class="flex max-w-2xl min-w-0 flex-col gap-6"
        data-testid="profile-settings-page"
    >
        <div
            v-if="accountSummary"
            class="prism-panel prism-panel-body flex flex-col gap-4"
            data-testid="profile-account-summary"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-sm font-semibold">
                    <UserCheck class="size-4 text-primary" />
                    <span>Account overview</span>
                </div>
                <span
                    :class="[
                        'prism-pill',
                        accountSummary.email_verified
                            ? 'border-status-success/30 bg-status-success/10 text-status-success'
                            : 'border-status-warning/30 bg-status-warning/10 text-status-warning',
                    ]"
                >
                    <BadgeCheck
                        v-if="accountSummary.email_verified"
                        class="size-3.5"
                    />
                    {{
                        accountSummary.email_verified
                            ? 'Email verified'
                            : 'Email not verified'
                    }}
                </span>
            </div>

            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div class="space-y-1">
                    <dt
                        class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                    >
                        <ShieldCheck class="size-3.5" />
                        <span>Assigned role</span>
                    </dt>
                    <dd class="flex flex-wrap gap-1.5 pt-0.5">
                        <span
                            v-for="role in displayRoles"
                            :key="role"
                            class="prism-pill border-border bg-muted text-foreground"
                        >
                            {{ role }}
                        </span>
                    </dd>
                </div>

                <div class="space-y-1">
                    <dt
                        class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                    >
                        <Building2 class="size-3.5" />
                        <span>Office &amp; position</span>
                    </dt>
                    <dd class="font-medium text-foreground">
                        {{
                            accountSummary.position_title ||
                            'No position assigned'
                        }}
                    </dd>
                    <p
                        v-if="accountSummary.department_name"
                        class="text-xs text-muted-foreground"
                    >
                        {{ accountSummary.department_name }}
                    </p>
                </div>
            </dl>
        </div>

        <Heading
            variant="small"
            :level="2"
            title="Profile"
            description="Update your name and email address."
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="flex flex-col gap-5"
            v-slot="{ errors, processing }"
        >
            <div class="grid grid-cols-1 gap-2">
                <Label for="name" required>Name</Label>
                <Input
                    id="name"
                    class="block w-full"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    placeholder="Enter your full name"
                    :aria-invalid="Boolean(errors.name)"
                    :aria-describedby="errors.name ? 'name-error' : undefined"
                />
                <InputError id="name-error" :message="errors.name" />
            </div>

            <div class="grid grid-cols-1 gap-2">
                <Label for="email" required>Email address</Label>
                <Input
                    id="email"
                    type="email"
                    class="block w-full"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    placeholder="name@example.com"
                    :aria-invalid="Boolean(errors.email)"
                    :aria-describedby="errors.email ? 'email-error' : undefined"
                />
                <InputError id="email-error" :message="errors.email" />
            </div>

            <div v-if="mustVerifyEmail && !user.email_verified_at">
                <p class="text-sm text-muted-foreground">
                    Your email address is not verified yet.
                    <Link
                        :href="send()"
                        as="button"
                        class="inline-flex min-h-11 items-center text-left text-foreground underline decoration-muted-foreground underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! sm:min-h-0"
                    >
                        Resend verification email
                    </Link>
                </p>

                <div
                    v-if="status === 'verification-link-sent'"
                    role="status"
                    aria-live="polite"
                    class="mt-2 text-sm font-medium text-status-success"
                >
                    Verification email sent.
                </div>
            </div>

            <div class="prism-actions">
                <Button
                    :disabled="processing"
                    data-test="update-profile-button"
                >
                    {{ processing ? 'Saving…' : 'Save changes' }}
                </Button>
            </div>
        </Form>
    </div>

    <DeleteUser :deletion-guard="deletionGuard" />
</template>
