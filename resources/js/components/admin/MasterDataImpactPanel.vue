<script setup lang="ts">
import { statusLabel } from '@/lib/statusLabels';

defineProps<{
    warnings: string[];
    usage: Record<string, number>;
}>();

const usageLabels: Record<string, string> = {
    requisitions: 'Requests',
    stock_movements: 'Stock changes',
};

function usageLabel(key: string): string {
    return usageLabels[key] ?? statusLabel(key);
}
</script>

<template>
    <div
        v-if="warnings.length > 0 || Object.keys(usage).length > 0"
        class="min-w-0 rounded-xl border border-status-warning/30 bg-status-warning/5 p-4 text-sm sm:p-6"
    >
        <h2 class="prism-section-title">Where this is used</h2>
        <ul
            v-if="warnings.length"
            class="mt-2 list-disc space-y-1 pl-5 wrap-break-word text-muted-foreground"
        >
            <li v-for="warning in warnings" :key="warning">{{ warning }}</li>
        </ul>
        <div v-if="Object.keys(usage).length" class="mt-3 flex flex-wrap gap-2">
            <span
                v-for="(count, key) in usage"
                :key="key"
                class="prism-pill border-border bg-card text-foreground"
            >
                {{ usageLabel(String(key)) }}: {{ count }}
            </span>
        </div>
    </div>
</template>
