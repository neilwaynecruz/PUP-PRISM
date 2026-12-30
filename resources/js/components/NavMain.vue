<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronDown, LoaderCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useAppNavigation } from '@/composables/useAppNavigation';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const props = withDefaults(
    defineProps<{
        title: string;
        items: NavItem[];
        forceOpen?: boolean;
    }>(),
    {
        forceOpen: false,
    },
);

const { isCurrentUrl } = useCurrentUrl();
const { closeOverlays, pendingPath } = useAppNavigation();

const storageKey = `prism_nav_collapsed_${props.title.toLowerCase().replace(/\s+/g, '_')}`;

function getInitialState(): boolean {
    try {
        const stored = localStorage.getItem(storageKey);

        if (stored !== null) {
            return stored !== 'true';
        }
    } catch {
        // Fallback to open
    }

    return true;
}

const isOpen = ref(getInitialState());

const hasActiveItem = computed(() => {
    return props.items.some((item) => isCurrentUrl(item.href));
});

// Auto-expand if the active URL is inside this group or if search is active
watch(
    [hasActiveItem, () => props.forceOpen],
    ([active, force]) => {
        if (active || force) {
            isOpen.value = true;
        }
    },
    { immediate: true },
);

function toggleGroup(): void {
    isOpen.value = !isOpen.value;

    try {
        localStorage.setItem(storageKey, String(!isOpen.value));
    } catch {
        // LocalStorage unavailable
    }
}

function handleNavigation(): void {
    closeOverlays();
}

function isPendingItem(item: NavItem): boolean {
    return pendingPath.value === toUrl(item.href);
}
</script>

<template>
    <SidebarGroup
        class="py-1 group-data-[collapsible=icon]:p-0 group-data-[collapsible=icon]:py-1"
    >
        <!-- Group Header Toggle (Visible in expanded sidebar mode only) -->
        <button
            type="button"
            class="flex min-h-10 w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-1.5 text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase transition-colors group-data-[collapsible=icon]:hidden hover:text-foreground focus:outline-none focus-visible:ring-1 focus-visible:ring-ring md:min-h-0"
            :aria-expanded="isOpen"
            @click="toggleGroup"
        >
            <span class="min-w-0 truncate">{{ title }}</span>
            <ChevronDown
                aria-hidden="true"
                class="h-3 w-3 shrink-0 text-muted-foreground transition-transform duration-200"
                :class="{ '-rotate-90': !isOpen }"
            />
        </button>

        <!-- Subtle separator between navigation sections in collapsed icon mode -->
        <div
            class="mx-auto my-1.5 hidden h-px w-5 bg-sidebar-border/60 group-data-[collapsible=icon]:block first:group-data-[collapsible=icon]:hidden"
            role="separator"
        />

        <!-- Menu items: always accessible in icon mode, toggleable in expanded mode -->
        <SidebarMenu
            class="mt-1 gap-1 group-data-[collapsible=icon]:mt-0 group-data-[collapsible=icon]:!flex group-data-[collapsible=icon]:items-center group-data-[collapsible=icon]:justify-center"
            :class="{ hidden: !isOpen }"
        >
            <SidebarMenuItem
                v-for="item in items"
                :key="item.title"
                class="group-data-[collapsible=icon]:flex group-data-[collapsible=icon]:justify-center"
            >
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(item.href)"
                    :tooltip="item.title"
                    class="group relative h-11 rounded-lg px-2.5 transition-[background-color,color] duration-150 group-data-[collapsible=icon]:!size-9 group-data-[collapsible=icon]:items-center group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:!p-0 hover:bg-sidebar-accent/70 hover:text-foreground data-[active=true]:bg-card data-[active=true]:font-semibold data-[active=true]:text-foreground data-[active=true]:ring-1 data-[active=true]:ring-border data-[active=true]:before:absolute data-[active=true]:before:top-2 data-[active=true]:before:bottom-2 data-[active=true]:before:left-0.5 data-[active=true]:before:w-[2.5px] data-[active=true]:before:rounded-full data-[active=true]:before:bg-primary data-[active=true]:group-data-[collapsible=icon]:before:hidden md:h-9"
                >
                    <Link
                        :href="item.href"
                        prefetch
                        cache-for="30s"
                        class="flex w-full min-w-0 items-center gap-2.5 group-data-[collapsible=icon]:h-full group-data-[collapsible=icon]:w-full group-data-[collapsible=icon]:justify-center"
                        @click="handleNavigation()"
                    >
                        <component
                            :is="item.icon"
                            aria-hidden="true"
                            class="h-[18px] w-[18px] shrink-0 text-muted-foreground/80 transition-colors duration-200 group-hover:text-primary group-data-[active=true]:text-primary"
                        />
                        <span
                            class="min-w-0 flex-1 truncate text-sm leading-5 font-medium tracking-[-0.005em] group-data-[collapsible=icon]:hidden md:text-[13px]"
                            >{{ item.title }}</span
                        >
                        <LoaderCircle
                            v-if="isPendingItem(item)"
                            aria-hidden="true"
                            class="ml-auto h-3.5 w-3.5 shrink-0 animate-spin text-primary group-data-[collapsible=icon]:hidden motion-reduce:animate-none"
                        />
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
