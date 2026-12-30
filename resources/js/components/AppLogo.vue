<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
</script>

<template>
    <div class="flex min-w-0 items-center gap-3">
        <AppLogoIcon class="size-8 sm:size-10" />

        <div class="grid min-w-0 flex-1 text-left">
            <span
                class="truncate text-[0.95rem] leading-none font-bold tracking-[0.2em] text-foreground uppercase"
            >
                PRISM
            </span>
            <span
                class="mt-1 truncate text-xs leading-tight text-muted-foreground"
            >
                PUP San Juan Campus
            </span>
        </div>
    </div>
</template>
