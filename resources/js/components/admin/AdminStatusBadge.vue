<script setup lang="ts">
defineProps<{
    active: boolean;
}>();
</script>

<template>
    <span
        class="prism-pill min-w-20 font-semibold"
        :class="
            active
                ? 'border-status-success/25 bg-status-success/10 text-status-success'
                : 'border-status-danger/25 bg-status-danger/10 text-status-danger'
        "
    >
        <span aria-hidden="true" class="size-1.5 rounded-full bg-current" />
        {{ active ? 'Active' : 'Inactive' }}
    </span>
</template>
