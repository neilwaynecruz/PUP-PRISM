<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10"
    >
        <div class="prism-enter flex w-full max-w-md flex-col gap-6">
            <Link :href="home()" class="flex items-center gap-3 self-center">
                <AppLogoIcon class="size-10 shrink-0" />
                <div class="grid text-left">
                    <span
                        class="text-sm leading-none font-semibold tracking-[0.2em] text-foreground uppercase"
                    >
                        PRISM
                    </span>
                    <span
                        class="mt-1 text-[0.65rem] leading-none font-medium tracking-[0.16em] text-muted-foreground uppercase"
                    >
                        Property &amp; Supply
                    </span>
                </div>
            </Link>

            <div class="flex flex-col gap-6">
                <Card class="rounded-xl shadow-card">
                    <CardHeader class="px-8 pt-8 pb-0 text-center sm:px-10">
                        <CardTitle
                            class="font-display text-2xl font-normal tracking-tight"
                            >{{ title }}</CardTitle
                        >
                        <CardDescription>
                            {{ description }}
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="px-8 py-8 sm:px-10">
                        <slot />
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
