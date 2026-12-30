<script setup lang="ts">
import { Check, Monitor, Moon, Sun } from 'lucide-vue-next';
import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const tabs = [
    {
        value: 'light',
        Icon: Sun,
        label: 'Light',
        hint: 'Warm ivory paper and oxblood accents.',
    },
    {
        value: 'dark',
        Icon: Moon,
        label: 'Dark',
        hint: 'Low-glare charcoal surfaces for dim rooms.',
    },
    {
        value: 'system',
        Icon: Monitor,
        label: 'System',
        hint: 'Follows your device theme automatically.',
    },
] as const;
</script>

<template>
    <div
        class="grid w-full max-w-2xl grid-cols-1 gap-3 sm:grid-cols-3"
        role="group"
        aria-label="Appearance theme"
    >
        <button
            v-for="{ value, Icon, label, hint } in tabs"
            :key="value"
            type="button"
            :aria-pressed="appearance === value"
            @click="updateAppearance(value)"
            :class="[
                'group flex cursor-pointer flex-col gap-3 rounded-xl border p-3 text-left transition-all focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                appearance === value
                    ? 'border-primary bg-card shadow-xs ring-2 ring-primary/20'
                    : 'border-border bg-card/60 hover:border-primary/40 hover:bg-card',
            ]"
        >
            <!-- Mini PRISM theme preview -->
            <div
                aria-hidden="true"
                class="relative h-20 w-full overflow-hidden rounded-lg border border-black/10 dark:border-white/10"
            >
                <div
                    v-if="value === 'light'"
                    class="flex h-full bg-[#f4efe8] p-2"
                >
                    <div
                        class="flex w-1/4 flex-col gap-1.5 rounded bg-[#fbf9f5] p-1.5 shadow-2xs"
                    >
                        <div class="h-2 w-full rounded-xs bg-[#6f142f]" />
                        <div class="h-1.5 w-4/5 rounded-xs bg-[#ddd4c7]" />
                        <div class="h-1.5 w-3/5 rounded-xs bg-[#ddd4c7]" />
                    </div>
                    <div class="flex flex-1 flex-col gap-1.5 pl-2">
                        <div class="h-2.5 w-1/2 rounded-xs bg-[#1c1716]/80" />
                        <div
                            class="flex-1 rounded bg-[#fbf9f5] p-1.5 shadow-2xs"
                        >
                            <div
                                class="h-1.5 w-3/4 rounded-xs bg-[#865913]/40"
                            />
                            <div
                                class="mt-1.5 h-1.5 w-full rounded-xs bg-[#e6dfd4]"
                            />
                        </div>
                    </div>
                </div>

                <div
                    v-else-if="value === 'dark'"
                    class="flex h-full bg-[#141110] p-2"
                >
                    <div
                        class="flex w-1/4 flex-col gap-1.5 rounded bg-[#1d1817] p-1.5"
                    >
                        <div class="h-2 w-full rounded-xs bg-[#b9375e]" />
                        <div class="h-1.5 w-4/5 rounded-xs bg-[#3a312e]" />
                        <div class="h-1.5 w-3/5 rounded-xs bg-[#3a312e]" />
                    </div>
                    <div class="flex flex-1 flex-col gap-1.5 pl-2">
                        <div class="h-2.5 w-1/2 rounded-xs bg-[#f3ede6]/80" />
                        <div class="flex-1 rounded bg-[#1d1817] p-1.5">
                            <div
                                class="h-1.5 w-3/4 rounded-xs bg-[#d6b166]/50"
                            />
                            <div
                                class="mt-1.5 h-1.5 w-full rounded-xs bg-[#312927]"
                            />
                        </div>
                    </div>
                </div>

                <div v-else class="grid h-full grid-cols-2">
                    <div class="flex flex-col gap-1.5 bg-[#f4efe8] p-2">
                        <div class="h-2 w-2/3 rounded-xs bg-[#6f142f]" />
                        <div class="flex-1 rounded bg-[#fbf9f5] p-1.5">
                            <div class="h-1.5 w-4/5 rounded-xs bg-[#ddd4c7]" />
                        </div>
                    </div>
                    <div class="flex flex-col gap-1.5 bg-[#141110] p-2">
                        <div class="h-2 w-2/3 rounded-xs bg-[#b9375e]" />
                        <div class="flex-1 rounded bg-[#1d1817] p-1.5">
                            <div class="h-1.5 w-4/5 rounded-xs bg-[#3a312e]" />
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-start justify-between gap-2">
                <div class="space-y-0.5">
                    <div
                        class="flex items-center gap-1.5 text-sm font-semibold text-foreground"
                    >
                        <component :is="Icon" class="size-4 shrink-0" />
                        <span>{{ label }}</span>
                    </div>
                    <p class="text-xs leading-snug text-muted-foreground">
                        {{ hint }}
                    </p>
                </div>

                <span
                    v-if="appearance === value"
                    class="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"
                >
                    <Check class="size-3" />
                </span>
            </div>
        </button>
    </div>
</template>
