<script setup lang="ts">
defineOptions({ name: 'PageHeading' });

type Props = {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
    level?: 1 | 2 | 3;
};

withDefaults(defineProps<Props>(), {
    variant: 'default',
    level: 1,
});
</script>

<template>
    <header
        class="min-w-0"
        :class="variant === 'small' ? 'space-y-1.5' : 'mb-6 space-y-2'"
    >
        <component
            :is="`h${level}`"
            :class="
                variant === 'small'
                    ? 'font-display text-2xl leading-tight font-normal tracking-[-0.02em] text-balance wrap-break-word text-foreground sm:text-[1.85rem]'
                    : 'font-display text-[1.75rem] leading-tight font-normal tracking-[-0.025em] text-balance wrap-break-word text-foreground md:text-[2.25rem]'
            "
        >
            {{ title }}
        </component>
        <p
            v-if="description"
            class="max-w-2xl text-sm leading-relaxed text-pretty text-muted-foreground"
        >
            {{ description }}
        </p>
    </header>
</template>
