<script setup lang="ts">
import { AlertOctagon } from 'lucide-vue-next';
import { formatDisplayDateTime } from '@/lib/dateFormatting';
import { statusLabel } from '@/lib/statusLabels';

export type DashboardAlertItem = {
    id: number;
    type: string;
    message: string;
    detected_at: string;
};

defineProps<{
    alerts: DashboardAlertItem[];
}>();

const alertTypeLabels: Record<string, string> = {
    expiring: 'Expiring soon',
    forecast_stockout: 'Running out soon',
};

function alertTypeLabel(type: string): string {
    return alertTypeLabels[type.toLowerCase()] ?? statusLabel(type);
}

function alertBadgeClass(type: string): string {
    const value = type.toLowerCase();

    if (
        value.includes('expiry') ||
        value.includes('expired') ||
        value.includes('expiring')
    ) {
        return 'border-status-danger/25 bg-status-danger/10 text-status-danger';
    }

    if (value.includes('stock') || value.includes('low')) {
        return 'border-status-warning/30 bg-status-warning/10 text-status-warning';
    }

    if (value.includes('forecast')) {
        return 'border-primary/25 bg-primary/10 text-primary';
    }

    return 'border-status-info/25 bg-status-info/10 text-status-info';
}
</script>

<template>
    <div class="prism-panel prism-panel-body h-full">
        <div class="mb-4 flex items-center justify-between gap-3">
            <div class="flex min-w-0 items-center gap-3">
                <div class="prism-icon-box text-destructive">
                    <AlertOctagon aria-hidden="true" class="h-4 w-4" />
                </div>
                <div class="min-w-0">
                    <div class="prism-section-title">Alerts</div>
                    <div class="text-xs text-muted-foreground">
                        Active alerts that need your attention
                    </div>
                </div>
            </div>
            <span
                v-if="alerts.length > 0"
                class="prism-pill bg-muted/60 font-mono font-semibold text-muted-foreground"
            >
                {{ alerts.length }}
            </span>
        </div>
        <div
            v-if="alerts.length === 0"
            class="rounded-lg border border-dashed border-status-success/30 bg-status-success/5 px-4 py-8 text-center text-sm text-muted-foreground"
        >
            No active alerts right now.
        </div>
        <ul
            v-else
            class="scrollbar-thin max-h-72 space-y-2 overflow-y-auto overscroll-contain pr-1.5 text-sm"
        >
            <li
                v-for="a in alerts"
                :key="a.id"
                class="rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25"
            >
                <div
                    class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                >
                    <span
                        class="prism-pill font-semibold"
                        :class="alertBadgeClass(a.type)"
                    >
                        {{ alertTypeLabel(a.type) }}
                    </span>
                    <span class="tabular-nums">{{
                        formatDisplayDateTime(a.detected_at)
                    }}</span>
                </div>
                <div class="mt-1.5 leading-relaxed wrap-break-word">
                    {{ a.message }}
                </div>
            </li>
        </ul>
    </div>
</template>
