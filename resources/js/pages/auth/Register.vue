<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';

defineOptions({
    name: 'UserRegistrationPage',
    layout: {
        title: 'Create an account',
        description:
            'Fill in your details to get started. You can use a personal or university email address.',
    },
});
</script>

<template>
    <Head title="Create an account" />

    <Form
        action="/register"
        method="post"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
        data-testid="register-page"
    >
        <div class="grid gap-5">
            <div class="grid gap-2">
                <Label for="name">Full name</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autofocus
                    :tabindex="1"
                    autocomplete="name"
                    name="name"
                    data-testid="register-name-input"
                    class="h-12 w-full"
                    placeholder="Enter your full name"
                    :aria-invalid="Boolean(errors.name)"
                    :aria-describedby="
                        errors.name ? 'register-name-error' : undefined
                    "
                />
                <InputError id="register-name-error" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email address</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    :tabindex="2"
                    autocomplete="email"
                    name="email"
                    data-testid="register-email-input"
                    class="h-12 w-full"
                    placeholder="you@example.com"
                    :aria-invalid="Boolean(errors.email)"
                    :aria-describedby="
                        errors.email ? 'register-email-error' : undefined
                    "
                />
                <InputError id="register-email-error" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    required
                    :tabindex="3"
                    autocomplete="new-password"
                    name="password"
                    data-testid="register-password-input"
                    class="h-12 w-full"
                    placeholder="Create a password"
                    :aria-invalid="Boolean(errors.password)"
                    :aria-describedby="
                        errors.password ? 'register-password-error' : undefined
                    "
                />
                <InputError
                    id="register-password-error"
                    :message="errors.password"
                />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirm password</Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    :tabindex="4"
                    autocomplete="new-password"
                    name="password_confirmation"
                    data-testid="register-password-confirmation-input"
                    class="h-12 w-full"
                    placeholder="Enter your password again"
                    :aria-invalid="Boolean(errors.password_confirmation)"
                    :aria-describedby="
                        errors.password_confirmation
                            ? 'register-password-confirmation-error'
                            : undefined
                    "
                />
                <InputError
                    id="register-password-confirmation-error"
                    :message="errors.password_confirmation"
                />
            </div>

            <Button
                type="submit"
                class="mt-1 h-12 w-full rounded-lg text-sm font-semibold"
                tabindex="5"
                :disabled="processing"
                data-test="register-user-button"
                data-testid="register-user-button"
            >
                <Spinner v-if="processing" />
                {{ processing ? 'Creating account…' : 'Create account' }}
            </Button>
        </div>

        <div class="text-center text-sm text-muted-foreground">
            Already have an account?
            <TextLink
                :href="login()"
                class="underline underline-offset-4"
                :tabindex="6"
                >Sign in</TextLink
            >
        </div>
    </Form>
</template>
