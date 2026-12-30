<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useAppNavigation } from '@/composables/useAppNavigation';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

type Props = {
    items: NavItem[];
    class?: string;
};

defineProps<Props>();
const { closeOverlays, pendingPath } = useAppNavigation();

function isPendingItem(item: NavItem): boolean {
    return pendingPath.value === toUrl(item.href);
}
</script>

<template>
    <SidebarGroup
        :class="`group-data-[collapsible=icon]:p-0 ${$props.class || ''}`"
    >
        <SidebarGroupContent>
            <SidebarMenu>
                <SidebarMenuItem v-for="item in items" :key="item.title">
                    <SidebarMenuButton
                        class="text-neutral-600 hover:text-neutral-800 dark:text-neutral-300 dark:hover:text-neutral-100"
                        as-child
                    >
                        <Link
                            :href="item.href"
                            class="flex w-full min-w-0 items-center gap-2.5"
                            @click="closeOverlays()"
                        >
                            <component :is="item.icon" class="shrink-0" />
                            <span
                                class="min-w-0 flex-1 truncate leading-none"
                                >{{ item.title }}</span
                            >
                            <LoaderCircle
                                v-if="isPendingItem(item)"
                                aria-hidden="true"
                                class="ml-auto h-3.5 w-3.5 shrink-0 animate-spin motion-reduce:animate-none"
                            />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroupContent>
    </SidebarGroup>
</template>
