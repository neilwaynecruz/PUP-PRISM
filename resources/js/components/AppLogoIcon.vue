<script setup lang="ts">
defineProps<{ monochrome?: boolean }>();
</script>

<template>
    <img
        :src="monochrome ? '/Icons/prism-print.png?v=8' : '/icon.svg?v=8'"
        width="40"
        height="40"
        alt=""
        class="shrink-0"
    />
</template>
