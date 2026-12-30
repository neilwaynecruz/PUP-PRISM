<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Forgot your password?',
        description:
            'Enter the personal or university email address linked to your account, and we will send you a link to reset your password.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Forgot password" />

    <div
        v-if="status"
        role="status"
        aria-live="polite"
        class="mb-6 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm leading-relaxed font-medium text-emerald-800 dark:text-emerald-300"
    >
        If an account uses this email address, we will send a reset link
        shortly. Please check your inbox and spam folder. If the link expires,
        you can request a new one.
    </div>

    <div class="space-y-6">
        <Form v-bind="email.form()" v-slot="{ errors, processing }">
            <div class="grid gap-2">
                <Label
                    for="email"
                    required
                    class="text-sm font-medium text-foreground"
                >
                    Email address
                </Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                    inputmode="email"
                    placeholder="you@example.com"
                    class="h-12 rounded-lg border-input bg-input-background px-3.5 text-base text-foreground caret-primary shadow-none transition-[border-color,box-shadow,background-color] placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-ring/25 sm:text-sm"
                    :aria-invalid="Boolean(errors.email)"
                    :aria-describedby="errors.email ? 'email-error' : undefined"
                />
                <InputError id="email-error" :message="errors.email" />
            </div>

            <div class="mt-6 flex items-center justify-start">
                <Button
                    class="h-12 w-full rounded-lg text-sm font-semibold"
                    :disabled="processing"
                    data-test="email-password-reset-link-button"
                >
                    <Spinner v-if="processing" />
                    {{ processing ? 'Sending reset link…' : 'Send reset link' }}
                </Button>
            </div>
        </Form>

        <p class="text-center text-sm text-muted-foreground">
            <TextLink
                :href="login()"
                class="font-medium text-primary decoration-primary/35 hover:decoration-primary"
                >Back to sign in</TextLink
            >
        </p>
    </div>
</template>
