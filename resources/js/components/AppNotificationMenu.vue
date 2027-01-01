<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Bell, CheckCheck, LoaderCircle, Radio } from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    realtimeRefreshHeader,
    useRealtimeNotifications,
} from '@/composables/useRealtimeNotifications';
import { index as notificationsIndex } from '@/routes/notifications';

const {
    connectionLabel,
    connectionStatus,
    hasNotifications,
    hasUnread,
    isSyncing,
    markAllAsRead,
    notifications,
    openNotification,
    unreadCount,
} = useRealtimeNotifications();

/*
 * The menu is modal, so while it is open the page body ignores pointer events.
 * It must close before any navigation it starts; otherwise it stays open behind the
 * next page and leaves Search, notifications, and the profile menu unclickable.
 */
const open = ref(false);
let removeRouterListeners: (() => void) | undefined;

function releaseStaleBodyPointerLock(): void {
    if (typeof document === 'undefined') {
        return;
    }

    const hasOpenModalLayer = document.querySelector(
        '[data-slot="dialog-content"][data-state="open"], [data-slot="dropdown-menu-content"][data-state="open"]',
    );

    if (!hasOpenModalLayer) {
        if (document.body.style.pointerEvents === 'none') {
            document.body.style.pointerEvents = '';
            document.body.style.overflow = '';
        }

        for (const hiddenElement of document.querySelectorAll(
            '[data-aria-hidden="true"]',
        )) {
            hiddenElement.removeAttribute('aria-hidden');
            hiddenElement.removeAttribute('data-aria-hidden');
        }

        const appRoot = document.getElementById('app');

        if (appRoot?.getAttribute('aria-hidden') === 'true') {
            appRoot.removeAttribute('aria-hidden');
        }
    }
}

watch(open, (isOpen) => {
    if (!isOpen) {
        void nextTick(() => {
            releaseStaleBodyPointerLock();
        });
    }
});

onMounted(() => {
    const removeBefore = router.on('before', ({ detail: { visit } }) => {
        if (!visit.headers[realtimeRefreshHeader]) {
            open.value = false;
        }
    });
    const removeNavigate = router.on('navigate', () => {
        if (!isSyncing.value) {
            open.value = false;
            releaseStaleBodyPointerLock();
        }
    });

    removeRouterListeners = () => {
        removeBefore();
        removeNavigate();
    };
});

onBeforeUnmount(() => removeRouterListeners?.());

function openNotificationAndClose(
    notification: (typeof notifications.value)[number],
): void {
    open.value = false;
    openNotification(notification);
}

function openNotificationHistory(): void {
    open.value = false;
    router.visit(notificationsIndex().url);
}

const connectionTone = computed(() => {
    switch (connectionStatus.value) {
        case 'connected':
            return 'bg-status-success';
        case 'connecting':
        case 'reconnecting':
            return 'bg-status-warning';
        default:
            return 'bg-muted-foreground';
    }
});

const connectionHint = computed(() => {
    switch (connectionStatus.value) {
        case 'connected':
            return 'Changes appear automatically when this device is connected.';
        case 'connecting':
            return 'Connecting to live updates.';
        case 'reconnecting':
            return 'Reconnecting to live updates. Auto-refresh is active in the meantime.';
        case 'offline':
            return 'Updates will resume when this device reconnects.';
        default:
            return 'PRISM checks for updates while this page is open.';
    }
});

const notificationTimeFormatter = new Intl.DateTimeFormat(undefined, {
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    month: 'short',
});

function formatTimestamp(timestamp: string | null): string {
    if (!timestamp) {
        return 'Just now';
    }

    return notificationTimeFormatter.format(new Date(timestamp));
}
</script>

<template>
    <DropdownMenu v-model:open="open" :modal="false">
        <DropdownMenuTrigger as-child>
            <Button
                type="button"
                variant="outline"
                size="icon"
                class="relative rounded-xl border-border/80 bg-background/75 text-muted-foreground shadow-2xs hover:border-primary/40 hover:bg-card hover:text-foreground dark:bg-surface-elevated/70"
                aria-label="Open notifications"
                :data-realtime-status="connectionStatus"
            >
                <Bell aria-hidden="true" class="h-4 w-4" />
                <span
                    v-if="unreadCount > 0"
                    aria-live="polite"
                    class="absolute -top-1.5 -right-1.5 inline-flex min-w-5 items-center justify-center rounded-full bg-primary px-1.5 py-0.5 font-mono text-[11px] leading-4 font-bold text-primary-foreground tabular-nums shadow-sm ring-2 ring-card"
                >
                    <span class="sr-only">Unread notifications: </span>
                    {{ unreadCount > 99 ? '99+' : unreadCount }}
                </span>
            </Button>
        </DropdownMenuTrigger>

        <DropdownMenuContent
            align="end"
            :side-offset="10"
            class="w-[calc(100vw-1.5rem)] max-w-96 rounded-xl border border-border p-0 shadow-elevated data-[state=closed]:animate-none!"
        >
            <div class="flex flex-col gap-2 px-4 py-3">
                <div class="min-w-0">
                    <DropdownMenuLabel class="px-0 text-sm font-semibold">
                        Notifications
                    </DropdownMenuLabel>
                    <p class="text-xs text-muted-foreground">
                        Updates on approvals, stock, and handovers.
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span
                        class="prism-pill border-border bg-muted/60 text-muted-foreground"
                        :title="connectionHint"
                    >
                        <Radio aria-hidden="true" class="h-3 w-3" />
                        <span
                            :class="connectionTone"
                            class="h-2 w-2 shrink-0 rounded-full"
                        />
                        {{ connectionLabel }}
                    </span>

                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="px-2.5 text-xs has-[>svg]:px-2.5"
                        :disabled="!hasUnread"
                        @click="markAllAsRead"
                    >
                        <CheckCheck aria-hidden="true" class="size-3.5" />
                        Mark all as read
                    </Button>
                </div>
            </div>

            <DropdownMenuSeparator />

            <div
                v-if="hasNotifications"
                class="max-h-[min(26rem,50dvh)] overflow-y-auto overscroll-contain p-2"
            >
                <button
                    v-for="notification in notifications"
                    :key="notification.id"
                    type="button"
                    class="flex w-full cursor-pointer items-start gap-3 rounded-lg px-3 py-3 text-left transition-colors hover:bg-muted/70"
                    data-testid="notification-menu-item"
                    @click="openNotificationAndClose(notification)"
                >
                    <span
                        class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full"
                        :class="
                            notification.readAt ? 'bg-border' : 'bg-primary'
                        "
                    />

                    <span class="min-w-0 flex-1">
                        <span
                            class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5"
                        >
                            <span
                                class="min-w-0 truncate text-sm font-semibold text-foreground"
                                :title="notification.title"
                            >
                                {{ notification.title }}
                            </span>
                            <span
                                class="shrink-0 text-xs text-muted-foreground tabular-nums"
                            >
                                {{ formatTimestamp(notification.createdAt) }}
                            </span>
                        </span>
                        <span
                            class="mt-1 line-clamp-2 text-xs leading-5 wrap-break-word text-muted-foreground"
                            :title="notification.message"
                        >
                            {{ notification.message }}
                        </span>
                    </span>
                </button>
            </div>

            <div
                v-else
                class="flex flex-col items-center justify-center gap-3 px-6 py-8 text-center"
            >
                <div class="prism-icon-box text-muted-foreground">
                    <Bell aria-hidden="true" class="h-5 w-5" />
                </div>
                <div>
                    <p class="text-sm font-medium text-foreground">
                        No notifications yet
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        New requests and other updates will appear here.
                    </p>
                </div>
            </div>

            <DropdownMenuSeparator />

            <div
                class="flex flex-wrap items-center justify-between gap-x-3 px-4 py-1.5 text-xs text-muted-foreground sm:py-2"
            >
                <div class="flex flex-wrap items-center gap-x-3">
                    <a
                        :href="notificationsIndex().url"
                        class="inline-flex min-h-11 items-center font-medium text-primary hover:underline sm:min-h-8"
                        @click.prevent="openNotificationHistory"
                    >
                        View all notifications
                    </a>
                    <span class="whitespace-nowrap tabular-nums">{{
                        hasUnread ? `${unreadCount} unread` : 'All read'
                    }}</span>
                </div>
                <span
                    v-if="isSyncing"
                    class="inline-flex items-center gap-1.5 py-1"
                >
                    <LoaderCircle
                        v-if="isSyncing"
                        aria-hidden="true"
                        class="h-3.5 w-3.5 animate-spin motion-reduce:animate-none"
                    />
                    <span>Updating…</span>
                </span>
            </div>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
