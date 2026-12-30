<script setup lang="ts">
defineOptions({ name: 'SettingsLayout' });

import { Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    KeyRound,
    LoaderCircle,
    Palette,
    Shield,
    User,
} from 'lucide-vue-next';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useAppNavigation } from '@/composables/useAppNavigation';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { index as adminUsersIndex } from '@/routes/admin/users';
import { index as apiTokensIndex } from '@/routes/api-tokens';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editNotificationPreferences } from '@/routes/notification-preferences';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const page = usePage();

const isAdmin = computed(() => page.props.auth.roles.includes('Admin'));

const canManageApiTokens = computed(() =>
    page.props.auth.roles.some((role) =>
        ['Admin', 'Supply Head'].includes(role),
    ),
);

const sidebarNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Profile',
            href: editProfile(),
            icon: User,
        },
        {
            title: 'Security',
            href: editSecurity(),
            icon: Shield,
        },
        {
            title: 'Appearance',
            href: editAppearance(),
            icon: Palette,
        },
        {
            title: 'Notifications',
            href: editNotificationPreferences(),
            icon: Bell,
        },
    ];

    if (canManageApiTokens.value) {
        items.splice(2, 0, {
            title: 'API tokens',
            href: apiTokensIndex(),
            icon: KeyRound,
        });
    }

    return items;
});

const { isCurrentOrParentUrl } = useCurrentUrl();
const { closeOverlays, pendingPath } = useAppNavigation();

function isPendingItem(item: NavItem): boolean {
    return pendingPath.value === toUrl(item.href);
}
</script>

<template>
    <div class="prism-page" data-testid="settings-layout-page">
        <div class="flex min-w-0 flex-col gap-4">
            <Heading
                variant="small"
                title="Settings"
                description="Manage your account preferences here. These changes apply only to you."
            />

            <p
                v-if="isAdmin"
                class="max-w-2xl rounded-lg border border-border bg-muted/40 px-3 py-2 text-sm leading-relaxed text-muted-foreground"
            >
                To manage users, departments, positions, categories, sources, or
                locations for everyone, go to
                <Link
                    :href="adminUsersIndex()"
                    class="font-medium text-primary underline decoration-primary/40 underline-offset-4 transition-colors hover:decoration-primary"
                    @click="closeOverlays()"
                >
                    Administration
                </Link>
                in the sidebar.
            </p>
        </div>

        <div class="flex min-w-0 flex-col gap-5 lg:flex-row lg:gap-8 xl:gap-12">
            <aside class="w-full min-w-0 lg:w-48 lg:shrink-0">
                <nav
                    class="flex flex-wrap gap-1 lg:flex-col lg:flex-nowrap"
                    aria-label="Settings"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="toUrl(item.href)"
                        variant="ghost"
                        :class="[
                            'justify-start lg:w-full',
                            {
                                'bg-muted font-semibold text-foreground':
                                    isCurrentOrParentUrl(item.href),
                            },
                        ]"
                        as-child
                    >
                        <Link
                            :href="item.href"
                            :aria-current="
                                isCurrentOrParentUrl(item.href)
                                    ? 'page'
                                    : undefined
                            "
                            class="flex items-center gap-2"
                            @click="closeOverlays()"
                        >
                            <component :is="item.icon" class="h-4 w-4" />
                            {{ item.title }}
                            <LoaderCircle
                                v-if="isPendingItem(item)"
                                class="ml-auto h-3.5 w-3.5 animate-spin text-primary"
                            />
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="lg:hidden" />

            <div class="min-w-0 flex-1">
                <section
                    class="flex max-w-4xl min-w-0 flex-col gap-8 sm:gap-10 [&_header>h2]:text-xl sm:[&_header>h2]:text-2xl"
                >
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
