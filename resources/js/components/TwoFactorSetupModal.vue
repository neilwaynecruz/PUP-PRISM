<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy, ScanLine } from 'lucide-vue-next';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { useAppearance } from '@/composables/useAppearance';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { confirm } from '@/routes/two-factor';
import type { TwoFactorConfigContent } from '@/types';

type Props = {
    requiresConfirmation: boolean;
    twoFactorConfirmed: boolean;
};

const { resolvedAppearance } = useAppearance();

const props = defineProps<Props>();
const isOpen = defineModel<boolean>('isOpen');

const { copy, copied } = useClipboard();
const {
    qrCodeSvg,
    manualSetupKey,
    clearSetupData,
    fetchSetupData,
    errors,
    hasSetupData,
} = useTwoFactorAuth();

const showVerificationStep = ref(false);
const code = ref<string>('');

const pinInputContainerRef = useTemplateRef('pinInputContainerRef');

const modalConfig = computed<TwoFactorConfigContent>(() => {
    if (props.twoFactorConfirmed) {
        return {
            title: 'Two-factor authentication enabled',
            description:
                'Your account now has extra protection. If needed, scan the QR code or enter the setup key in your authenticator app.',
            buttonText: 'Close',
        };
    }

    if (showVerificationStep.value) {
        return {
            title: 'Verify your code',
            description: 'Enter the 6-digit code from your authenticator app.',
            buttonText: 'Continue',
        };
    }

    return {
        title: 'Enable two-factor authentication',
        description:
            'Scan the QR code or enter the setup key in your authenticator app.',
        buttonText: 'Continue',
    };
});

const handleModalNextStep = () => {
    if (!props.twoFactorConfirmed && props.requiresConfirmation) {
        showVerificationStep.value = true;

        nextTick(() => {
            pinInputContainerRef.value?.querySelector('input')?.focus();
        });

        return;
    }

    clearSetupData();
    isOpen.value = false;
};

const resetModalState = () => {
    if (props.twoFactorConfirmed) {
        clearSetupData();
    }

    showVerificationStep.value = false;
    code.value = '';
};

watch(
    () => isOpen.value,
    async (isOpen) => {
        if (!isOpen) {
            resetModalState();

            return;
        }

        if (!props.twoFactorConfirmed && !hasSetupData.value) {
            await fetchSetupData();
        }
    },
);
</script>

<template>
    <Dialog :open="isOpen" @update:open="isOpen = $event">
        <DialogContent
            class="pr-(--prism-card-space) sm:max-w-md sm:pr-(--prism-card-space)"
        >
            <DialogHeader class="flex items-center justify-center px-8 sm:px-6">
                <div class="prism-icon-box mb-2">
                    <ScanLine class="size-5" aria-hidden="true" />
                </div>
                <DialogTitle class="text-center">{{
                    modalConfig.title
                }}</DialogTitle>
                <DialogDescription class="text-center">
                    {{ modalConfig.description }}
                </DialogDescription>
            </DialogHeader>

            <div
                class="relative flex min-w-0 flex-col items-center justify-center gap-5"
            >
                <template v-if="!showVerificationStep">
                    <div v-if="errors?.length" class="w-full">
                        <AlertError :errors="errors" />
                    </div>
                    <div
                        class="relative mx-auto flex w-full max-w-64 items-center overflow-hidden"
                    >
                        <div
                            class="relative mx-auto aspect-square w-full overflow-hidden rounded-lg border border-border"
                        >
                            <div
                                v-if="!qrCodeSvg"
                                class="absolute inset-0 z-10 flex aspect-square h-auto w-full animate-pulse items-center justify-center bg-background"
                            >
                                <Spinner class="size-6" />
                            </div>
                            <div
                                v-else
                                class="relative z-10 size-full overflow-hidden p-4"
                            >
                                <div
                                    data-testid="two-factor-qr-code"
                                    v-html="qrCodeSvg"
                                    class="flex aspect-square size-full items-center justify-center [&>svg]:size-full"
                                    :style="{
                                        filter:
                                            resolvedAppearance === 'dark'
                                                ? 'invert(1) brightness(1.5)'
                                                : undefined,
                                    }"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="flex w-full items-center gap-3">
                        <Button class="w-full" @click="handleModalNextStep">
                            {{ modalConfig.buttonText }}
                        </Button>
                    </div>

                    <div
                        class="relative flex w-full items-center justify-center"
                    >
                        <div
                            class="absolute inset-0 top-1/2 h-px w-full bg-border"
                        />
                        <span
                            class="relative bg-card px-2 py-1 text-center text-sm text-muted-foreground"
                            >Or enter the setup key manually</span
                        >
                    </div>

                    <div class="flex w-full items-center justify-center">
                        <div
                            class="flex w-full min-w-0 items-stretch overflow-hidden rounded-lg border border-border"
                        >
                            <div
                                v-if="!manualSetupKey"
                                class="flex min-h-11 w-full items-center justify-center bg-muted p-3 text-center text-sm text-muted-foreground"
                            >
                                <Spinner v-if="!errors?.length" />
                                <span v-else>Setup key is unavailable.</span>
                            </div>
                            <template v-else>
                                <input
                                    data-testid="two-factor-setup-key"
                                    type="text"
                                    readonly
                                    aria-label="Setup key"
                                    :value="manualSetupKey"
                                    class="min-h-11 w-full min-w-0 flex-1 bg-background p-3 font-mono text-sm text-foreground"
                                />
                                <button
                                    type="button"
                                    :aria-label="
                                        copied
                                            ? 'Setup key copied'
                                            : 'Copy setup key'
                                    "
                                    :title="
                                        copied ? 'Copied' : 'Copy setup key'
                                    "
                                    @click="copy(manualSetupKey || '')"
                                    class="relative flex w-11 shrink-0 cursor-pointer items-center justify-center border-l border-border hover:bg-muted"
                                >
                                    <Check
                                        v-if="copied"
                                        class="size-4 text-status-success"
                                    />
                                    <Copy v-else class="size-4" />
                                </button>
                            </template>
                        </div>
                    </div>
                </template>

                <template v-else>
                    <Form
                        v-bind="confirm.form()"
                        error-bag="confirmTwoFactorAuthentication"
                        reset-on-error
                        class="w-full min-w-0"
                        @finish="code = ''"
                        @success="isOpen = false"
                        v-slot="{ errors, processing }"
                    >
                        <input type="hidden" name="code" :value="code" />
                        <div
                            ref="pinInputContainerRef"
                            class="relative flex w-full flex-col gap-4"
                        >
                            <div
                                class="flex w-full flex-col items-center justify-center gap-3 py-2 text-center"
                            >
                                <InputOTP
                                    id="otp"
                                    v-model="code"
                                    :maxlength="6"
                                    :disabled="processing"
                                >
                                    <InputOTPGroup>
                                        <InputOTPSlot
                                            v-for="index in 6"
                                            :key="index"
                                            :index="index - 1"
                                            class="h-11 w-10"
                                        />
                                    </InputOTPGroup>
                                </InputOTP>
                                <InputError :message="errors?.code" />
                            </div>

                            <div class="flex w-full items-center gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="w-auto flex-1"
                                    @click="showVerificationStep = false"
                                    :disabled="processing"
                                >
                                    Back
                                </Button>
                                <Button
                                    type="submit"
                                    class="w-auto flex-1"
                                    :disabled="processing || code.length < 6"
                                >
                                    Confirm
                                </Button>
                            </div>
                        </div>
                    </Form>
                </template>
            </div>
        </DialogContent>
    </Dialog>
</template>
