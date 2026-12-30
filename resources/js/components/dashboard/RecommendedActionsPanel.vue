<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Activity,
    AlertTriangle,
    Calendar,
    ClipboardList,
    Clock3,
    Sparkles,
    TrendingUp,
} from 'lucide-vue-next';
import { index as handoverIndex } from '@/routes/inventory/handover';
import { index as productsIndex } from '@/routes/inventory/products';
import { index as requisitionsIndex } from '@/routes/inventory/requisitions';

defineProps<{
    lowStockCount: number;
    firstLowStockName: string | null;
    nearExpiryBatchCount: number;
    pendingRequisitionsCount: number;
    pendingBookingsCount: number;
}>();

function pluralize(count: number, singular: string, plural: string): string {
    return `${count} ${count === 1 ? singular : plural}`;
}

const cardClass =
    'flex min-w-0 flex-col justify-between rounded-lg border border-border bg-background/60 p-4 transition-colors hover:border-foreground/25';
const linkClass =
    'inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-primary underline decoration-primary/35 underline-offset-4 transition-colors hover:decoration-primary sm:min-h-8 sm:text-xs';
</script>

<template>
    <div class="prism-panel prism-panel-body">
        <div
            class="mb-4 flex flex-col gap-2 border-b border-border pb-4 sm:mb-5 sm:flex-row sm:items-end sm:justify-between sm:gap-4"
        >
            <div class="min-w-0">
                <p class="text-xs font-semibold tracking-wide text-brand-gold">
                    Next steps
                </p>
                <h2
                    class="mt-1 font-display text-xl font-normal tracking-tight text-foreground"
                >
                    Recommended actions
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Check these items based on current stock and pending
                    approvals.
                </p>
            </div>
            <div
                class="inline-flex shrink-0 items-center gap-2 text-xs font-medium text-muted-foreground"
            >
                <Sparkles aria-hidden="true" class="h-3.5 w-3.5 text-primary" />
                <span>Based on current records</span>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:gap-4 xl:grid-cols-3">
            <!-- Low stock -->
            <div :class="cardClass">
                <div class="flex gap-3">
                    <div class="prism-icon-box bg-card text-status-warning">
                        <AlertTriangle aria-hidden="true" class="h-4 w-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-semibold text-foreground">
                            Restock supplies
                        </div>
                        <p
                            class="mt-1 text-sm leading-relaxed wrap-break-word text-muted-foreground"
                        >
                            <template v-if="lowStockCount > 0">
                                <span class="font-medium text-foreground">{{
                                    firstLowStockName ?? 'A supply'
                                }}</span>
                                {{
                                    lowStockCount > 1
                                        ? ` and ${pluralize(lowStockCount - 1, 'other supply', 'other supplies')} are at or below their reorder level.`
                                        : ' is at or below its reorder level.'
                                }}
                            </template>
                            <template v-else>
                                All supplies are above their reorder level.
                            </template>
                        </p>
                    </div>
                </div>
                <div class="mt-2 sm:mt-3 sm:pl-13">
                    <Link :href="productsIndex()" :class="linkClass">
                        Browse products
                        <TrendingUp aria-hidden="true" class="h-3.5 w-3.5" />
                    </Link>
                </div>
            </div>

            <!-- Near expiry -->
            <div :class="cardClass">
                <div class="flex gap-3">
                    <div class="prism-icon-box bg-card text-destructive">
                        <Calendar aria-hidden="true" class="h-4 w-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-semibold text-foreground">
                            Check expiring stock
                        </div>
                        <p
                            class="mt-1 text-sm leading-relaxed text-muted-foreground"
                        >
                            <template v-if="nearExpiryBatchCount > 0">
                                <span
                                    class="font-medium text-foreground tabular-nums"
                                    >{{
                                        pluralize(
                                            nearExpiryBatchCount,
                                            'batch',
                                            'batches',
                                        )
                                    }}</span
                                >
                                {{
                                    nearExpiryBatchCount === 1
                                        ? 'expires'
                                        : 'expire'
                                }}
                                within 30 days.
                            </template>
                            <template v-else>
                                No batches expire within 30 days.
                            </template>
                        </p>
                    </div>
                </div>
                <div class="mt-2 sm:mt-3 sm:pl-13">
                    <Link :href="handoverIndex()" :class="linkClass">
                        Start a handover
                        <Clock3 aria-hidden="true" class="h-3.5 w-3.5" />
                    </Link>
                </div>
            </div>

            <!-- Pending approvals -->
            <div :class="cardClass">
                <div class="flex gap-3">
                    <div class="prism-icon-box bg-card">
                        <Activity aria-hidden="true" class="h-4 w-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-semibold text-foreground">
                            Review pending approvals
                        </div>
                        <p
                            class="mt-1 text-sm leading-relaxed text-muted-foreground"
                        >
                            You have
                            <span
                                class="font-medium text-foreground tabular-nums"
                                >{{
                                    pluralize(
                                        pendingRequisitionsCount,
                                        'request',
                                        'requests',
                                    )
                                }}</span
                            >
                            and
                            <span
                                class="font-medium text-foreground tabular-nums"
                                >{{
                                    pluralize(
                                        pendingBookingsCount,
                                        'booking',
                                        'bookings',
                                    )
                                }}</span
                            >
                            waiting for review.
                        </p>
                    </div>
                </div>
                <div class="mt-2 sm:mt-3 sm:pl-13">
                    <Link :href="requisitionsIndex()" :class="linkClass">
                        Review requests
                        <ClipboardList aria-hidden="true" class="h-3.5 w-3.5" />
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
