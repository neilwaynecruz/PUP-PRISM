<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Trash2, Package, Calendar, FileText } from 'lucide-vue-next';
import type { LucideIcon } from 'lucide-vue-next';
import { useId } from 'vue';

type IconType = 'trash' | 'product' | 'booking' | 'requisition';

interface Props {
    icon?: IconType;
    title: string;
    description?: string;
    actionLabel?: string;
    actionHref?: string;
}

withDefaults(defineProps<Props>(), {
    icon: 'trash',
    description: '',
    actionLabel: '',
    actionHref: '',
});

const iconMap: Record<IconType, LucideIcon> = {
    trash: Trash2,
    product: Package,
    booking: Calendar,
    requisition: FileText,
};

const titleId = useId();
</script>

<template>
    <section
        :aria-labelledby="titleId"
        class="flex flex-col items-center justify-center px-4 py-10 text-center whitespace-normal sm:py-14"
    >
        <div
            class="mb-4 flex h-14 w-14 items-center justify-center rounded-xl border border-border bg-muted/60"
        >
            <component
                :is="iconMap[icon]"
                aria-hidden="true"
                class="h-6 w-6 text-muted-foreground"
            />
        </div>
        <h2
            :id="titleId"
            class="font-display text-xl font-normal tracking-tight text-foreground"
        >
            {{ title }}
        </h2>
        <p
            v-if="description"
            class="mt-2 max-w-sm text-sm leading-relaxed text-pretty text-muted-foreground"
        >
            {{ description }}
        </p>
        <div v-if="actionLabel && actionHref" class="mt-5">
            <Link
                :href="actionHref"
                class="inline-flex min-h-11 items-center justify-center rounded-lg border border-primary bg-primary px-5 py-2 text-sm font-medium text-primary-foreground shadow-[var(--prism-shadow-primary-btn)] transition-colors hover:border-primary-deep hover:bg-primary-deep focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:ring-offset-2 focus-visible:outline-none sm:min-h-9 dark:border-[#9e2b4b] dark:bg-[#821b38] dark:text-[#faf7f2] dark:hover:bg-[#952142]"
            >
                {{ actionLabel }}
            </Link>
        </div>
    </section>
</template>
