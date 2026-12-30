<script setup lang="ts">
defineProps<{
    value: number;
}>();
</script>

<template>
    <span
        class="prism-pill min-w-9 border-border bg-primary/8 font-mono font-semibold text-primary dark:bg-primary/12"
    >
        {{ value }}
    </span>
</template>
