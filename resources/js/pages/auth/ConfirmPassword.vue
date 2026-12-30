<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

defineOptions({
    layout: {
        title: 'Confirm your password',
        description:
            'For your security, please enter your password again before continuing.',
    },
});
</script>

<template>
    <Head title="Confirm password" />

    <Form
        v-bind="store.form()"
        reset-on-success
        v-slot="{ errors, processing }"
    >
        <div class="space-y-6">
            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="h-12 w-full"
                    placeholder="Enter your password"
                    required
                    autocomplete="current-password"
                    autofocus
                    :aria-invalid="Boolean(errors.password)"
                    :aria-describedby="
                        errors.password ? 'confirm-password-error' : undefined
                    "
                />

                <InputError
                    id="confirm-password-error"
                    :message="errors.password"
                />
            </div>

            <div class="flex items-center">
                <Button
                    class="h-12 w-full rounded-lg text-sm font-semibold"
                    :disabled="processing"
                    data-test="confirm-password-button"
                >
                    <Spinner v-if="processing" />
                    Confirm password
                </Button>
            </div>
        </div>
    </Form>
</template>
