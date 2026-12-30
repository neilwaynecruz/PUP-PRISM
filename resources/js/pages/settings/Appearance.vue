<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Rows3, Sparkles } from 'lucide-vue-next';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { useAppearance } from '@/composables/useAppearance';
import { edit } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';

defineOptions({
    name: 'AppearanceSettingsPage',
    layout: {
        breadcrumbs: [
            { title: 'Settings', href: editProfile() },
            { title: 'Appearance', href: edit() },
        ],
    },
});

const { tableDensity, updateTableDensity, reducedMotion, updateReducedMotion } =
    useAppearance();
</script>

<template>
    <Head title="Appearance settings" />

    <div
        class="flex max-w-2xl min-w-0 flex-col gap-6"
        data-testid="appearance-settings-page"
    >
        <Heading
            variant="small"
            :level="2"
            title="Theme"
            description="Choose a light or dark theme, or select System to match your device."
        />
        <AppearanceTabs />
    </div>

    <div class="flex max-w-2xl min-w-0 flex-col gap-6">
        <Heading
            variant="small"
            :level="2"
            title="Display comfort"
            description="Adjust table spacing and animations on this browser. These preferences save automatically."
        />

        <div class="flex flex-col gap-4">
            <div
                class="prism-panel prism-panel-body flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-start gap-3">
                    <div class="prism-icon-box">
                        <Rows3 class="size-4" aria-hidden="true" />
                    </div>
                    <div class="space-y-0.5">
                        <p class="text-sm font-medium text-foreground">
                            Table row density
                        </p>
                        <p
                            class="text-xs leading-relaxed text-muted-foreground"
                        >
                            Compact view fits more rows on screen in inventory
                            and report tables.
                        </p>
                    </div>
                </div>

                <div
                    class="grid shrink-0 grid-cols-2 gap-1 rounded-lg border border-border bg-muted/60 p-1"
                    role="group"
                    aria-label="Table row density"
                >
                    <button
                        type="button"
                        :aria-pressed="tableDensity === 'comfortable'"
                        data-testid="density-comfortable-button"
                        :class="[
                            'cursor-pointer rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                            tableDensity === 'comfortable'
                                ? 'bg-card text-foreground shadow-2xs ring-1 ring-border'
                                : 'text-muted-foreground hover:text-foreground',
                        ]"
                        @click="updateTableDensity('comfortable')"
                    >
                        Comfortable
                    </button>
                    <button
                        type="button"
                        :aria-pressed="tableDensity === 'compact'"
                        data-testid="density-compact-button"
                        :class="[
                            'cursor-pointer rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                            tableDensity === 'compact'
                                ? 'bg-card text-foreground shadow-2xs ring-1 ring-border'
                                : 'text-muted-foreground hover:text-foreground',
                        ]"
                        @click="updateTableDensity('compact')"
                    >
                        Compact
                    </button>
                </div>
            </div>

            <label
                for="reduce-animations-toggle"
                class="prism-panel prism-panel-body flex cursor-pointer items-start justify-between gap-4"
            >
                <div class="flex items-start gap-3">
                    <div class="prism-icon-box">
                        <Sparkles class="size-4" aria-hidden="true" />
                    </div>
                    <div class="space-y-0.5">
                        <p class="text-sm font-medium text-foreground">
                            Reduce animations
                        </p>
                        <p
                            class="text-xs leading-relaxed text-muted-foreground"
                        >
                            Minimizes page transitions and motion effects for a
                            calmer screen and smoother performance on older
                            computers.
                        </p>
                    </div>
                </div>

                <Checkbox
                    id="reduce-animations-toggle"
                    data-testid="reduce-animations-checkbox"
                    :model-value="reducedMotion"
                    class="mt-1 shrink-0"
                    @update:model-value="
                        (value) => updateReducedMotion(value === true)
                    "
                />
            </label>
        </div>
    </div>
</template>
