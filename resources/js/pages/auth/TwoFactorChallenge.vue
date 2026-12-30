<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Use a recovery code',
            description:
                'Enter one of the recovery codes you saved when you set up two-factor authentication.',
            buttonText: 'Use a code from your authenticator app',
        };
    }

    return {
        title: 'Enter your verification code',
        description:
            'Open your authenticator app and enter the 6-digit code shown for PRISM.',
        buttonText: 'Use a recovery code instead',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <Head title="Two-factor authentication" />

    <div class="space-y-6">
        <template v-if="!showRecoveryInput">
            <Form
                v-bind="store.form()"
                replace
                class="space-y-4"
                reset-on-error
                @error="code = ''"
                #default="{ errors, processing, clearErrors }"
            >
                <input type="hidden" name="code" :value="code" />
                <div
                    class="flex flex-col items-center justify-center space-y-3 text-center"
                >
                    <div class="flex w-full items-center justify-center">
                        <InputOTP
                            id="otp"
                            v-model="code"
                            :maxlength="6"
                            :disabled="processing"
                            aria-label="6-digit verification code"
                            autocomplete="one-time-code"
                            inputmode="numeric"
                            autofocus
                            :aria-invalid="Boolean(errors.code)"
                            :aria-describedby="
                                errors.code
                                    ? 'authentication-code-error'
                                    : undefined
                            "
                        >
                            <InputOTPGroup>
                                <InputOTPSlot
                                    v-for="index in 6"
                                    :key="index"
                                    :index="index - 1"
                                    class="h-12 w-10 text-base tabular-nums sm:w-12"
                                />
                            </InputOTPGroup>
                        </InputOTP>
                    </div>
                    <InputError
                        id="authentication-code-error"
                        :message="errors.code"
                    />
                </div>
                <Button
                    type="submit"
                    class="h-12 w-full rounded-lg text-sm font-semibold"
                    :disabled="processing"
                    >{{
                        processing ? 'Verifying…' : 'Verify and continue'
                    }}</Button
                >
                <div class="text-center text-sm text-muted-foreground">
                    <button
                        type="button"
                        class="min-h-11 cursor-pointer font-medium text-primary underline decoration-primary/35 underline-offset-4 transition-colors hover:decoration-primary sm:min-h-9"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>

        <template v-else>
            <Form
                v-bind="store.form()"
                replace
                class="space-y-4"
                reset-on-error
                #default="{ errors, processing, clearErrors }"
            >
                <Input
                    id="recovery-code"
                    name="recovery_code"
                    type="text"
                    class="h-12 w-full"
                    placeholder="Enter a recovery code"
                    autocomplete="off"
                    aria-label="Recovery code"
                    :autofocus="showRecoveryInput"
                    :aria-invalid="Boolean(errors.recovery_code)"
                    :aria-describedby="
                        errors.recovery_code ? 'recovery-code-error' : undefined
                    "
                    required
                />
                <InputError
                    id="recovery-code-error"
                    :message="errors.recovery_code"
                />
                <Button
                    type="submit"
                    class="h-12 w-full rounded-lg text-sm font-semibold"
                    :disabled="processing"
                    >{{
                        processing ? 'Verifying…' : 'Verify and continue'
                    }}</Button
                >

                <div class="text-center text-sm text-muted-foreground">
                    <button
                        type="button"
                        class="min-h-11 cursor-pointer font-medium text-primary underline decoration-primary/35 underline-offset-4 transition-colors hover:decoration-primary sm:min-h-9"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>
    </div>
</template>
