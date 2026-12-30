import { router, usePage } from '@inertiajs/vue3';
import type * as EchoVue from '@laravel/echo-vue';
import { computed, onMounted, onUnmounted, shallowRef, watch } from 'vue';
import { toast } from 'vue-sonner';
import { isAppNavigating } from '@/composables/useAppNavigation';
import { read, readAll } from '@/routes/notifications';
import type {
    Auth,
    RealtimeNotificationItem,
    SharedNotifications,
} from '@/types';

type EchoModule = typeof EchoVue;
type ConnectionStatusValue =
    | 'connected'
    | 'connecting'
    | 'disconnected'
    | 'failed'
    | 'reconnecting';

type InventoryRealtimePayload = {
    entity?: string;
    action?: string;
    title?: string;
    message?: string;
    modules?: string[];
    url?: string | null;
    context?: Record<string, unknown>;
    occurred_at?: string;
};

type BroadcastNotificationPayload = Partial<RealtimeNotificationItem> & {
    type?: string;
};

const defaultNotifications: SharedNotifications = {
    unreadCount: 0,
    items: [],
};

const fallbackPollInterval = 60_000;
const isClient = typeof window !== 'undefined';
const hasReverbKey =
    typeof import.meta.env.VITE_REVERB_APP_KEY === 'string' &&
    import.meta.env.VITE_REVERB_APP_KEY.trim() !== '';

export function useRealtimeNotifications() {
    const page = usePage();
    const connectionStatus = shallowRef<ConnectionStatusValue>('disconnected');
    const notifications = shallowRef<RealtimeNotificationItem[]>([]);
    const unreadCount = shallowRef(0);
    const isSyncing = shallowRef(false);

    let echoModule: EchoModule | null = null;
    let stopStatusWatch: (() => void) | null = null;
    let fallbackTimer: number | null = null;
    let notificationsReloadTimer: number | null = null;
    let pageReloadTimer: number | null = null;
    const cleanups: Array<() => void> = [];

    const auth = computed<Auth | undefined>(
        () => page.props.auth as Auth | undefined,
    );
    const sharedNotifications = computed<SharedNotifications>(() => {
        return (
            (page.props.notifications as SharedNotifications | undefined) ??
            defaultNotifications
        );
    });

    const hasUnread = computed(() => unreadCount.value > 0);
    const hasNotifications = computed(() => notifications.value.length > 0);
    const connectionLabel = computed(() => {
        switch (connectionStatus.value) {
            case 'connected':
                return 'Live';
            case 'connecting':
                return 'Connecting…';
            case 'failed':
                return 'Live updates off';
            default:
                return 'Auto-refresh';
        }
    });

    watch(
        sharedNotifications,
        (value) => {
            notifications.value = value.items;
            unreadCount.value = value.unreadCount;
        },
        { immediate: true },
    );

    if (isClient) {
        watch(
            connectionStatus,
            (status) => {
                if (status === 'connected' || status === 'connecting') {
                    stopFallbackPolling();
                    stopStatusWatch?.();
                    stopStatusWatch = null;

                    return;
                }

                startFallbackPolling();
            },
            { immediate: true },
        );
    }

    function queueNotificationsReload(): void {
        if (notificationsReloadTimer !== null) {
            window.clearTimeout(notificationsReloadTimer);
        }

        notificationsReloadTimer = window.setTimeout(() => {
            reloadNotifications();
        }, 120);
    }

    function queuePageReload(modules: string[]): void {
        if (pageReloadTimer !== null) {
            window.clearTimeout(pageReloadTimer);
        }

        pageReloadTimer = window.setTimeout(() => {
            if (isAppNavigating()) {
                return;
            }

            if (!shouldReloadCurrentPage(modules)) {
                return;
            }

            router.reload();
        }, 180);
    }

    function reloadNotifications(): void {
        if (isSyncing.value || isAppNavigating()) {
            return;
        }

        isSyncing.value = true;

        router.reload({
            only: ['notifications'],
            onFinish: () => {
                isSyncing.value = false;
            },
        });
    }

    function startFallbackPolling(): void {
        if (!isClient) {
            return;
        }

        if (fallbackTimer !== null) {
            return;
        }

        fallbackTimer = window.setInterval(() => {
            if (document.visibilityState !== 'visible') {
                return;
            }

            reloadNotifications();
        }, fallbackPollInterval);
    }

    function stopFallbackPolling(): void {
        if (!isClient) {
            return;
        }

        if (fallbackTimer === null) {
            return;
        }

        window.clearInterval(fallbackTimer);
        fallbackTimer = null;
    }

    function normalizeRole(role: string): string {
        return role.trim().toLowerCase().replace(/\s+/g, '-');
    }

    function currentModule(): string | null {
        const currentUrl = page.url.split('?')[0];

        if (currentUrl === '/dashboard') {
            return 'dashboard';
        }

        if (currentUrl.startsWith('/inventory/products')) {
            return 'products';
        }

        if (currentUrl.startsWith('/inventory/assets')) {
            return 'assets';
        }

        if (currentUrl.startsWith('/inventory/purchase-orders')) {
            return 'purchase-orders';
        }

        if (currentUrl.startsWith('/inventory/counts')) {
            return 'counts';
        }

        if (currentUrl.startsWith('/inventory/forecasting')) {
            return 'forecasting';
        }

        if (currentUrl.startsWith('/inventory/suppliers')) {
            return 'suppliers';
        }

        if (currentUrl.startsWith('/inventory/handover')) {
            return 'handover';
        }

        if (currentUrl.startsWith('/inventory/bookings')) {
            return 'bookings';
        }

        if (currentUrl.startsWith('/inventory/requisitions')) {
            return 'requisitions';
        }

        if (currentUrl.startsWith('/inventory/receiving')) {
            return 'receiving';
        }

        if (currentUrl.startsWith('/inventory/movements')) {
            return 'movements';
        }

        if (currentUrl.startsWith('/inventory/audit-logs')) {
            return 'audit-logs';
        }

        if (currentUrl.startsWith('/inventory/trash')) {
            return 'trash';
        }

        if (currentUrl.startsWith('/notifications')) {
            return 'notifications';
        }

        if (currentUrl.startsWith('/admin/alerts')) {
            return 'admin-alerts';
        }

        if (currentUrl.startsWith('/admin/operations')) {
            return 'admin-operations';
        }

        if (currentUrl.startsWith('/admin/users')) {
            return 'admin-users';
        }

        if (currentUrl.startsWith('/admin/categories')) {
            return 'admin-categories';
        }

        if (currentUrl.startsWith('/admin/departments')) {
            return 'admin-departments';
        }

        if (currentUrl.startsWith('/admin/origins')) {
            return 'admin-origins';
        }

        if (currentUrl.startsWith('/admin/positions')) {
            return 'admin-positions';
        }

        if (currentUrl.startsWith('/admin/locations')) {
            return 'admin-locations';
        }

        if (currentUrl.startsWith('/settings')) {
            return 'settings';
        }

        return null;
    }

    function modulesForNotification(
        notification: BroadcastNotificationPayload,
    ): string[] {
        switch (notification.category) {
            case 'booking':
                return ['dashboard', 'bookings', 'notifications'];
            case 'requisition':
                return ['dashboard', 'requisitions', 'notifications'];
            case 'inventory':
                return [
                    'dashboard',
                    'products',
                    'receiving',
                    'movements',
                    'assets',
                    'counts',
                    'purchase-orders',
                    'forecasting',
                    'admin-alerts',
                    'notifications',
                ];
            case 'handover':
                return ['dashboard', 'handover', 'assets', 'notifications'];
            case 'procurement':
                return [
                    'dashboard',
                    'purchase-orders',
                    'receiving',
                    'products',
                    'forecasting',
                    'suppliers',
                    'notifications',
                ];
            case 'reports':
                return ['dashboard', 'reports', 'forecasting', 'notifications'];
            default:
                return ['notifications'];
        }
    }

    function shouldReloadCurrentPage(modules: string[]): boolean {
        const module = currentModule();

        if (module === null) {
            return false;
        }

        return modules.includes(module);
    }

    function showToast(notification: BroadcastNotificationPayload): void {
        const title = notification.title ?? 'New notification';
        const message = notification.message ?? '';
        const severity = notification.severity ?? 'info';

        toast[severity](title, {
            description: message,
        });
    }

    function markReadLocally(notificationId: string): void {
        notifications.value = notifications.value.map((notification) => {
            if (notification.id === notificationId) {
                return {
                    ...notification,
                    readAt: notification.readAt ?? new Date().toISOString(),
                };
            }

            return notification;
        });

        unreadCount.value = notifications.value.filter(
            (item) => item.readAt === null,
        ).length;
    }

    function markAllReadLocally(): void {
        const timestamp = new Date().toISOString();

        notifications.value = notifications.value.map((notification) => ({
            ...notification,
            readAt: notification.readAt ?? timestamp,
        }));
        unreadCount.value = 0;
    }

    function openNotification(notification: RealtimeNotificationItem): void {
        const visit = () => {
            if (notification.url) {
                router.visit(notification.url, {
                    preserveScroll: true,
                });
            }
        };

        if (notification.readAt !== null) {
            visit();

            return;
        }

        markReadLocally(notification.id);

        router.put(
            read.url({ notification: notification.id }),
            {},
            {
                only: ['notifications'],
                preserveScroll: true,
                preserveState: true,
                onError: () => queueNotificationsReload(),
                onSuccess: visit,
            },
        );
    }

    function markAllAsRead(): void {
        if (!hasUnread.value) {
            return;
        }

        markAllReadLocally();

        router.put(
            readAll.url(),
            {},
            {
                only: ['notifications'],
                preserveScroll: true,
                preserveState: true,
                onError: () => queueNotificationsReload(),
            },
        );
    }

    function unregisterRealtimeChannels(): void {
        while (cleanups.length > 0) {
            cleanups.pop()?.();
        }
    }

    async function ensureEchoLoaded(): Promise<EchoModule | null> {
        if (!isClient || !hasReverbKey) {
            return null;
        }

        if (!echoModule) {
            echoModule = await import('@laravel/echo-vue');

            if (echoModule.echoIsConfigured() && !stopStatusWatch) {
                const statusRef = echoModule.useConnectionStatus();
                stopStatusWatch = watch(
                    statusRef,
                    (nextStatus) => {
                        connectionStatus.value =
                            nextStatus as ConnectionStatusValue;
                    },
                    { immediate: true },
                );
            }
        }

        return echoModule;
    }

    function registerRealtimeChannels(): void {
        unregisterRealtimeChannels();

        const user = auth.value?.user;

        if (!user || !hasReverbKey) {
            return;
        }

        void ensureEchoLoaded()
            .then((mod) => {
                if (!mod || !mod.echoIsConfigured()) {
                    return;
                }

                if (auth.value?.user?.id !== user.id) {
                    return;
                }

                const instance = mod.echo<'reverb'>();
                const userChannelName = `App.Models.User.${user.id}`;
                const userChannel = instance.private(userChannelName);

                const onNotification = (
                    payload: BroadcastNotificationPayload,
                ) => {
                    showToast(payload);
                    queueNotificationsReload();

                    if (
                        shouldReloadCurrentPage(modulesForNotification(payload))
                    ) {
                        queuePageReload(modulesForNotification(payload));
                    }
                };

                userChannel.notification(onNotification);
                cleanups.push(() => {
                    userChannel.stopListeningForNotification(onNotification);
                    instance.leaveChannel(`private-${userChannelName}`);
                });

                for (const role of auth.value?.roles ?? []) {
                    const channelName = `inventory.role.${normalizeRole(role)}`;
                    const channel = instance.private(channelName);
                    const onRoleUpdate = (
                        payload: InventoryRealtimePayload,
                    ) => {
                        queueNotificationsReload();

                        if (shouldReloadCurrentPage(payload.modules ?? [])) {
                            queuePageReload(payload.modules ?? []);
                        }
                    };

                    channel.listen('.inventory.updated', onRoleUpdate);
                    cleanups.push(() => {
                        channel.stopListening(
                            '.inventory.updated',
                            onRoleUpdate,
                        );
                        instance.leaveChannel(`private-${channelName}`);
                    });
                }
            })
            .catch(() => {
                // Ignore aborted Echo chunk loads when navigating away mid-import.
            });
    }

    watch(
        () =>
            [
                auth.value?.user?.id ?? null,
                (auth.value?.roles ?? []).join(','),
            ] as const,
        ([nextUserId], [prevUserId]) => {
            if (!isClient || nextUserId === prevUserId) {
                return;
            }

            registerRealtimeChannels();
        },
    );

    onMounted(() => {
        if (!isClient) {
            return;
        }

        registerRealtimeChannels();
    });

    onUnmounted(() => {
        if (!isClient) {
            return;
        }

        stopFallbackPolling();
        stopStatusWatch?.();
        stopStatusWatch = null;

        if (notificationsReloadTimer !== null) {
            window.clearTimeout(notificationsReloadTimer);
        }

        if (pageReloadTimer !== null) {
            window.clearTimeout(pageReloadTimer);
        }

        while (cleanups.length > 0) {
            cleanups.pop()?.();
        }
    });

    return {
        connectionLabel,
        connectionStatus,
        hasNotifications,
        hasUnread,
        isSyncing,
        markAllAsRead,
        notifications,
        openNotification,
        unreadCount,
    };
}
