<script setup lang="ts">
defineProps<{
    value: string | null;
}>();
</script>

<template>
    <span
        class="inline-flex max-w-full min-w-12 items-center justify-center rounded-lg border border-border/80 bg-muted/60 px-2.5 py-0.5 font-mono text-xs font-semibold tracking-wide wrap-break-word text-foreground/85 tabular-nums shadow-2xs dark:bg-surface-elevated/80"
    >
        {{ value ?? '—' }}
    </span>
</template>
