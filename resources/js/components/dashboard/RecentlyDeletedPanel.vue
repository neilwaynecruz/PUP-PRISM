<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { RotateCcw } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { statusLabel } from '@/lib/statusLabels';
import { trash as inventoryTrash } from '@/routes/inventory';

export type RecentlyDeletedItem = {
    id: number;
    type: string;
    name: string;
    deleted_at: string;
    deleted_by: string;
    restore_url: string;
};

defineProps<{
    items: RecentlyDeletedItem[];
}>();

function deletedBadgeClass(type: string): string {
    const value = type.toLowerCase();

    if (value === 'product') {
        return 'border-status-info/25 bg-status-info/10 text-status-info';
    }

    if (value === 'booking') {
        return 'border-status-warning/30 bg-status-warning/10 text-status-warning';
    }

    if (value === 'requisition') {
        return 'border-primary/25 bg-primary/10 text-primary';
    }

    return 'border-border bg-muted/60 text-muted-foreground';
}

function deletedTypeLabel(type: string): string {
    return type.toLowerCase() === 'requisition' ? 'Request' : statusLabel(type);
}

function deletedName(item: RecentlyDeletedItem): string {
    return item.type.toLowerCase() === 'requisition'
        ? item.name.replace(/^Requisition #/, 'Request #')
        : item.name;
}

function restoreItem(url: string): void {
    router.put(url, {}, { preserveScroll: true });
}
</script>

<template>
    <div class="prism-panel prism-panel-body">
        <div
            class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex min-w-0 items-center gap-3">
                <div class="prism-icon-box text-muted-foreground">
                    <RotateCcw aria-hidden="true" class="h-4 w-4" />
                </div>
                <div class="min-w-0">
                    <div class="prism-section-title">Recently deleted</div>
                    <div class="text-xs text-muted-foreground">
                        Records you can still restore
                    </div>
                </div>
                <span
                    class="prism-pill bg-muted/60 font-mono font-semibold text-muted-foreground"
                >
                    {{ items.length }}
                </span>
            </div>
            <Button variant="outline" size="sm" as-child>
                <Link :href="inventoryTrash()">View trash</Link>
            </Button>
        </div>
        <ul
            class="scrollbar-thin grid max-h-96 grid-cols-1 gap-2 overflow-y-auto overscroll-contain pr-1.5 text-sm sm:max-h-72 xl:grid-cols-2"
        >
            <li
                v-for="item in items"
                :key="`${item.type}-${item.id}`"
                class="flex min-w-0 flex-col gap-3 rounded-lg border border-border bg-background/50 p-3 transition-colors hover:border-foreground/25 sm:flex-row sm:items-center sm:justify-between"
            >
                <div
                    class="flex min-w-0 flex-col gap-2 sm:flex-row sm:items-center sm:gap-3"
                >
                    <span
                        class="prism-pill font-semibold"
                        :class="deletedBadgeClass(item.type)"
                    >
                        {{ deletedTypeLabel(item.type) }}
                    </span>
                    <div class="min-w-0 wrap-break-word">
                        <div class="font-medium">{{ deletedName(item) }}</div>
                        <div class="text-xs text-muted-foreground tabular-nums">
                            <template
                                v-if="
                                    item.deleted_by &&
                                    item.deleted_by !== 'Unknown'
                                "
                            >
                                Deleted by {{ item.deleted_by }} ·
                            </template>
                            {{ item.deleted_at }}
                        </div>
                    </div>
                </div>
                <Button
                    variant="ghost"
                    size="sm"
                    class="border border-status-success/30 bg-status-success/10 font-semibold text-status-success hover:bg-status-success/15 hover:text-status-success dark:hover:bg-status-success/15"
                    @click="restoreItem(item.restore_url)"
                >
                    Restore
                </Button>
            </li>
        </ul>
    </div>
</template>
