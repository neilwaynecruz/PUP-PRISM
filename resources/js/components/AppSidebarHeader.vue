<script setup lang="ts">
import { LoaderCircle, Search } from 'lucide-vue-next';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import AppNotificationMenu from '@/components/AppNotificationMenu.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppNavigation } from '@/composables/useAppNavigation';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const { isNavigating, pendingLabel } = useAppNavigation();

function openGlobalSearch(): void {
    window.dispatchEvent(new CustomEvent('app:open-global-search'));
}
</script>

<template>
    <header
        class="sticky top-0 z-20 flex h-14 shrink-0 items-center justify-between gap-2 border-b border-border bg-card/90 px-3 backdrop-blur-sm transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 sm:gap-3 sm:px-6 md:rounded-t-xl lg:px-8"
    >
        <div
            v-if="isNavigating"
            class="absolute inset-x-0 top-0 h-0.5 overflow-hidden bg-primary/15"
        >
            <div
                class="h-full w-1/3 animate-pulse bg-primary motion-reduce:animate-none"
            />
        </div>

        <div class="flex min-w-0 flex-1 items-center gap-1.5 sm:gap-2.5">
            <SidebarTrigger
                class="-ml-1 rounded-lg text-muted-foreground transition-colors hover:bg-primary/8 hover:text-primary"
            />
            <AppLogoIcon class="size-8 md:hidden" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <div
                v-if="isNavigating"
                role="status"
                aria-live="polite"
                class="hidden items-center gap-2 rounded-full border border-primary/20 bg-card/95 px-3 py-1 text-xs font-medium whitespace-nowrap text-foreground shadow-sm backdrop-blur lg:inline-flex"
            >
                <LoaderCircle
                    aria-hidden="true"
                    class="h-3.5 w-3.5 animate-spin text-primary motion-reduce:animate-none"
                />
                <span class="max-w-48 truncate">
                    {{
                        pendingLabel
                            ? `Opening ${pendingLabel}…`
                            : 'Loading page…'
                    }}
                </span>
            </div>

            <AppNotificationMenu />

            <Button
                type="button"
                variant="outline"
                size="sm"
                class="inline-flex min-w-11 items-center gap-2 rounded-lg border-border/80 bg-background/75 text-muted-foreground shadow-2xs hover:border-primary/40 hover:bg-card hover:text-foreground sm:min-w-0 dark:bg-surface-elevated/70"
                @click="openGlobalSearch"
            >
                <Search aria-hidden="true" class="h-4 w-4 text-primary/80" />
                <span class="sr-only text-xs font-medium sm:not-sr-only"
                    >Search</span
                >
                <kbd
                    class="hidden rounded-md border border-border/80 bg-muted/80 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-muted-foreground lg:inline-flex"
                    >Ctrl+K</kbd
                >
            </Button>
        </div>
    </header>
</template>
