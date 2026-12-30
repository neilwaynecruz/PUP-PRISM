<script setup lang="ts">
import { CameraOff, QrCode } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useQrScanner } from '@/composables/useQrScanner';

const props = withDefaults(
    defineProps<{
        buttonLabel?: string;
        title?: string;
        description?: string;
        continuous?: boolean;
        closeOnScan?: boolean;
        triggerTestId?: string;
        buttonSize?: 'default' | 'sm' | 'lg' | 'icon';
        open?: boolean;
        hideTrigger?: boolean;
    }>(),
    {
        buttonLabel: 'Scan QR code',
        title: 'Scan QR code',
        description:
            "Point your camera at a QR code to scan it. If you can't use the camera, you can enter the code yourself.",
        continuous: false,
        closeOnScan: undefined,
        triggerTestId: undefined,
        buttonSize: 'default',
        open: undefined,
        hideTrigger: false,
    },
);

const emit = defineEmits<{
    scanned: [value: string];
    'update:open': [value: boolean];
}>();

const internalOpen = ref(false);
const isOpen = computed({
    get: () => props.open ?? internalOpen.value,
    set: (value: boolean) => {
        internalOpen.value = value;
        emit('update:open', value);
    },
});
const sessionScanCount = ref(0);
const closesAfterScan = computed(() => props.closeOnScan ?? !props.continuous);

const {
    canvasRef,
    error,
    hasCameraSupport,
    isRunning,
    isStarting,
    lastDetectedValue,
    start,
    status,
    stop,
    totalDetections,
    videoRef,
} = useQrScanner({
    continuous: () => props.continuous,
    cooldownMs: 1600,
    onDetected: (value) => {
        emit('scanned', value);

        sessionScanCount.value = totalDetections.value;

        if (closesAfterScan.value) {
            isOpen.value = false;
        }
    },
});

watch(isOpen, async (open) => {
    if (!open) {
        sessionScanCount.value = 0;
        stop();

        return;
    }

    await start();
});
</script>

<template>
    <Dialog :open="isOpen" @update:open="isOpen = $event">
        <DialogTrigger v-if="!props.hideTrigger" as-child>
            <Button
                type="button"
                variant="outline"
                :size="props.buttonSize"
                class="h-auto w-full max-w-full whitespace-normal sm:w-auto"
                :data-testid="triggerTestId"
            >
                <QrCode aria-hidden="true" class="size-4" />
                {{ props.buttonLabel }}
            </Button>
        </DialogTrigger>
        <DialogContent class="grid-cols-1 p-4 sm:max-w-lg sm:p-6">
            <DialogHeader class="min-w-0 pr-10 text-left">
                <DialogTitle class="leading-snug wrap-break-word">{{
                    props.title
                }}</DialogTitle>
                <DialogDescription>{{ props.description }}</DialogDescription>
            </DialogHeader>

            <div class="grid min-w-0 grid-cols-1 gap-4">
                <div
                    class="flex min-w-0 flex-wrap items-center gap-2"
                    role="status"
                    aria-live="polite"
                >
                    <Badge v-if="isRunning" variant="default">Camera on</Badge>
                    <Badge v-else-if="isStarting" variant="secondary"
                        >Starting camera…</Badge
                    >
                    <Badge v-else variant="outline">Camera off</Badge>
                    <Badge v-if="props.continuous" variant="secondary">
                        Multiple scans
                    </Badge>
                    <span
                        class="min-w-0 text-sm wrap-break-word text-muted-foreground"
                        >{{ status }}</span
                    >
                </div>

                <div
                    v-if="props.continuous && sessionScanCount > 0"
                    class="rounded-lg border border-primary/15 bg-primary/5 px-3 py-2 text-sm"
                >
                    <div
                        class="font-medium text-primary tabular-nums"
                        aria-live="polite"
                    >
                        {{ sessionScanCount }}
                        {{ sessionScanCount === 1 ? 'code' : 'codes' }} scanned
                    </div>
                    <div
                        v-if="lastDetectedValue"
                        class="mt-1 text-xs wrap-break-word text-muted-foreground"
                    >
                        Last scanned:
                        <span class="font-mono">{{ lastDetectedValue }}</span>
                    </div>
                </div>

                <div
                    class="overflow-hidden rounded-xl border border-border bg-muted/30"
                >
                    <div class="relative aspect-4/3 max-h-[55dvh] w-full">
                        <video
                            ref="videoRef"
                            class="size-full object-cover"
                            aria-label="Camera preview for scanning QR codes"
                            playsinline
                            muted
                        />
                        <canvas
                            ref="canvasRef"
                            aria-hidden="true"
                            class="hidden"
                        />

                        <!-- QR Alignment Reticle -->
                        <div
                            class="pointer-events-none absolute inset-0 flex items-center justify-center p-6"
                        >
                            <div
                                class="relative aspect-square h-full max-h-[240px] max-w-[85%] rounded-xl border border-white/40 shadow-[0_0_0_9999px_rgba(0,0,0,0.45)]"
                            >
                                <!-- Reticle Corner Accents -->
                                <div
                                    class="absolute -top-1 -left-1 size-5 rounded-tl border-t-3 border-l-3 border-primary"
                                    aria-hidden="true"
                                />
                                <div
                                    class="absolute -top-1 -right-1 size-5 rounded-tr border-t-3 border-r-3 border-primary"
                                    aria-hidden="true"
                                />
                                <div
                                    class="absolute -bottom-1 -left-1 size-5 rounded-bl border-b-3 border-l-3 border-primary"
                                    aria-hidden="true"
                                />
                                <div
                                    class="absolute -right-1 -bottom-1 size-5 rounded-br border-r-3 border-b-3 border-primary"
                                    aria-hidden="true"
                                />
                                <!-- Laser Line -->
                                <div
                                    class="absolute inset-x-2 top-1/2 h-0.5 -translate-y-1/2 animate-pulse rounded-full bg-primary/80"
                                    aria-hidden="true"
                                />
                            </div>
                        </div>

                        <div
                            v-if="!hasCameraSupport"
                            class="absolute inset-0 flex items-center justify-center bg-card p-4 text-center"
                        >
                            <div class="grid gap-2">
                                <CameraOff
                                    aria-hidden="true"
                                    class="mx-auto size-8 text-muted-foreground"
                                />
                                <h3 class="prism-section-title">
                                    Camera not supported
                                </h3>
                                <p class="text-sm text-muted-foreground">
                                    Close the scanner and enter the code on the
                                    page instead.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    v-if="error"
                    role="alert"
                    aria-live="assertive"
                    class="rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive"
                >
                    {{ error }}
                </div>

                <div class="prism-actions sm:justify-end">
                    <Button
                        v-if="hasCameraSupport && !isRunning"
                        type="button"
                        variant="secondary"
                        :disabled="isStarting"
                        @click="start"
                    >
                        {{
                            isStarting
                                ? 'Starting camera…'
                                : error
                                  ? 'Try again'
                                  : 'Start camera'
                        }}
                    </Button>
                    <Button
                        v-if="hasCameraSupport && isRunning && props.continuous"
                        type="button"
                        variant="secondary"
                        @click="stop"
                    >
                        Pause camera
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        @click="isOpen = false"
                        >{{
                            props.continuous ? 'Done scanning' : 'Close'
                        }}</Button
                    >
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
