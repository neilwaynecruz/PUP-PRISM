<script setup lang="ts">
import { Loader2, RotateCcw, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';

interface Props {
    id: string;
    resourceType: 'product' | 'booking' | 'requisition';
    resourceId: number;
    resourceName: string;
    timeout?: number; // milliseconds before auto-dismiss (default: 30000)
    onUndo?: (id: string) => Promise<boolean>;
    onDismiss?: (id: string) => void;
}

const props = withDefaults(defineProps<Props>(), {
    timeout: 30000,
});

const isUndoing = ref(false);
const isDismissed = ref(false);
const remainingTime = ref(props.timeout);
let countdownTimer: number | null = null;

const progressScale = computed(() => {
    return Math.max(0, Math.min(1, remainingTime.value / props.timeout));
});

const startCountdown = (): void => {
    stopCountdown();
    remainingTime.value = props.timeout;

    countdownTimer = window.setInterval(() => {
        remainingTime.value -= 100;

        if (remainingTime.value <= 0) {
            dismiss();
        }
    }, 100);
};

const stopCountdown = (): void => {
    if (countdownTimer !== null) {
        clearInterval(countdownTimer);
        countdownTimer = null;
    }
};

const handleUndo = async (): Promise<void> => {
    if (isUndoing.value) {
        return;
    }

    isUndoing.value = true;
    stopCountdown();

    try {
        if (props.onUndo) {
            const success = await props.onUndo(props.id);

            if (success) {
                isDismissed.value = true;
            } else {
                // Undo failed, keep toast visible
                isUndoing.value = false;
                startCountdown();
            }
        }
    } catch (error) {
        console.error('Undo failed:', error);
        isUndoing.value = false;
        startCountdown();
    }
};

const dismiss = (): void => {
    stopCountdown();
    isDismissed.value = true;
    props.onDismiss?.(props.id);
};

onMounted(() => {
    startCountdown();
});

onBeforeUnmount(() => {
    stopCountdown();
});
</script>

<template>
    <div
        v-if="!isDismissed"
        class="prism-panel relative w-full overflow-hidden p-4 shadow-elevated"
        role="alert"
    >
        <!-- Progress bar (GPU-composited transform) -->
        <div
            class="absolute bottom-0 left-0 h-1 w-full origin-left bg-primary/30 transition-transform duration-100 ease-linear motion-reduce:transition-none"
            :style="{ transform: `scaleX(${progressScale})` }"
        />

        <div class="flex flex-wrap items-start gap-3">
            <div
                class="prism-icon-box size-8 border-status-warning/30 bg-status-warning/10 text-status-warning"
            >
                <RotateCcw
                    v-if="!isUndoing"
                    class="h-4 w-4"
                    aria-hidden="true"
                />
                <Loader2
                    v-else
                    class="h-4 w-4 animate-spin motion-reduce:animate-none"
                    aria-hidden="true"
                />
            </div>

            <div class="min-w-40 flex-1">
                <div class="font-medium">
                    {{
                        resourceType === 'product'
                            ? 'Product'
                            : resourceType === 'booking'
                              ? 'Booking'
                              : 'Request'
                    }}
                    moved to trash.
                </div>
                <div class="text-sm wrap-break-word text-muted-foreground">
                    <span class="font-medium">{{ resourceName }}</span>
                    <span class="text-xs whitespace-nowrap tabular-nums"
                        >({{ Math.ceil(remainingTime / 1000) }}s to undo)</span
                    >
                </div>
            </div>

            <div class="ml-auto flex shrink-0 items-center gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    size="sm"
                    :disabled="isUndoing"
                    @click="handleUndo"
                >
                    {{ isUndoing ? 'Restoring…' : 'Undo' }}
                </Button>

                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    aria-label="Close undo notice"
                    @click="dismiss"
                >
                    <X class="h-4 w-4" aria-hidden="true" />
                </Button>
            </div>
        </div>
    </div>
</template>
