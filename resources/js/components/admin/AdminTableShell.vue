<script setup lang="ts">
import type { CSSProperties } from 'vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        minWidth?: CSSProperties['minWidth'];
    }>(),
    {
        minWidth: '800px',
    },
);

const tableStyle = computed<CSSProperties>(() => ({
    minWidth: props.minWidth,
}));
</script>

<template>
    <div class="prism-panel overflow-hidden">
        <div class="prism-table-scroll">
            <table
                class="w-full table-fixed text-sm [&_tbody_tr]:transition-colors [&_tbody_tr:hover]:bg-primary/[0.03] dark:[&_tbody_tr:hover]:bg-primary/[0.06] [&_thead]:bg-muted/45 [&_thead_th]:text-xs [&_thead_th]:font-semibold [&_thead_th]:text-muted-foreground"
                :style="tableStyle"
            >
                <slot />
            </table>
        </div>
    </div>
</template>
