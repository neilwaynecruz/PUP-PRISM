<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { clearSessionClientState } from '@/lib/sessionGuard';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Verify your email address',
        description:
            'Open the link we sent to your email address to continue. If it has not arrived, you can request a new one.',
    },
});

defineProps<{
    status?: string;
}>();

function handleLogout(): void {
    clearSessionClientState();
}
</script>

<template>
    <Head title="Verify your email address" />

    <div
        v-if="status === 'verification-link-sent'"
        role="status"
        aria-live="polite"
        class="mb-6 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm leading-relaxed font-medium text-emerald-800 dark:text-emerald-300"
    >
        A new verification link is on its way. Please check your inbox and spam
        folder. It may take a few minutes to arrive.
    </div>

    <Form
        v-bind="send.form()"
        class="space-y-4 text-center"
        v-slot="{ processing }"
        data-testid="email-verification-page"
    >
        <Button
            :disabled="processing"
            class="h-12 w-full rounded-lg text-sm font-semibold"
        >
            <Spinner v-if="processing" />
            {{ processing ? 'Sending link…' : 'Resend verification link' }}
        </Button>

        <TextLink
            :href="logout()"
            method="post"
            as="button"
            class="mx-auto block min-h-11 cursor-pointer text-sm sm:min-h-9"
            data-testid="verify-email-logout-button"
            @click="handleLogout"
        >
            Sign out
        </TextLink>
    </Form>
</template>
