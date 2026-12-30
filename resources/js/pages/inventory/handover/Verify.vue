<script setup lang="ts">
defineOptions({ name: 'HandoverVerifyPage' });

import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { SignaturePadInstance } from 'vue-signature-pad';
import { VueSignaturePad } from 'vue-signature-pad';
import HandoverController from '@/actions/App/Http/Controllers/Inventory/HandoverController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { statusLabel } from '@/lib/statusLabels';
import { mine as handoverIndex } from '@/routes/inventory/handover';
import { receipt as handoverReceipt } from '@/routes/inventory/handover';

defineProps<{
    handover: {
        id: number;
        tag_code: string | null;
        asset_name: string | null;
        from_user: { id: number; name: string; email: string } | null;
        to_user: { id: number; name: string; email: string } | null;
        from_position: {
            title: string;
            code: string;
            department: string | null;
        } | null;
        to_position: {
            title: string;
            code: string;
            department: string | null;
        } | null;
        verified_at: string | null;
    };
    email_verified: boolean;
}>();

const signaturePad = ref<SignaturePadInstance | null>(null);
const signaturePng = ref<string>('');
const signatureSizeError = ref<string>('');
const signaturePngInput = ref<HTMLInputElement | null>(null);
const maxSignatureBytes = 682700;

function captureSignature(event?: Event): void {
    const pad = signaturePad.value;

    if (!pad) {
        return;
    }

    const { isEmpty, data } = pad.saveSignature();
    signaturePng.value = isEmpty ? '' : data;
    signatureSizeError.value = '';

    // Sync to DOM immediately to avoid Vue reactivity flush race with Inertia Form serialization
    if (signaturePngInput.value) {
        signaturePngInput.value.value = signaturePng.value;
    }

    if (signaturePng.value.length > maxSignatureBytes) {
        event?.preventDefault();
        signaturePng.value = '';

        if (signaturePngInput.value) {
            signaturePngInput.value.value = '';
        }

        signatureSizeError.value =
            "We couldn't save your signature because it has too much detail. Please clear it and sign again with fewer strokes.";
    }
}

function clearSignature(): void {
    const pad = signaturePad.value;
    pad?.clearSignature();
    signaturePng.value = '';
    signatureSizeError.value = '';

    if (signaturePngInput.value) {
        signaturePngInput.value.value = '';
    }
}
</script>

<template>
    <Head title="Verify handover" />

    <div class="prism-page" data-testid="handover-verify-page">
        <Heading
            variant="small"
            title="Verify handover"
            description="Check the details below, then sign to confirm that you received this asset and accept responsibility for it."
        />

        <div
            class="grid grid-cols-1 items-start gap-5 sm:gap-6 lg:grid-cols-[minmax(0,1fr)_480px]"
        >
            <!-- Left: Handover details -->
            <div class="prism-panel self-start">
                <div class="border-b border-border px-4 py-4 sm:px-6">
                    <div class="prism-section-title">Handover details</div>
                    <div class="mt-0.5 text-sm text-muted-foreground">
                        The asset and the people involved in this handover.
                    </div>
                </div>
                <div class="prism-panel-body">
                    <div class="grid grid-cols-1 gap-4">
                        <!-- Status badge -->
                        <div class="flex items-center gap-2">
                            <span
                                :class="[
                                    'prism-pill',
                                    handover.verified_at
                                        ? 'border-status-success/30 bg-status-success/10 text-status-success'
                                        : 'border-status-warning/30 bg-status-warning/10 text-status-warning',
                                ]"
                            >
                                <span
                                    class="size-1.5 rounded-full bg-current"
                                />
                                {{
                                    statusLabel(
                                        handover.verified_at
                                            ? 'verified'
                                            : 'pending',
                                    )
                                }}
                            </span>
                        </div>

                        <!-- Asset info -->
                        <div
                            class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2"
                        >
                            <div class="min-w-0">
                                <span
                                    class="block text-xs font-medium text-muted-foreground"
                                    >Asset</span
                                >
                                <span
                                    class="mt-0.5 block font-medium wrap-break-word"
                                    >{{ handover.asset_name ?? '—' }}</span
                                >
                            </div>
                            <div class="min-w-0">
                                <span
                                    class="block text-xs font-medium text-muted-foreground"
                                    >Asset tag</span
                                >
                                <span
                                    class="mt-0.5 block font-mono wrap-anywhere text-foreground"
                                    >{{ handover.tag_code ?? '—' }}</span
                                >
                            </div>
                        </div>

                        <div class="border-t border-border" />

                        <!-- From -->
                        <div
                            class="grid min-w-0 grid-cols-1 gap-1 wrap-anywhere"
                        >
                            <div
                                class="text-xs font-medium text-muted-foreground"
                            >
                                From
                            </div>
                            <div class="text-sm font-medium">
                                {{
                                    handover.from_user?.name ??
                                    handover.from_user?.email ??
                                    '—'
                                }}
                            </div>
                            <div
                                v-if="handover.from_position"
                                class="text-xs text-muted-foreground"
                            >
                                {{ handover.from_position.title
                                }}{{
                                    handover.from_position.department
                                        ? `, ${handover.from_position.department}`
                                        : ''
                                }}
                            </div>
                        </div>

                        <!-- To -->
                        <div
                            class="grid min-w-0 grid-cols-1 gap-1 wrap-anywhere"
                        >
                            <div
                                class="text-xs font-medium text-muted-foreground"
                            >
                                To
                            </div>
                            <div class="text-sm font-medium">
                                {{
                                    handover.to_user?.name ??
                                    handover.to_user?.email ??
                                    '—'
                                }}
                            </div>
                            <div
                                v-if="handover.to_position"
                                class="text-xs text-muted-foreground"
                            >
                                {{ handover.to_position.title
                                }}{{
                                    handover.to_position.department
                                        ? `, ${handover.to_position.department}`
                                        : ''
                                }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Actions -->
            <div class="min-w-0 space-y-4 self-start">
                <!-- Email not verified warning -->
                <div
                    v-if="!email_verified"
                    class="prism-panel-body rounded-xl border border-status-warning/30 bg-status-warning/5 text-sm"
                >
                    <div class="flex items-start gap-3">
                        <div
                            class="mt-0.5 shrink-0 rounded-full bg-status-warning/10 p-1"
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                width="16"
                                height="16"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                                class="text-status-warning"
                            >
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" x2="12" y1="8" y2="12" />
                                <line x1="12" x2="12.01" y1="16" y2="16" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <div class="font-medium">
                                Verify your email first
                            </div>
                            <div class="mt-1 text-muted-foreground">
                                You need to verify your email address before you
                                can confirm this handover.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Verified state -->
                <div
                    v-else-if="handover.verified_at"
                    class="prism-panel prism-panel-body"
                >
                    <div class="prism-section-title mb-2">
                        Handover completed
                    </div>
                    <div class="mb-4 text-sm text-muted-foreground">
                        You confirmed this handover, and the asset is now your
                        responsibility.
                    </div>
                    <Button
                        as-child
                        data-test="download-receipt-button"
                        data-testid="download-receipt-button"
                        class="w-full"
                    >
                        <a :href="handoverReceipt(handover.id).url"
                            >Download receipt (PDF)</a
                        >
                    </Button>
                </div>

                <!-- Signature + Verify form -->
                <div v-else class="prism-panel">
                    <div class="border-b border-border px-5 py-4">
                        <div class="prism-section-title">Your signature</div>
                        <div class="mt-0.5 text-sm text-muted-foreground">
                            Sign below to confirm that you received this asset.
                        </div>
                    </div>
                    <div class="px-5 py-4">
                        <div
                            class="rounded-lg border border-input bg-background"
                            data-testid="handover-signature-pad"
                            @mouseup="captureSignature()"
                        >
                            <VueSignaturePad
                                ref="signaturePad"
                                width="100%"
                                height="220px"
                            />
                        </div>
                        <div
                            class="mt-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-1"
                        >
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="clearSignature()"
                            >
                                Clear signature
                            </Button>
                            <div class="text-xs text-muted-foreground">
                                Sign with your finger or mouse
                            </div>
                        </div>

                        <Form
                            v-bind="HandoverController.verify.form(handover.id)"
                            v-slot="{ errors, processing }"
                            class="mt-4"
                            @submit="captureSignature()"
                        >
                            <input
                                ref="signaturePngInput"
                                type="hidden"
                                name="signature_png"
                                :value="signaturePng"
                            />
                            <div class="space-y-2">
                                <InputError :message="errors.token" />
                                <InputError :message="signatureSizeError" />
                                <InputError :message="errors.signature_png" />
                            </div>
                            <Button
                                type="submit"
                                :disabled="processing"
                                data-test="verify-handover-button"
                                data-testid="verify-handover-button"
                                class="mt-3 w-full font-semibold"
                            >
                                Confirm handover
                            </Button>
                        </Form>
                    </div>
                </div>

                <Button variant="ghost" size="sm" as-child class="w-full">
                    <Link :href="handoverIndex()">Back to my handovers</Link>
                </Button>
            </div>
        </div>
    </div>
</template>
