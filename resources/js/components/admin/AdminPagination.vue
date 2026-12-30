<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

type PaginationLink = { url: string | null; label: string; active: boolean };

defineProps<{
    links: PaginationLink[];
}>();
</script>

<template>
    <nav
        v-if="links.length > 3"
        aria-label="Pagination"
        class="flex flex-wrap items-center justify-center gap-1.5 pt-1"
    >
        <template v-for="(link, i) in links" :key="i">
            <Button
                v-if="link.url"
                variant="ghost"
                size="sm"
                as-child
                class="min-h-11 min-w-11 rounded-lg px-3 text-xs font-medium tabular-nums transition-colors sm:min-h-8 sm:min-w-8"
                :class="
                    link.active
                        ? 'bg-primary text-primary-foreground shadow-xs hover:bg-primary/90 hover:text-primary-foreground'
                        : 'text-muted-foreground hover:bg-muted/80 hover:text-foreground'
                "
            >
                <Link
                    :href="link.url"
                    :aria-current="link.active ? 'page' : undefined"
                    preserve-scroll
                    preserve-state
                >
                    <span v-html="link.label" />
                </Link>
            </Button>
            <span
                v-else
                aria-disabled="true"
                class="pointer-events-none inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg px-3 text-xs text-muted-foreground tabular-nums select-none sm:min-h-8 sm:min-w-8"
                v-html="link.label"
            />
        </template>
    </nav>
</template>
