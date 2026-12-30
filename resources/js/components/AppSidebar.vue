<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Bell, LoaderCircle, Moon, Search, Sun, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useAppearance } from '@/composables/useAppearance';
import { useAppNavigation } from '@/composables/useAppNavigation';
import { useInventoryNavigation } from '@/lib/inventoryNavigation';
import { toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as notificationsIndex } from '@/routes/notifications';

const { groupedNavItems } = useInventoryNavigation();
const { closeOverlays, pendingPath } = useAppNavigation();
const { resolvedAppearance, updateAppearance } = useAppearance();

function toggleMobileTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}

const navSearchQuery = ref('');

// The sidebar persists between Inertia visits, so a finished navigation must
// clear the filter or the next page opens with a partially hidden menu.
let removeNavigateListener: (() => void) | undefined;

onMounted(() => {
    removeNavigateListener = router.on('navigate', () => {
        navSearchQuery.value = '';
    });
});

onBeforeUnmount(() => removeNavigateListener?.());

const filteredGroupedNavItems = computed(() => {
    const q = navSearchQuery.value.trim().toLowerCase();

    if (!q) {
        return groupedNavItems.value;
    }

    return groupedNavItems.value
        .map((group) => {
            const matches = group.items.filter((item) =>
                item.title.toLowerCase().includes(q),
            );

            return {
                ...group,
                items: matches,
            };
        })
        .filter((group) => group.items.length > 0);
});

function goToFirstMatch(): void {
    const firstItem = filteredGroupedNavItems.value[0]?.items[0];

    if (!firstItem) {
        return;
    }

    closeOverlays();
    router.visit(toUrl(firstItem.href));
}
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="inset"
        class="border-r border-sidebar-border/50"
    >
        <SidebarHeader
            class="border-b border-sidebar-border px-3 py-3 pr-14 group-data-[collapsible=icon]:p-2 md:pr-3"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                        class="h-14! rounded-xl px-2 transition-colors duration-200 group-data-[collapsible=icon]:size-10! group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0! hover:bg-sidebar-accent/70"
                    >
                        <Link
                            :href="dashboard()"
                            class="flex items-center gap-3 group-data-[collapsible=icon]:h-full group-data-[collapsible=icon]:w-full group-data-[collapsible=icon]:justify-center"
                            @click="closeOverlays()"
                        >
                            <span
                                class="flex shrink-0 items-center justify-center"
                            >
                                <AppLogoIcon
                                    class="size-10 shrink-0 shadow-xs transition-transform duration-200 group-data-[collapsible=icon]:size-8"
                                />
                            </span>
                            <div
                                class="grid min-w-0 flex-1 group-data-[collapsible=icon]:hidden"
                            >
                                <span
                                    class="truncate text-[0.95rem] leading-none font-bold tracking-[0.2em] text-sidebar-foreground uppercase"
                                >
                                    PRISM
                                </span>
                                <span
                                    class="mt-1 truncate text-xs leading-tight text-muted-foreground"
                                >
                                    PUP San Juan Campus
                                </span>
                            </div>
                            <LoaderCircle
                                v-if="pendingPath === toUrl(dashboard())"
                                class="h-4 w-4 animate-spin text-primary group-data-[collapsible=icon]:hidden motion-reduce:animate-none"
                            />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <!-- Quick navigation search input (Visible in full sidebar mode) -->
        <div class="px-3 pt-3 pb-1 group-data-[collapsible=icon]:hidden">
            <div class="relative">
                <Search
                    aria-hidden="true"
                    class="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="navSearchQuery"
                    type="search"
                    autocomplete="off"
                    aria-label="Search navigation"
                    placeholder="Find a page…"
                    class="min-h-11 w-full rounded-lg border border-sidebar-border bg-card/80 pr-9 pl-8 text-base text-sidebar-foreground shadow-2xs transition-[border-color,background-color,box-shadow] placeholder:text-muted-foreground hover:border-primary/35 focus:border-primary/60 focus:bg-card focus:ring-2 focus:ring-primary/20 focus:outline-none md:h-8.5 md:min-h-8.5 md:text-xs dark:bg-card/50 [&::-webkit-search-cancel-button]:hidden"
                    @keydown.enter.prevent="goToFirstMatch"
                />
                <button
                    v-if="navSearchQuery"
                    type="button"
                    aria-label="Clear search"
                    class="absolute top-1/2 right-0 flex size-11 -translate-y-1/2 cursor-pointer items-center justify-center text-muted-foreground transition-colors hover:text-sidebar-foreground md:size-8"
                    @click="navSearchQuery = ''"
                >
                    <X aria-hidden="true" class="size-3.5" />
                </button>
            </div>
        </div>

        <SidebarContent
            class="scrollbar-thin space-y-2 overflow-x-hidden overflow-y-auto px-2 py-2 group-data-[collapsible=icon]:space-y-0 group-data-[collapsible=icon]:overflow-x-hidden group-data-[collapsible=icon]:overflow-y-auto group-data-[collapsible=icon]:px-1"
        >
            <div
                v-if="navSearchQuery && filteredGroupedNavItems.length === 0"
                role="status"
                class="px-3 py-6 text-center text-xs leading-relaxed wrap-break-word text-muted-foreground"
            >
                No pages match "{{ navSearchQuery }}". Try a different word.
            </div>

            <NavMain
                v-for="group in filteredGroupedNavItems"
                :key="group.group"
                :title="group.group"
                :items="group.items"
                :force-open="Boolean(navSearchQuery.trim())"
            />
        </SidebarContent>

        <SidebarFooter
            class="border-t border-sidebar-border/50 px-2 pt-2.5 pb-4 group-data-[collapsible=icon]:p-1.5"
        >
            <div
                class="mb-1 grid grid-cols-[minmax(0,1fr)_auto] gap-1.5 md:hidden"
            >
                <Link
                    :href="notificationsIndex()"
                    class="flex min-h-11 min-w-0 items-center justify-center gap-1.5 rounded-lg border border-sidebar-border bg-card/80 px-2.5 text-xs font-medium whitespace-nowrap text-sidebar-foreground transition-colors hover:border-primary/35 hover:bg-primary/6"
                    @click="closeOverlays()"
                >
                    <Bell
                        aria-hidden="true"
                        class="size-3.5 shrink-0 text-primary"
                    />
                    <span class="truncate">Notifications</span>
                </Link>
                <button
                    type="button"
                    :aria-label="
                        resolvedAppearance === 'dark'
                            ? 'Switch to light mode'
                            : 'Switch to dark mode'
                    "
                    class="flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-sidebar-border bg-card/80 px-2.5 text-xs font-medium whitespace-nowrap text-sidebar-foreground transition-colors hover:border-brand-gold/40 hover:bg-accent/50"
                    @click="toggleMobileTheme"
                >
                    <Sun
                        v-if="resolvedAppearance === 'dark'"
                        aria-hidden="true"
                        class="h-3.5 w-3.5 text-brand-gold"
                    />
                    <Moon
                        v-else
                        aria-hidden="true"
                        class="h-3.5 w-3.5 text-primary"
                    />
                    <span>{{
                        resolvedAppearance === 'dark'
                            ? 'Light mode'
                            : 'Dark mode'
                    }}</span>
                </button>
            </div>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
