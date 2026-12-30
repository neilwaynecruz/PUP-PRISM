<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';

const props = withDefaults(
    defineProps<{
        rows?: number;
        columns?: number;
    }>(),
    {
        rows: 5,
        columns: 6,
    },
);

/** Show fewer placeholder columns on narrow screens. */
function columnClass(column: number): string {
    if (column === 1) {
        return 'w-10 shrink-0 sm:w-12';
    }

    if (column === props.columns) {
        return 'w-12 shrink-0 sm:w-20';
    }

    if (column > 5) {
        return 'hidden min-w-0 flex-1 lg:block';
    }

    if (column > 3) {
        return 'hidden min-w-0 flex-1 sm:block';
    }

    return 'min-w-0 flex-1';
}
</script>

<template>
    <div
        class="w-full min-w-0 overflow-hidden"
        role="status"
        aria-live="polite"
        aria-label="Loading records"
    >
        <span class="sr-only">Loading records…</span>
        <div aria-hidden="true">
            <!-- Header skeleton -->
            <div class="flex gap-3 border-b border-border pb-3">
                <Skeleton
                    v-for="c in columns"
                    :key="`h-${c}`"
                    class="h-4"
                    :class="columnClass(c)"
                />
            </div>
            <!-- Row skeletons -->
            <div
                v-for="r in rows"
                :key="`r-${r}`"
                class="flex items-center gap-3 border-b border-border/60 py-3"
            >
                <Skeleton
                    v-for="c in columns"
                    :key="`c-${r}-${c}`"
                    class="h-3"
                    :class="columnClass(c)"
                />
            </div>
        </div>
    </div>
</template>
