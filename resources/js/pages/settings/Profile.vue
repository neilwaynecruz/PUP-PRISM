<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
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

type Props = {
    mustVerifyEmail: boolean;
    status?: string;
};

defineProps<Props>();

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
</script>

<template>
    <Head title="Profile settings" />

    <div
        class="flex max-w-2xl min-w-0 flex-col gap-6"
        data-testid="profile-settings-page"
    >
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
                <Label for="name">Name</Label>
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
                <Label for="email">Email address</Label>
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

    <DeleteUser />
</template>
